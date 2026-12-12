<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Operations\Services\OperationsDocuments;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ResourceController extends Controller
{
    private function target(Request $r, string $kind, int $id, bool $write = false)
    {
        app(OperationsController::class)->guard($r);
        $target = match ($kind) {
            'procurement' => ProcurementCase::findOrFail($id),'asset' => OrganizationAsset::findOrFail($id),default => abort(404)
        };
        abort_unless(app(OperationsDocuments::class)->view($r->user(), $target), 404);
        if ($write) {
            abort_unless(app(OperationsAccess::class)->staff($r->user(), $kind === 'asset' ? 'assets' : 'procurement'), 403);
        }

        return $target;
    }

    public function index(Request $r, string $kind, int $id)
    {
        $target = $this->target($r, $kind, $id);
        $tasks = DB::table('operations_task_links')->where('target_type', $kind)->where('target_id', $id)->pluck('task_id');

        return response()->json(['revision' => $target->revision, 'documents' => $target->documents()->with('document')->get()->map(fn ($l) => ['id' => $l->document_id, 'title' => $l->document?->title]), 'tasks' => Task::whereIn('id', $tasks)->get()->filter(fn ($task) => Gate::forUser($r->user())->allows('view', $task))->map(fn ($task) => ['id' => $task->id, 'title' => $task->title, 'url' => route('tasks.show', $task, false)])->values()])->header('Cache-Control', 'private, no-store');
    }

    public function search(Request $r, string $kind, int $id)
    {
        $this->target($r, $kind, $id, true);
        $v = $r->validate(['q' => 'required|string|min:2|max:100']);
        $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v['q']).'%';

        return response()->json(['tasks' => app(TaskAccessService::class)->applyScope(Task::where('is_active', true), $r->user(), 'tasks.view')->where('title', 'like', $like)->latest('id')->limit(100)->get()->filter(fn ($task) => Gate::forUser($r->user())->allows('update', $task))->take(20)->map(fn ($task) => ['id' => $task->id, 'title' => $task->title])->values()])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $r, string $kind, int $id, DocumentService $documents)
    {
        $target = $this->target($r, $kind, $id, true);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'title' => 'required|string|max:255', 'file' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,txt']);
        abort_if($target->revision !== (int) $v['revision'], 409);
        $documents->create(['title' => $v['title']], $r->file('file'), $r->user(), $target, 'supporting');

        return response()->json(['saved' => true]);
    }

    public function link(Request $r, string $kind, int $id)
    {
        $target = $this->target($r, $kind, $id, true);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'task_id' => 'required|integer|exists:tasks,id']);
        DB::transaction(function () use ($r, $kind, $id, $target, $v) {
            $locked = $target->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($locked->revision !== (int) $v['revision'], 409);
            $this->target($r, $kind, $id, true);
            $task = Task::whereKey($v['task_id'])->firstOrFail();
            abort_unless(Gate::forUser($r->user())->allows('view', $task) && Gate::forUser($r->user())->allows('update', $task), 403);
            $exists = DB::table('operations_task_links')->where('target_type', $kind)->where('target_id', $id)->where('task_id', $task->id)->exists();
            if (! $exists) {
                DB::table('operations_task_links')->insert(['target_type' => $kind, 'target_id' => $id, 'task_id' => $task->id, 'linked_by' => $r->user()->id, 'created_at' => now()]);
                $locked->increment('revision');
                app(AuditService::class)->record('operations.task.linked', $locked, null, ['task_id' => $task->id]);
            }
        });

        return response()->json(['saved' => true]);
    }
}
