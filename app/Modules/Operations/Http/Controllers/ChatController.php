<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Operations\Models\ChatChannel;
use App\Modules\Operations\Models\ChatMessage;
use App\Modules\Operations\Services\ChatAccess;
use App\Modules\Operations\Services\ChatService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class ChatController extends Controller
{
    private function guard(Request $r): void
    {
        app(OperationsController::class)->guard($r);
        abort_unless(Schema::hasTable('chat_channels'), 503);
    }

    public function index(Request $r, ChatAccess $access)
    {
        $this->guard($r);
        $channels = $access->visible($r->user())->orderByDesc('updated_at')->paginate(30)->withQueryString();
        $channels->through(function ($channel) use ($r, $access) {
            $m = $access->member($r->user(), $channel);

            return ['id' => $channel->id, 'title' => $channel->kind === 'direct' ? $channel->members()->where('user_id', '!=', $r->user()->id)->with('user:id,name')->first()?->user?->name ?? 'گفت‌وگوی مستقیم' : $channel->title, 'kind' => $channel->kind, 'is_archived' => $channel->is_archived, 'updated_at' => $channel->updated_at, 'unread' => $channel->messages()->where('sender_id', '!=', $r->user()->id)->where('id', '>', max($m->last_read_id, $m->visible_after_id))->count()];
        });

        return Inertia::render('Operations/Chat/Index', ['channels' => $channels, 'managedChannels' => ChatChannel::whereIn('department_id', Department::where('is_active', true)->where('manager_id', $r->user()->id)->select('id'))->orderBy('title')->get(['id', 'title']), 'users' => User::operational()->where('status', 'active')->where('id', '!=', $r->user()->id)->with('departments:id,name')->orderBy('name')->get(['id', 'name']), 'departments' => Department::where('is_active', true)->where('manager_id', $r->user()->id)->get(['id', 'name'])]);
    }

    public function create(Request $r, ChatService $service)
    {
        $this->guard($r);
        $v = $r->validate(['kind' => 'required|in:direct,group', 'title' => 'required|string|max:150', 'department_id' => 'nullable|integer|exists:departments,id', 'members' => 'required|array|min:1|max:100', 'members.*' => 'integer|distinct|exists:users,id']);
        $channel = $service->create($r->user(), $v);

        return redirect()->route('operations.chat.show', $channel)->with('success', 'گفت‌وگو آماده است.');
    }

    private function rows($query)
    {
        return $query->with(['sender:id,name', 'documents.document'])->get()->map(fn ($m) => ['id' => $m->id, 'sender_id' => $m->sender_id, 'sender' => $m->sender?->name, 'body' => $m->body, 'reference' => $this->reference($m), 'created_at' => $m->created_at, 'documents' => $m->documents->map(fn ($l) => ['id' => $l->document_id, 'title' => $l->document?->title])]);
    }

    private function reference(ChatMessage $message): ?array
    {
        $target = match ($message->reference_type) {
            'task' => Task::find($message->reference_id),'document' => Document::find($message->reference_id),default => null
        };
        if (! $target || ! Gate::forUser(request()->user())->allows('view', $target)) {
            return null;
        }

        return ['title' => $target->title, 'url' => route($message->reference_type === 'task' ? 'tasks.show' : 'documents.download', $target, false)];
    }

    public function references(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['type' => 'required|in:task,document', 'q' => 'required|string|min:2|max:100']);
        $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v['q']).'%';
        $q = $v['type'] === 'task' ? app(TaskAccessService::class)->applyScope(Task::where('is_active', true), $r->user(), 'tasks.view') : Document::where('is_active', true);
        $rows = $q->where('title', 'like', $like)->latest('id')->limit(100)->get()->filter(fn ($target) => Gate::forUser($r->user())->allows('view', $target))->take(20)->map(fn ($target) => ['id' => $target->id, 'title' => $target->title])->values();

        return response()->json(['references' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $r, ChatChannel $channel, ChatAccess $access)
    {
        $this->guard($r);
        $member = $access->member($r->user(), $channel);
        $manage = $access->manage($r->user(), $channel);
        abort_unless($member || $manage, 404);

        return Inertia::render('Operations/Chat/Show', ['channel' => array_merge($channel->toArray(), ['title' => $channel->kind === 'direct' ? ($channel->members()->where('user_id', '!=', $r->user()->id)->with('user:id,name')->first()?->user?->name ?? 'گفت‌وگوی مستقیم') : $channel->title]), 'messages' => $member ? $this->rows($channel->messages()->where('id', '>', $member->visible_after_id)->latest('id')->limit(50))->reverse()->values() : [], 'canRead' => (bool) $member, 'canManage' => $manage, 'members' => $manage ? $channel->members()->where('is_active', true)->with('user:id,name')->get()->map(fn ($m) => ['id' => $m->user_id, 'name' => $m->user?->name]) : [], 'users' => $manage ? User::operational()->where('status', 'active')->when($channel->department_id, fn ($q, $id) => $q->where(fn ($q) => $q->whereHas('departments', fn ($d) => $d->where('departments.id', $id))->orWhere('id', $r->user()->id)))->orderBy('name')->get(['id', 'name']) : []]);
    }

    public function messages(Request $r, ChatChannel $channel, ChatAccess $access)
    {
        $this->guard($r);
        $member = $access->member($r->user(), $channel);
        abort_unless($member, 404);
        $v = $r->validate(['after' => 'nullable|integer|min:0', 'before' => 'nullable|integer|min:1']);
        abort_if(isset($v['after'],$v['before']), 422);
        $q = $channel->messages()->where('id', '>', $member->visible_after_id);
        $rows = isset($v['after']) ? $this->rows($q->where('id', '>', $v['after'])->orderBy('id')->limit(100)) : $this->rows($q->when($v['before'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))->latest('id')->limit(50))->reverse()->values();

        return response()->json(['messages' => $rows, 'archived' => $channel->is_archived])->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $r, ChatChannel $channel, ChatService $service)
    {
        $this->guard($r);
        $v = $r->validate(['body' => 'nullable|string|max:10000', 'request_key' => 'required|uuid', 'reference_type' => 'nullable|in:task,document', 'reference_id' => 'required_with:reference_type|nullable|integer|min:1', 'file' => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,txt,zip']);
        $message = $service->send($r->user(), $channel, $v['body'] ?? '', $v['request_key'], $r->file('file'), empty($v['reference_type']) ? null : ['type' => $v['reference_type'], 'id' => $v['reference_id']]);

        return response()->json(['message' => $this->rows(ChatMessage::whereKey($message->id))->first()], 201)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $r, ChatChannel $channel, ChatService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'title' => 'required|string|max:150', 'members' => 'required|array|max:100', 'members.*' => 'integer|distinct|exists:users,id', 'is_archived' => 'required|boolean']);
        $service->update($r->user(), $channel, $v);

        return back()->with('success', 'اعضا و وضعیت گفت‌وگو ذخیره شدند.');
    }

    public function read(Request $r, ChatChannel $channel, ChatService $service)
    {
        $this->guard($r);
        $v = $r->validate(['last_id' => 'required|integer|min:0']);
        $service->read($r->user(), $channel, $v['last_id']);

        return response()->noContent();
    }
}
