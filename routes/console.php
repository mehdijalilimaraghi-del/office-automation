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

Schedule::command('sales:tax-inquire --limit=10')->everyMinute()->withoutOverlapping(20);

Schedule::call(fn () => app(MeetingReminders::class)->dispatch())->name('planning:meeting-reminders')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Planning\Services\TaskPlanning::class)->dispatch())->name("planning:recurrences")->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\OperationsNotices::class)->dispatch())->name("operations:notices")->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\AssetService::class)->reminders())->name("operations:asset-reminders")->hourly()->withoutOverlapping(10);

Schedule::call(fn () => app(\App\Modules\Operations\Services\ChatNotices::class)->dispatch())->name("operations:chat-notices")->everyMinute()->withoutOverlapping(10);
