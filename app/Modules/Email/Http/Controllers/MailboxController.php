<?php

declare(strict_types=1);

namespace App\Modules\Email\Http\Controllers;

use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Services\EmailAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class MailboxController
{
    public static function accountData(EmailAccount $account): array
    {
        return $account->only(['id', 'name', 'address', 'department_id', 'sent_folder', 'trash_folder', 'signature']);
    }

    public static function selection(Request $request): array
    {
        return $request->validate(['folder' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'], 'uidvalidity' => ['required', 'string', 'regex:/\A[0-9]{1,20}\z/']]);
    }

    public function index(Request $request, EmailAccess $access)
    {
        abort_unless($access->enter($request->user()), 403);
        $accounts = $access->accounts($request->user())->orderBy('name')->get();

        return Inertia::render('Email/Index', ['accounts' => $accounts->map(fn ($account) => self::accountData($account)), 'canAdminister' => $access->administer($request->user()), 'canManageUnits' => $request->user()->managedDepartments()->where('is_active', true)->exists()]);
    }

    public function folders(Request $request, EmailAccount $account, EmailAccess $access, MailboxGateway $gateway)
    {
        abort_unless($access->mailbox($request->user(), $account), 403);

        return response()->json($gateway->folders($account))->header('Cache-Control', 'private, no-store');
    }

    public function messages(Request $request, EmailAccount $account, EmailAccess $access, MailboxGateway $gateway)
    {
        abort_unless($access->mailbox($request->user(), $account), 403);
        $data = $request->validate(['folder' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'q' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F]/']]);

        return response()->json($gateway->messages($account, $data['folder'], (int) ($data['page'] ?? 1), $data['q'] ?? ''))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, EmailAccount $account, int $uid, EmailAccess $access, MailboxGateway $gateway)
    {
        abort_unless($uid > 0 && $uid <= 4294967295, 404);
        abort_unless($access->mailbox($request->user(), $account), 403);
        $data = self::selection($request);

        return Inertia::render('Email/Message', ['account' => self::accountData($account), 'selection' => [...$data, 'uid' => $uid], 'message' => $gateway->message($account, $data['folder'], $uid, $data['uidvalidity'])])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function attachment(Request $request, EmailAccount $account, int $uid, int $part, EmailAccess $access, MailboxGateway $gateway)
    {
        abort_unless($uid > 0 && $uid <= 4294967295 && $part >= 0 && $part < 100, 404);
        abort_unless($access->mailbox($request->user(), $account), 403);
        $data = self::selection($request);
        $file = $gateway->attachment($account, $data['folder'], $uid, $data['uidvalidity'], $part);
        $name = preg_replace('~[\x00-\x1F/\\\\]+~u', '_', $file['name']) ?: 'attachment';

        return response()->streamDownload(fn () => print ($file['content']), $name, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function change(Request $request, EmailAccount $account, int $uid, EmailAccess $access, MailboxGateway $gateway)
    {
        abort_unless($uid > 0 && $uid <= 4294967295, 404);
        abort_unless($access->mailbox($request->user(), $account), 403);
        $data = self::selection($request);
        $action = $request->validate(['action' => ['required', Rule::in(['read', 'unread', 'star', 'unstar', 'trash', 'delete', 'restore'])], 'confirmed' => $request->input('action') === 'delete' ? ['required', 'accepted'] : ['sometimes', 'boolean']]);
        if (in_array($action['action'], ['delete', 'restore'], true)) {
            abort_unless($data['folder'] === $account->trash_folder, 422);
        }
        $id = DB::table('unit_email_activities')->insertGetId(['account_id' => $account->id, 'user_id' => $request->user()->id, 'action' => $action['action'], 'reference' => hash('sha256', $data['folder'].'|'.$data['uidvalidity'].'|'.$uid), 'status' => 'started', 'created_at' => now(), 'updated_at' => now()]);
        try {
            $gateway->change($account, $data['folder'], $uid, $data['uidvalidity'], $action['action']);
        } catch (\Throwable $error) {
            DB::table('unit_email_activities')->where('id', $id)->update(['status' => 'unconfirmed', 'updated_at' => now()]);
            throw $error;
        }
        DB::table('unit_email_activities')->where('id', $id)->update(['status' => 'confirmed', 'updated_at' => now()]);

        return response()->json(['message' => 'تغییر روی سرور ایمیل تأیید شد.']);
    }
}
