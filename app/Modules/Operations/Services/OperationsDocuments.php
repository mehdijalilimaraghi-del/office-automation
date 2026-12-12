<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\ChatMessage;
use App\Modules\Operations\Models\EmployeeRecord;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Models\ProcurementCase;
use Illuminate\Database\Eloquent\Model;

final class OperationsDocuments
{
    public function view(User $u, Model $target): bool
    {
        return match (true) {
            $target instanceof BusinessRequest => app(OperationsAccess::class)->view($u, $target),$target instanceof EmployeeRecord => app(HrService::class)->view($u, $target), $target instanceof ChatMessage => app(ChatAccess::class)->message($u, $target),$target instanceof ProcurementCase => app(OperationsAccess::class)->staff($u, 'procurement'),$target instanceof OrganizationAsset => app(AssetService::class)->visible($u)->whereKey($target->id)->exists(),default => false
        };
    }

    public function assertUploadLocked(User $u, Model $target, ?string $purpose): void
    {
        if ($target instanceof ChatMessage) {
            $message = $target->newQuery()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless($purpose === 'chat' && $message->sender_id === $u->id && app(ChatAccess::class)->message($u, $message) && ! $message->documents()->exists(), 403);

            return;
        }

        if ($target instanceof ProcurementCase || $target instanceof OrganizationAsset) {
            $current = $target->newQuery()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_if($current->revision !== $target->revision, 409);
            $domain = $target instanceof ProcurementCase ? 'procurement' : 'assets';
            abort_unless(app(OperationsAccess::class)->staff($u, $domain), 403);
            $current->increment('revision');
            app(AuditService::class)->record('operations.document.added', $current, null, ['revision' => $current->revision]);

            return;
        }
        $current = $target->newQuery()->whereKey($target->id)->lockForUpdate()->firstOrFail();
        abort_if($current->revision !== $target->revision, 409, 'پرونده تغییر کرده است.');
        if ($current instanceof BusinessRequest) {
            $owner = $current->requester_id === $u->id && in_array($current->status, ['draft', 'returned'], true);
            $response = $purpose === 'response' && $current->status === 'approved' && app(OperationsAccess::class)->staff($u, OperationsAccess::KINDS[$current->kind]);
            abort_unless($u->isActive() && (($purpose !== 'response' && $owner) || $response), 403);
        } elseif ($current instanceof EmployeeRecord) {
            abort_unless(app(OperationsAccess::class)->staff($u, 'hr'), 403);
        } else {
            abort(403);
        }
        $current->increment('revision');
        app(AuditService::class)->record('operations.document.added', $current, null, ['revision' => $current->revision, 'purpose' => $purpose]);
    }
}
