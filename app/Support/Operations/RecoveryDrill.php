<?php

namespace App\Support\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class RecoveryDrill
{
    public function run(): array
    {
        $config = config('database.connections.'.config('database.default'));
        if (! app()->environment(['local', 'testing']) || ($config['driver'] ?? null) !== 'sqlsrv' || ! in_array(strtolower($config['host'] ?? ''), ['localhost', '127.0.0.1', '::1'], true) || ! empty($config['url'])) {
            throw new \DomainException('Recovery drill is restricted to this local SQL Server test database.');
        }
        $config['database'] = 'office_automation_test';
        config(['database.connections.recovery_drill' => $config]);
        DB::purge('recovery_drill');
        $db = DB::connection('recovery_drill');
        $identity = $db->selectOne("SELECT DB_NAME() AS dbname, CAST(SERVERPROPERTY('MachineName') AS nvarchar(128)) AS machine, CAST(SERVERPROPERTY('InstanceDefaultBackupPath') AS nvarchar(4000)) AS backup_dir, CAST(SERVERPROPERTY('InstanceDefaultDataPath') AS nvarchar(4000)) AS data_dir, CAST(SERVERPROPERTY('InstanceDefaultLogPath') AS nvarchar(4000)) AS log_dir");
        if ($identity->dbname !== 'office_automation_test' || strcasecmp($identity->machine, getenv('COMPUTERNAME') ?: '') !== 0 || ! $identity->backup_dir || ! $identity->data_dir || ! $identity->log_dir) {
            throw new \DomainException('Local test SQL Server identity/storage was not verified.');
        }
        $token = Str::lower(Str::random(20));
        $target = 'office_automation_test_restore_'.$token;
        if (! preg_match('/^office_automation_test_restore_[a-z0-9]{20}$/', $target) || $db->selectOne('SELECT DB_ID(?) AS id', [$target])->id !== null) {
            throw new \DomainException('Restore target is not an unused isolated test name.');
        }
        $path = rtrim($identity->backup_dir, '\\/').DIRECTORY_SEPARATOR.'office-test-drill-'.$token.'.bak';
        $markerId = $db->table('users')->insertGetId(['name' => 'Synthetic recovery marker', 'username' => 'drill_'.$token, 'email' => 'drill-'.$token.'@example.invalid', 'password' => Hash::make(Str::random(40)), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $tables = ['users', 'documents', 'migrations'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $db->table($table)->count();
        }
        try {
            $db->statement('BACKUP DATABASE [office_automation_test] TO DISK = ? WITH COPY_ONLY, CHECKSUM, INIT', [$path]);
            $db->statement('RESTORE VERIFYONLY FROM DISK = ? WITH CHECKSUM', [$path]);
            $files = $db->select('RESTORE FILELISTONLY FROM DISK = ?', [$path]);
            $moves = [];
            $params = [$path];
            $index = 0;
            foreach ($files as $file) {
                if (! in_array($file->Type, ['D', 'L'], true)) {
                    throw new \DomainException('Unsupported test backup file type.');
                }$moves[] = 'MOVE ? TO ?';
                $params[] = $file->LogicalName;
                $base = $file->Type === 'L' ? $identity->log_dir : $identity->data_dir;
                $params[] = rtrim($base, '\\/').DIRECTORY_SEPARATOR.$target.'-'.(++$index).($file->Type === 'L' ? '.ldf' : '.mdf');
            }
            if (! $moves) {
                throw new \DomainException('Test backup has no files.');
            }
            $db->statement('RESTORE DATABASE ['.$target.'] FROM DISK = ? WITH '.implode(', ', $moves).', CHECKSUM, RECOVERY', $params);
            $copyConfig = $config;
            $copyConfig['database'] = $target;
            config(['database.connections.recovery_copy' => $copyConfig]);
            DB::purge('recovery_copy');
            $copy = DB::connection('recovery_copy');
            foreach ($before as $table => $count) {
                if ($copy->table($table)->count() !== $count) {
                    throw new \DomainException('Restored test row counts differ.');
                }
            }if (! $copy->table('users')->where('id', $markerId)->where('username', 'drill_'.$token)->exists()) {
                throw new \DomainException('Synthetic recovery marker missing.');
            }$copy->statement('DBCC CHECKDB (['.$target.']) WITH NO_INFOMSGS');

            return ['status' => 'verified', 'source' => 'office_automation_test', 'isolated_restore_verified' => true, 'restore_verifyonly' => true, 'checkdb' => true, 'synthetic_marker_verified' => true, 'row_counts' => $before, 'backup_file' => basename($path), 'production_touched' => false];
        } finally {
            DB::purge('recovery_copy');
            if ($db->selectOne('SELECT DB_ID(?) AS id', [$target])->id !== null) {
                $db->statement('ALTER DATABASE ['.$target.'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
                $db->statement('DROP DATABASE ['.$target.']');
            }$db->table('users')->where('id', $markerId)->where('username', 'drill_'.$token)->delete();
            DB::purge('recovery_drill');
        }
    }
}
