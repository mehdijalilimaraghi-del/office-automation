<?php

declare(strict_types=1);

namespace App\Modules\Email\Console;

use App\Models\User;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Notifications\UnitEmailReceived;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CheckUnitEmail extends Command
{
    protected $signature = 'email:check';

    protected $description = 'Check active unit inboxes and notify their authorized users; never sends or deletes mail';

    public function handle(MailboxGateway $gateway): int
    {
        if (! Schema::hasTable('unit_email_accounts')) {
            $this->warn('Unit email schema not installed; no mailbox was accessed.');

            return self::SUCCESS;
        }
        $failed = 0;
        $checked = 0;
        $accounts = EmailAccount::where('is_active', true)->whereHas('department', fn ($query) => $query->where('is_active', true))->orderBy('last_polled_at')->limit(20)->get();
        foreach ($accounts as $account) {
            try {
                $page = $gateway->messages($account, 'INBOX', 1, '');
                $newest = max(array_column($page['items'], 'uid') ?: [0]);
                DB::transaction(function () use ($account, $page, $newest): void {
                    $locked = EmailAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
                    if (! $locked->is_active || ! $locked->department->is_active) {
                        return;
                    }
                    $validity = (string) $page['uidvalidity'];
                    if ($locked->inbox_uidvalidity === $validity && $locked->last_inbox_uid !== null && $newest > (int) $locked->last_inbox_uid) {
                        $ids = DB::table('unit_email_delegates')->where('department_id', $locked->department_id)->pluck('user_id');
                        $members = $locked->department->members()->operational()->where('status', 'active')->whereIn('users.id', $ids)->get();
                        $manager = User::whereKey($locked->department->manager_id)->where('status', 'active')->first();
                        if ($manager) {
                            $members->push($manager);
                        }
                        foreach ($members->unique('id') as $user) {
                            $user->notify(new UnitEmailReceived($locked->id, $locked->name));
                        }
                    }
                    $locked->update(['last_inbox_uid' => $locked->inbox_uidvalidity === $validity ? max($newest, (int) $locked->last_inbox_uid) : $newest, 'inbox_uidvalidity' => $validity, 'last_polled_at' => now(), 'last_poll_error_code' => null]);
                });
                $checked++;
            } catch (\Throwable) {
                $account->update(['last_polled_at' => now(), 'last_poll_error_code' => 'imap_unavailable']);
                $failed++;
            }
        }
        $this->info('Unit email: checked='.$checked.'; unavailable='.$failed.'. No email sent or deleted.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
