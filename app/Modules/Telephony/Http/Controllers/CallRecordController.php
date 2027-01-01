<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CallRecordController
{
    public function index(Request $request, TelephonyAccessService $access): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'record_id'=>['nullable','integer','min:1'],
            'direction' => ['nullable', 'in:incoming,outgoing,internal'],
            'result' => ['nullable', 'in:answered,missed,busy,cancelled,failed,abandoned,dialed,voicemail,closed'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'mailbox' => ['nullable', 'boolean'],
        ]);
        $mailbox = $request->boolean('mailbox');
        $timeZone = config('telephony.timezone');
        $query = $access->scope(CallRecord::query(), $request->user(), $mailbox)
            ->when($filters['record_id']??null,fn(Builder $query,int $id)=>$query->whereKey($id))
            ->when($mailbox, fn (Builder $query) => $query->whereNotNull('voicemail_path'))
            ->when($filters['direction'] ?? null, fn (Builder $query, string $direction) => $query->where('direction', $direction))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('started_at', '>=', CarbonImmutable::parse($from, $timeZone)->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('started_at', '<', CarbonImmutable::parse($to, $timeZone)->addDay()->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $pattern = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], trim($search)).'%';
                $query->where(function (Builder $query) use ($pattern): void {
                    foreach (['source_extension', 'target_extension', 'caller_number', 'dialed_number', 'caller_name'] as $field) {
                        $query->orWhere($field, 'like', $pattern);
                    }
                    $query->orWhereHas('participants', fn ($query) => $query->where('extension', 'like', $pattern)->orWhere('label', 'like', $pattern));
                });
            });
        $query->when($filters['result'] ?? null, fn (Builder $query, string $result) => $query->where('result', $result));
        $stats = [
            'total' => (clone $query)->count(),
            'missed' => (clone $query)->where('result', 'missed')->count(),
            'busy' => (clone $query)->where('result', 'busy')->count(),
            'abandoned' => (clone $query)->where('result', 'abandoned')->count(),
            'answered' => (clone $query)->where('result', 'answered')->count(),
            'closed' => (clone $query)->where('result', 'closed')->count(),
        ];
        $records = $query->orderByDesc('started_at')->orderByDesc('id')->paginate(25)->withQueryString();
        $audioIds = $access->scope(CallRecord::query()->whereIn('id', $records->pluck('id'))->whereNotNull('voicemail_path'), $request->user(), true)->pluck('id')->all();
        $records->getCollection()->load(['participants', 'followers' => fn ($q) => $q->wherePivot('responsible', true)->select('users.id', 'users.name')]);
        $crm=app(\App\Modules\Intelligence\Services\CrmCalls::class)->projection($request->user(),$records->getCollection());
        $taskLinks=app(\App\Modules\Intelligence\Services\CrmCalls::class)->enabled()?\App\Modules\Intelligence\Models\CrmCallLink::whereIn('call_id',$records->pluck('id'))->get()->keyBy('call_id'):collect();
        $linkedTasks=\App\Modules\Tasks\Models\Task::whereIn('id',$taskLinks->pluck('task_id')->filter()->all())->get()->filter(fn($task)=>\Illuminate\Support\Facades\Gate::forUser($request->user())->allows('view',$task))->keyBy('id');
        $canLinkTask=app(\App\Modules\Intelligence\Services\CrmCalls::class)->enabled()&&$request->user()->hasPermission('tasks.update');
        $records->through(fn (CallRecord $record) => [
            'linked_task'=>isset($linkedTasks[$taskLinks[$record->id]->task_id??0])?$linkedTasks[$taskLinks[$record->id]->task_id]->only(['id','title']):null,
            'can_link_task'=>$canLinkTask,
            'customer'=>$crm[$record->id]??null,
            'id' => $record->id, 'direction' => $record->direction, 'result' => $record->result,
            'follow_up_name' => $record->followers->first()?->name,
            'source_extension' => $record->source_extension, 'target_extension' => $record->target_extension,
            'caller_number' => $record->caller_number, 'callback_number' => $record->callback_number, 'dialed_number' => $record->dialed_number,
            'caller_display_number' => app(\App\Core\ExternalParties\Services\PhoneIdentityService::class)->displayNumber($record->caller_number),
            'participants' => $record->participants->map(fn ($participant) => $participant->only(['extension', 'label']))->values(),
            'caller_name' => $record->caller_name, 'started_at' => $record->started_at->toIso8601String(),
            'duration_seconds' => $record->duration_seconds, 'connected_seconds' => $record->connected_seconds,
            'voicemail_seconds' => in_array($record->id, $audioIds) ? $record->voicemail_seconds : null,
            'audio_url' => in_array($record->id, $audioIds) ? route('telephony.calls.voicemail', $record->id) : null,
        ]);

        return Inertia::render('Telephony/Calls', [
            'records' => $records, 'filters' => $filters, 'stats' => $stats,
            'timeZone' => $timeZone,
            'canManage' => $access->administers($request->user()),
            'canAssign' => $request->user()->managedDepartments()->where('is_active', true)->exists(),
        ]);
    }

    public function voicemail(Request $request, int $record, TelephonyAccessService $access): BinaryFileResponse
    {
        $message = CallRecord::query()->findOrFail($record);
        abort_unless($access->mayRead($message, $request->user(), true), 403);
        abort_unless($message->voicemail_path && Storage::disk('local')->exists($message->voicemail_path), 404);
        $headers = ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $path = Storage::disk('local')->path($message->voicemail_path);

        return $request->boolean('download')
            ? response()->download($path, 'voicemail-'.$message->id.'.wav', $headers)
            : response()->file($path, $headers);
    }
}
