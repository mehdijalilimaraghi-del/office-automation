<?php

declare(strict_types=1);

namespace App\Modules\Documents\Policies;

use App\Models\User;
use App\Modules\Correspondence\Models\Correspondence;
use App\Modules\Correspondence\Services\CorrespondenceAccessService;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\ArchiveAccessService;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\ChatMessage;
use App\Modules\Operations\Models\EmployeeRecord;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Operations\Services\OperationsDocuments;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectSection;
use App\Modules\Tasks\Models\Task;
use Illuminate\Support\Facades\Gate;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('documents.view');
    }

    public function view(User $user, Document $document): bool
    {
        if (! $user->isActive() || ! $document->is_active) {
            return false;
        }

        $privateLinks = $document->links()->whereIn('linkable_type', [BusinessRequest::class, EmployeeRecord::class, ChatMessage::class, ProcurementCase::class, OrganizationAsset::class])->with('linkable')->get();
        if ($privateLinks->isNotEmpty()) {
            return $privateLinks->contains(fn ($link) => $link->linkable !== null && app(OperationsDocuments::class)->view($user, $link->linkable));
        }

        if ($document->archive_kind !== null) {
            return app(ArchiveAccessService::class)->canView($user, $document);
        }

        // Correspondence attachments must never bypass the letter's own access rules.
        $correspondenceLinks = $document->links()
            ->where('linkable_type', Correspondence::class)
            ->with('linkable')
            ->get();

        if ($correspondenceLinks->isNotEmpty()) {
            return $correspondenceLinks->contains(
                fn ($link) => $link->linkable instanceof Correspondence
                    && app(CorrespondenceAccessService::class)->canView($link->linkable, $user)
            );
        }

        // Explicit document-level access still requires the document permission.
        // Attachments linked to business records inherit access to that record.
        if ($user->hasPermission('documents.view')) {
            if ((int) $document->created_by === (int) $user->id) {
                return true;
            }

            if ($document->accesses()->where('user_id', $user->id)->exists()) {
                return true;
            }
        }

        foreach ($document->links()->with('linkable')->get() as $link) {
            $target = $link->linkable;

            if ($target instanceof Correspondence && app(CorrespondenceAccessService::class)->canView($target, $user)) {
                return true;
            }

            if ($target instanceof Task && Gate::forUser($user)->allows('view', $target)) {
                return true;
            }

            if ($target instanceof Project && Gate::forUser($user)->allows('view', $target)) {
                return true;
            }

            if ($target instanceof ProjectSection && $target->project !== null && Gate::forUser($user)->allows('view', $target->project)) {
                return true;
            }
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('documents.create');
    }

    public function update(User $user, Document $document): bool
    {
        if ($document->links()->whereIn('linkable_type', [BusinessRequest::class, EmployeeRecord::class, ChatMessage::class, ProcurementCase::class, OrganizationAsset::class])->exists()) {
            return false; // Confidential domain attachments are append-only; domain ACL remains authoritative.
        }

        return $this->view($user, $document) && $user->hasPermission('documents.update');
    }

    public function delete(User $user, Document $document): bool
    {
        if ($document->links()->whereIn('linkable_type', [BusinessRequest::class, EmployeeRecord::class, ChatMessage::class, ProcurementCase::class, OrganizationAsset::class])->exists()) {
            return false; // Confidential domain attachments are append-only; domain ACL remains authoritative.
        }

        return $this->view($user, $document)
            && $user->hasPermission('documents.delete')
            && (int) $document->created_by === (int) $user->id;
    }

    public function manageAccess(User $user, Document $document): bool
    {
        if ($document->links()->whereIn('linkable_type', [BusinessRequest::class, EmployeeRecord::class, ChatMessage::class, ProcurementCase::class, OrganizationAsset::class])->exists()) {
            return false; // Confidential domain attachments are append-only; domain ACL remains authoritative.
        }
        if ($document->archive_kind !== null && $document->archive_department_id !== null) {
            $archive = app(ArchiveAccessService::class);

            return $archive->canView($user, $document) && $archive->manages($user, $document->archive_department_id);
        }

        return $this->view($user, $document)
            && $user->hasPermission('documents.manage_access')
            && (int) $document->created_by === (int) $user->id;
    }
}
