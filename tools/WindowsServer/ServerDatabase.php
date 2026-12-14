<?php
/** Installer-only bridge. JSON arrives through stdin; credentials never become command arguments or log output. */
declare(strict_types=1);
function identifier(string $value): string {
    if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,95}\z/D', $value)) { throw new DomainException('invalid_database_identifier'); }
    return '['.$value.']';
}
function connection(array $c, string $database): PDO {
    $server=(string)$c['db_host']; $port=(string)($c['db_port']??'');
    if (strpbrk($server, ";\r\n")!==false || !preg_match('/\A[0-9]{0,5}\z/D',$port)) { throw new DomainException('invalid_database_host'); }
    $dsn='sqlsrv:Server='.$server.($port!==''?','.$port:'').';Database='.$database.';Encrypt=yes;TrustServerCertificate='.(!empty($c['trust_sql_certificate'])?'yes':'no').';LoginTimeout=15';
    return new PDO($dsn, !empty($c['integrated'])?null:(string)$c['db_user'], !empty($c['integrated'])?null:(string)$c['db_password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function runStatement(PDO $pdo,string $sql): void { $s=$pdo->query($sql);while($s->nextRowset()){} $s->closeCursor(); }
function packageMigrations(array $c): void {
    $manifest=json_decode(file_get_contents($c['package_root'].'/server-package.json'),true,512,JSON_THROW_ON_ERROR);
    $expected=[];
    foreach($manifest['files'] as $entry){if(str_starts_with($entry['path'],'Application/database/migrations/')){$expected[basename($entry['path'])]=$entry['sha256'];}}
    foreach(glob($c['release'].'/database/migrations/*.php') as $path){$name=basename($path);if(!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path))){throw new DomainException('migration_bytes_not_approved');}unset($expected[$name]);}
    if($expected){throw new DomainException('approved_migration_missing');}
}
try {
    $input=stream_get_contents(STDIN,1048576);$c=json_decode($input,true,64,JSON_THROW_ON_ERROR);
    $db=(string)$c['db_database'];$quoted=identifier($db);$mode=(string)$c['mode'];$result=[];
    if($mode==='prepare'){
        $pdo=connection($c,'master');$s=$pdo->prepare('SELECT database_id FROM sys.databases WHERE name=?');$s->execute([$db]);$exists=(bool)$s->fetchColumn();
        $instance=(string)$c['instance_id'];if(!preg_match('/\A[a-f0-9]{32}\z/D',$instance)){throw new DomainException('invalid_setup_instance');}
        if(!$exists){$pdo->exec('CREATE DATABASE '.$quoted);$pdo->exec('USE '.$quoted);$pdo->exec("EXEC sys.sp_addextendedproperty @name=N'OfficeAutomation.SetupInstance', @value=N'".$instance."'");}
        else{$pdo->exec('USE '.$quoted);$prior=$pdo->query("SELECT CAST(value AS nvarchar(128)) FROM sys.extended_properties WHERE class=0 AND name=N'OfficeAutomation.SetupInstance'")->fetchColumn();if($prior!==$instance){throw new DomainException('existing_database_requires_canonical_environment_import');}}
        if(!empty($c['integrated'])){
            foreach(['IIS APPPOOL\\OfficeAutomationServer','NT AUTHORITY\\SYSTEM'] as $principal){
                $safe=str_replace("'","''",$principal);$name='['.str_replace(']',']]',$principal).']';
                $pdo->exec("USE [master]; IF NOT EXISTS(SELECT 1 FROM sys.server_principals WHERE name=N'$safe') CREATE LOGIN $name FROM WINDOWS;");
                $pdo->exec("USE $quoted; IF NOT EXISTS(SELECT 1 FROM sys.database_principals WHERE name=N'$safe') CREATE USER $name FOR LOGIN $name;");
                foreach(['db_datareader','db_datawriter'] as $role){$pdo->exec("ALTER ROLE [$role] ADD MEMBER $name");}
                $pdo->exec("GRANT EXECUTE TO $name; GRANT VIEW DEFINITION TO $name");
            }
        }
        $result=['created'=>!$exists];
    }elseif($mode==='backup'){
        $pdo=connection($c,$db);$path=(string)($c['sql_backup_file']??'');
        if($path===''){$folder=$pdo->query("SELECT CONVERT(nvarchar(4000),SERVERPROPERTY('InstanceDefaultBackupPath'))")->fetchColumn();if(!is_string($folder)||$folder===''){throw new DomainException('sql_backup_path_required');}$path=rtrim($folder,'\\').DIRECTORY_SEPARATOR.$db.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.bak';}
        if(!preg_match('/\A[A-Za-z]:\\\\[^\x00\r\n]+\.bak\z/D',$path)){throw new DomainException('invalid_sql_backup_path');}
        $literal="N'".str_replace("'","''",$path)."'";
        runStatement($pdo,"BACKUP DATABASE $quoted TO DISK=$literal WITH COPY_ONLY,CHECKSUM");
        runStatement($pdo,"RESTORE VERIFYONLY FROM DISK=$literal WITH CHECKSUM");
        $result=['backup_verified'=>true,'backup_file'=>$path];
    }elseif(in_array($mode,['migrate','bootstrap','health'],true)){
        packageMigrations($c);
        if($mode==='bootstrap'){
            if(empty($c['admin_email']) || strlen((string)($c['admin_password']??''))<12){throw new DomainException('initial_admin_credentials_required');}
            putenv('OFFICE_AUTOMATION_BOOTSTRAP_ADMIN_EMAIL='.$c['admin_email']);putenv('OFFICE_AUTOMATION_BOOTSTRAP_ADMIN_PASSWORD='.$c['admin_password']);
        }
        require $c['release'].'/vendor/autoload.php';$app=require $c['release'].'/bootstrap/app.php';$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);$kernel->bootstrap();
        if($mode==='health'){$report=$app->make(App\Support\Operations\Readiness::class)->report();$result=['healthy'=>$report['healthy'],'checks'=>array_map(fn($v)=>['key'=>$v['key'],'status'=>$v['status']],$report['checks'])];if(!$report['healthy']){throw new DomainException('application_readiness_failed');}}
        else {
            if($mode==='migrate'){$exit=$kernel->call('migrate',['--force'=>true,'--no-interaction'=>true]);if($exit!==0){throw new DomainException('migration_failed_database_not_rolled_back');}}
            if($mode==='bootstrap'){$exit=$kernel->call('db:seed',['--force'=>true,'--no-interaction'=>true]);if($exit!==0){throw new DomainException('initial_seed_failed');}}
            else {foreach(['Database\\Seeders\\CorePermissionSeeder','Database\\Seeders\\CoreRoleSeeder'] as $seeder){$exit=$kernel->call('db:seed',['--class'=>$seeder,'--force'=>true,'--no-interaction'=>true]);if($exit!==0){throw new DomainException('permission_seed_failed');}}}
            $exit=$kernel->call('config:cache');if($exit!==0){throw new DomainException('configuration_cache_failed');}
        }
    }else{throw new DomainException('unknown_database_operation');}
    echo json_encode(['ok'=>true]+$result,JSON_THROW_ON_ERROR);
}catch(Throwable $e){echo json_encode(['ok'=>false,'code'=>$e instanceof DomainException?$e->getMessage():'database_or_runtime_operation_failed'],JSON_THROW_ON_ERROR);}