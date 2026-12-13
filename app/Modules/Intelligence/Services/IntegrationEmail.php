<?php

namespace App\Modules\Intelligence\Services;

use App\Models\User;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Models\EmailDraft;
use App\Modules\Email\Services\EmailAccess;
use App\Modules\Email\Services\EmailDraftService;
use App\Modules\Intelligence\Models\IntegrationJob;
use App\Modules\Intelligence\Models\IntegrationProvider;
use Illuminate\Support\Facades\DB;

final class IntegrationEmail
{
    public function account(User $user, IntegrationProvider $provider): EmailAccount
    {
        $account = EmailAccount::findOrFail($provider->configuration['email_account_id'] ?? 0);
        abort_unless($account->is_active && app(EmailAccess::class)->mailbox($user, $account), 403);

        return $account;
    }

    public function deliver(User $user, IntegrationProvider $provider, IntegrationJob $job): string
    {
        $account = $this->account($user, $provider);
        $config = $provider->configuration;
        $draft = DB::transaction(function () use ($job, $account, $user, $config) {
            $row = IntegrationJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'delivering' || strtolower($row->lease_token ?? '') !== strtolower($job->lease_token ?? '')) {
                throw new \DomainException('integration_lease_changed');
            }if ($row->email_draft_id) {
                return EmailDraft::findOrFail($row->email_draft_id);
            }$draft = app(EmailDraftService::class)->save($account, $user, ['to' => $config['email_to'], 'subject' => $config['email_subject'], 'body' => '<p>'.nl2br(e($config['email_body'])).'</p>']);
            $row->update(['email_draft_id' => $draft->id]);

            return $draft;
        });
        $this->account($user, $provider);
        if ($draft->status === 'sent') {
            return 'confirmed';
        }if (in_array($draft->status, ['sending', 'needs_review'], true)) {
            return 'unknown';
        }
        if ($draft->status !== 'draft' || (int) $draft->account_id !== $account->id || (int) $draft->created_by !== $user->id || $draft->subject !== $config['email_subject'] || $draft->recipients['to'] !== $config['email_to'] || ! empty($draft->recipients['cc']) || ! empty($draft->recipients['bcc']) || $draft->revision !== 1) {
            throw new \DomainException('integration_draft_changed');
        }
        $sent = app(EmailDraftService::class)->submit($draft, $user, $draft->revision);

        return $sent->status === 'sent' ? 'confirmed' : 'unknown';
    }
}
