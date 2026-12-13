<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Intelligence\Services\CrmCalls;
use App\Modules\Intelligence\Services\LiveCrmCalls;
use App\Modules\Intelligence\Services\SourceCatalog;
use App\Modules\Tasks\Models\Task;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class CrmCallsController extends Controller
{
    public function live(Request $r, LiveCrmCalls $service)
    {
        return response()->json(['calls' => $service->snapshot($r->user())])->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $r, LiveCrmCalls $service)
    {
        $v = $r->validate(['configuration_revision' => 'required|string|regex:/^[a-f0-9]{64}$/', 'calls' => 'present|array|max:100', 'calls.*' => 'array:id,extension,number,state', 'calls.*.id' => 'required|uuid|distinct', 'calls.*.extension' => 'required|string|regex:/^[1-9][0-9]{2,5}$/', 'calls.*.number' => 'required|string|regex:/^\+?[0-9]{7,20}$/', 'calls.*.state' => 'required|in:ringing,active']);
        $service->report($r->attributes->get('telephony_device'), $v);

        return response()->json(['accepted' => true])->header('Cache-Control', 'no-store');
    }

    private function guard(Request $r, CallRecord $call): void
    {
        abort_unless(app(CrmCalls::class)->enabled() && app(TelephonyAccessService::class)->mayRead($call, $r->user()), 403);
    }

    public function tasks(Request $r, CallRecord $call, SourceCatalog $catalog)
    {
        $this->guard($r, $call);
        $v = $r->validate(['q' => 'required|string|min:2|max:80']);
        $pattern = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v['q']).'%';
        $rows = $catalog->query($r->user(), 'task')->where('title', 'like', $pattern)->latest('id')->limit(100)->get()->filter(fn ($task) => Gate::forUser($r->user())->allows('update', $task))->take(20)->map(fn ($task) => $task->only(['id', 'title']))->values();

        return response()->json(['tasks' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function link(Request $r, CallRecord $call, CrmCalls $service)
    {
        $this->guard($r, $call);
        $v = $r->validate(['task_id' => 'required|integer|exists:tasks,id', 'expected_task_id' => 'present|nullable|integer']);
        $service->linkTask($r->user(), $call, Task::findOrFail($v['task_id']), $v['expected_task_id']);

        return back()->with('success', 'تماس به دستورکار مرتبط شد.');
    }
}
