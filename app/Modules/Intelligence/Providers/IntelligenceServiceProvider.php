<?php

namespace App\Modules\Intelligence\Providers;

use App\Modules\Correspondence\Models\Correspondence;
use App\Modules\Intelligence\Contracts\DnsResolver;
use App\Modules\Intelligence\Services\AutomationEvents;
use App\Modules\Intelligence\Services\CrmCalls;
use App\Modules\Intelligence\Services\SystemDnsResolver;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Tasks\Models\Task;
use App\Modules\Telephony\Models\CallRecord;
use Illuminate\Support\ServiceProvider;

class IntelligenceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AutomationEvents::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes.php');
        CallRecord::created(fn ($call) => app(CrmCalls::class)->remember($call));
        Task::updated(function (Task $task) {
            if ($task->wasChanged('status') && $task->status === 'completed') {
                app(AutomationEvents::class)->capture('task.completed', 'task', $task);
            }
        });
        Correspondence::updated(function (Correspondence $letter) {
            if ($letter->wasChanged('registered_at') && $letter->registered_at) {
                app(AutomationEvents::class)->capture('letter.registered', 'letter', $letter);
            }
        });
        BusinessRequest::updated(function (BusinessRequest $request) {
            if ($request->wasChanged('status') && $request->status === 'approved') {
                app(AutomationEvents::class)->capture('request.approved', 'request', $request, ['generation' => $request->generation]);
            }
        });
        SalesDocument::updated(function (SalesDocument $document) {
            if ($document->wasChanged('status') && $document->status === 'approved') {
                app(AutomationEvents::class)->capture('sales_document.approved', 'sales_document', $document);
            }
        });
    }
}
