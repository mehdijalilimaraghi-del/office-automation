<?php

use App\Core\Departments\Models\Department;
use App\Modules\Documents\Services\ArchiveReminderDispatcher;
use App\Modules\Planning\Services\MeetingReminders;
use App\Modules\Projects\Actions\EnsureDepartmentProjectSectionAction;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectSection;
use App\Modules\Tasks\Services\TaskReminderDispatcher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('projects:sync-organization-sections', function (EnsureDepartmentProjectSectionAction $ensureSection): int {
    $synced = 0;

    Department::query()->orderBy('id')->chunkById(100, function ($departments) use ($ensureSection, &$synced): void {
        foreach ($departments as $department) {
            $ensureSection->execute($department);
            $synced++;
        }
    });

    $project = Project::query()
        ->where('is_system_default', true)
        ->whereNull('department_id')
        ->first();

    $duplicates = $project === null
        ? collect()
        : ProjectSection::query()
            ->select('department_id')
            ->where('project_id', $project->id)
            ->whereNotNull('department_id')
            ->groupBy('department_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('department_id');

    $this->info("بخش‌های واحدها همگام‌سازی شدند: {$synced}");

    if ($duplicates->isNotEmpty()) {
        $this->warn('برای واحدهای زیر بیش از یک بخش وجود دارد؛ به دلیل احتمال وجود سوابق، حذف خودکار انجام نشد: '.$duplicates->implode(', '));
    } else {
        $this->info('بخش تکراری برای واحدها یافت نشد.');
    }

    return 0;
})->purpose('همگام‌سازی بخش‌های پروژه عمومی با واحدهای سازمانی');

Artisan::command('reminders:dispatch', function (
    TaskReminderDispatcher $tasks,
    ArchiveReminderDispatcher $archive,
): int {
    $this->info('Task reminder notifications: '.$tasks->dispatch());
    $this->info('Archive reminder notifications: '.$archive->dispatch());

    return 0;
})->purpose('Dispatch due task and archive return reminders');

Schedule::command('reminders:dispatch')
    ->everyMinute()->withoutOverlapping(10);

Schedule::command('email:check')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Notifications\Services\BaleDelivery::class)->poll())
    ->name('bale:poll')->everyMinute()->withoutOverlapping(2);
Schedule::call(function () {
    app(\App\Modules\Notifications\Services\TelegramDelivery::class)->dispatch();
    app(\App\Modules\Notifications\Services\BaleDelivery::class)->dispatch();
})
    ->name('bale:deliver')->everyMinute()->withoutOverlapping(10);

Schedule::command('sales:tax-inquire --limit=10')->everyMinute()->withoutOverlapping(20);

Schedule::call(fn () => app(MeetingReminders::class)->dispatch())->name('planning:meeting-reminders')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Planning\Services\TaskPlanning::class)->dispatch())->name("planning:recurrences")->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\OperationsNotices::class)->dispatch())->name("operations:notices")->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\AssetService::class)->reminders())->name("operations:asset-reminders")->hourly()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\ChatNotices::class)->dispatch())->name("operations:chat-notices")->everyMinute()->withoutOverlapping(10);

Artisan::command('intelligence:dispatch',function():int {$this->info('SLA notifications: '.app(\App\Modules\Intelligence\Services\SlaService::class)->dispatch());$this->info('Automation completions: '.app(\App\Modules\Intelligence\Services\AutomationRunner::class)->dispatch());return 0;})->purpose('Dispatch authorized SLA notifications and durable automation rules');
Schedule::command('intelligence:dispatch')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Intelligence\Services\IntegrationDispatcher::class)->dispatch())->name("intelligence:integrations")->everyMinute()->withoutOverlapping(10);

Schedule::call(fn()=>app(\App\Modules\Intelligence\Services\CrmCalls::class)->reconcile())->name("intelligence:crm-history")->everyMinute()->withoutOverlapping(10);

Artisan::command('office:readiness {--offline} {--strict} {--json}',function():int {$report=app(\App\Support\Operations\Readiness::class)->report((bool)$this->option('offline'));if($this->option('json')){$this->line(json_encode($report,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));}else{$this->table(['Check','State','Action'],array_map(fn($c)=>[$c['label'],$c['status'],$c['action']],$report['checks']));}return !$report['healthy']||($this->option('strict')&&collect($report['checks'])->contains('status','warning'))?1:0;})->purpose('Report redacted runtime readiness without changing configuration');
Artisan::command('office:retention-report {--days=365}',function():int {$days=filter_var($this->option('days'),FILTER_VALIDATE_INT);if(!$days||$days<30||$days>3650){$this->error('Days must be30..3650.');return 1;}$this->line(json_encode(app(\App\Support\Operations\Readiness::class)->retention($days),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));return 0;})->purpose('Read-only retention candidate counts; never delete records');
Schedule::call(fn()=>app(\App\Support\Operations\RuntimeHealth::class)->beat('scheduler'))->name('office:runtime-heartbeat')->everyMinute();

Artisan::command('office:recovery-drill {--execute}',function():int {if(!$this->option('execute')){$this->info('Dry run. --execute verifies only the local office_automation_test database, restores into a unique temporary test database, checks counts/CHECKDB and removes only that newly created restore target. Production is refused.');return 0;}try{$result=app(\App\Support\Operations\RecoveryDrill::class)->run();$this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));return 0;}catch(\Throwable $e){$this->error('Isolated test recovery drill failed: '.$e->getMessage());return 1;}})->purpose('Guarded local synthetic SQL Server backup/restore verification; never production');

Schedule::call(fn () => app(\App\Modules\Notifications\Services\TelegramDelivery::class)->poll())
    ->name('telegram:poll')->everyMinute()->withoutOverlapping(2);
