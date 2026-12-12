<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Documents\Contracts\DocumentStorageContract;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Operations\Models\ChatChannel;
use App\Modules\Operations\Models\ChatMessage;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Tasks\Models\Task;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ChatService
{
    private function ids(User $u, array $ids, ?int $department): array
    {
        $ids = array_values(array_unique(array_merge([$u->id], array_map('intval', $ids))));
        $q = User::whereIn('id', $ids)->where('status', 'active');
        if ($department) {
            $unit = Department::whereKey($department)->where('is_active', true)->where('manager_id', $u->id)->firstOrFail();
            $q->where(fn ($q) => $q->whereHas('departments', fn ($d) => $d->where('departments.id', $department))->orWhere('id', $unit->manager_id));
        }
        if ($q->count() !== count($ids)) {
            throw ValidationException::withMessages(['members' => 'فقط افراد فعال و مجاز قابل انتخاب هستند.']);
        }

        return $ids;
    }

    public function create(User $u, array $v): ChatChannel
    {
        abort_unless($u->isActive(), 403);

        return DB::transaction(function () use ($u, $v) {
            OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $department = empty($v['department_id']) ? null : (int) $v['department_id'];
            $ids = $this->ids($u, $v['members'], $department);
            $kind = $v['kind'];
            abort_unless(in_array($kind, ['direct', 'group'], true), 422);
            $key = null;
            if ($kind === 'direct') {
                abort_unless(count($ids) === 2 && ! $department, 422, 'گفت‌وگوی مستقیم باید دقیقاً دو عضو داشته باشد.');
                sort($ids);
                $key = implode(':', $ids);
                $prior = ChatChannel::where('direct_key', $key)->first();
                if ($prior) {
                    return $prior;
                }
            }
            $c = ChatChannel::create(['kind' => $kind, 'title' => $v['title'], 'department_id' => $department, 'created_by' => $u->id, 'direct_key' => $key]);
            foreach ($ids as $id) {
                $this->add($u, $c, $id, 0);
            }app(AuditService::class)->record('chat.channel.created', $c, null, ['kind' => $kind]);

            return $c;
        });
    }

    private function add(User $actor, ChatChannel $channel, int $user, int $after): void
    {
        $channel->members()->updateOrCreate(['user_id' => $user], ['is_active' => true, 'visible_after_id' => $after, 'last_read_id' => $after]);
        DB::table('chat_member_events')->insert(['channel_id' => $channel->id, 'user_id' => $user, 'actor_id' => $actor->id, 'action' => 'joined', 'visible_after_id' => $after, 'created_at' => now()]);
    }

    public function update(User $u, ChatChannel $channel, array $v): void
    {
        DB::transaction(function () use ($u, $channel, $v) {
            $c = ChatChannel::whereKey($channel->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(ChatAccess::class)->manage($u, $c), 403);
            abort_if($c->revision !== (int) $v['revision'], 409);
            $ids = $this->ids($u, $v['members'], $c->department_id);
            $last = (int) $c->messages()->max('id');
            foreach ($c->members()->where('is_active', true)->get() as $member) {
                if (! in_array($member->user_id, $ids, true)) {
                    $member->update(['is_active' => false]);
                    DB::table('chat_member_events')->insert(['channel_id' => $c->id, 'user_id' => $member->user_id, 'actor_id' => $u->id, 'action' => 'removed', 'visible_after_id' => $member->visible_after_id, 'created_at' => now()]);
                }
            }
            foreach ($ids as $id) {
                if (! $c->members()->where('user_id', $id)->where('is_active', true)->exists()) {
                    $this->add($u, $c, $id, $last);
                }
            }
            $c->update(['title' => $v['title'], 'is_archived' => $v['is_archived'], 'revision' => $c->revision + 1]);
            app(AuditService::class)->record('chat.members.updated', $c, null, ['revision' => $c->revision]);
        });
    }

    public function send(User $u, ChatChannel $channel, string $body, string $key, ?UploadedFile $file = null, ?array $reference = null): ChatMessage
    {
        $stored = null;
        try {
            return DB::transaction(function () use ($u, $channel, $body, $key, $file, $reference, &$stored) {
                $c = ChatChannel::whereKey($channel->id)->lockForUpdate()->firstOrFail();
                abort_unless(app(ChatAccess::class)->member($u, $c), 403);
                abort_if($c->is_archived, 409, 'گفت‌وگو بایگانی شده است.');
                $body = trim($body);
                if ($body === '' && ! $file) {
                    throw ValidationException::withMessages(['body' => 'متن یا فایل پیام را وارد کنید.']);
                }
                if (mb_strlen($body) > 10000) {
                    throw ValidationException::withMessages(['body' => 'متن پیام بیش از حد طولانی است.']);
                }
                if ($reference) {
                    $target = match ($reference['type'] ?? '') {
                        'task' => Task::findOrFail($reference['id'] ?? 0),'document' => Document::findOrFail($reference['id'] ?? 0),default => abort(422)
                    };
                    abort_unless(Gate::forUser($u)->allows('view', $target), 403);
                    $reference = ['type' => $reference['type'], 'id' => (int) $target->id];
                }
                $fingerprint = hash('sha256', $c->id.'|'.$body.'|'.($file ? hash_file('sha256', $file->getPathname()) : '').'|'.json_encode($reference, JSON_THROW_ON_ERROR));
                $prior = ChatMessage::where('request_key', $key)->first();
                if ($prior) {
                    abort_unless($prior->sender_id === $u->id && $prior->channel_id === $c->id && hash_equals($prior->fingerprint, $fingerprint), 409);

                    return $prior;
                }
                $message = ChatMessage::create(['channel_id' => $c->id, 'sender_id' => $u->id, 'body' => $body, 'request_key' => $key, 'fingerprint' => $fingerprint, 'reference_type' => $reference['type'] ?? null, 'reference_id' => $reference['id'] ?? null, 'created_at' => now()]);
                $c->touch();
                foreach ($c->members()->where('is_active', true)->where('user_id', '!=', $u->id)->get() as $member) {
                    DB::table('chat_notices')->insert(['message_id' => $message->id, 'recipient_id' => $member->user_id, 'status' => 'pending', 'created_at' => now()]);
                }
                if ($file) {
                    $stored = app(DocumentService::class)->create(['title' => $file->getClientOriginalName()], $file, $u, $message, 'chat');
                }

                return $message;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                foreach ($stored->versions as $version) {
                    app(DocumentStorageContract::class)->delete($version->disk, $version->path);
                }
            }
            throw $e;
        }
    }

    public function read(User $u, ChatChannel $channel, int $last): void
    {
        DB::transaction(function () use ($u, $channel, $last) {
            $c = ChatChannel::whereKey($channel->id)->lockForUpdate()->firstOrFail();
            $m = app(ChatAccess::class)->member($u, $c);
            abort_unless($m, 403);
            $last = min($last, (int) $c->messages()->max('id'));
            if ($last > $m->last_read_id) {
                $m->update(['last_read_id' => $last]);
            }
        });
    }
}
