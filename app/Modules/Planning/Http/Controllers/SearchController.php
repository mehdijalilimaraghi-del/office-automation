<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Correspondence\Models\Correspondence;
use App\Modules\Correspondence\Services\CorrespondenceAccessService;
use App\Modules\Documents\Models\Document;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Planning\Services\MeetingAccess;
use App\Modules\Projects\Models\Project;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class SearchController extends Controller
{
    public function __invoke(Request $r)
    {
        abort_unless($r->user()->isActive(), 403);
        $v = $r->validate(['q' => 'nullable|string|min:2|max:150']);
        $term = trim($v['q'] ?? '');
        $groups = [];
        if (mb_strlen($term) >= 2) {
            $u = $r->user();
            $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%';
            $tasks = app(TaskAccessService::class)->applyScope(Task::where('is_active', true), $u, 'tasks.view')->where('title', 'like', $like)->latest('id')->limit(20)->get(['id', 'title']);
            $groups['tasks'] = $tasks->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'url' => route('tasks.show', $t, false)]);
            $letters = app(CorrespondenceAccessService::class)->visibleToQuery(Correspondence::query(), $u)->where('subject', 'like', $like)->latest('id')->limit(20)->get(['id', 'subject']);
            $groups['correspondence'] = $letters->map(fn ($l) => ['id' => $l->id, 'title' => $l->subject, 'url' => route('correspondence.show', $l, false)]);
            $projects = Project::where('name', 'like', $like)->latest('id')->limit(200)->get()->filter(fn ($p) => Gate::forUser($u)->allows('view', $p))->take(20);
            $groups['projects'] = $projects->map(fn ($p) => ['id' => $p->id, 'title' => $p->name, 'url' => route('projects.show', $p, false)])->values();
            $docs = Document::where('is_active', true)->where('title', 'like', $like)->latest('id')->limit(200)->get()->filter(fn ($d) => Gate::forUser($u)->allows('view', $d))->take(20);
            $groups['documents'] = $docs->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'url' => $d->archive_kind ? route('archive.show', $d, false) : route('documents.download', $d, false)])->values();
            if (app(MeetingAccess::class)->ready()) {
                $groups['meetings'] = app(MeetingAccess::class)->visible($u)->where('title', 'like', $like)->latest('id')->limit(20)->get(['id', 'title'])->map(fn ($m) => ['id' => $m->id, 'title' => $m->title, 'url' => route('planning.meetings.show', $m, false)]);
            }
            if (app(OperationsAccess::class)->ready()) {
                $groups['requests'] = app(OperationsAccess::class)->visible($u)->where('title', 'like', $like)->latest('id')->limit(20)->get(['id', 'title'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->title, 'url' => route('operations.requests.show', $item, false)]);
            }
            if (in_array('organization', $u->permissionScopes('users.view'), true)) {
                $groups['employees'] = User::operational()->where('status', 'active')->where('name', 'like', $like)->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn ($person) => ['id' => $person->id, 'title' => $person->name, 'url' => route('users.index', [], false)]);
            }
        }

        return Inertia::render('Planning/Search', ['query' => $term, 'groups' => $groups]);
    }
}
