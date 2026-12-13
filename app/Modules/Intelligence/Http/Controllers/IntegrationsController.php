<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Services\EmailAccess;
use App\Modules\Intelligence\Models\IntegrationJob;
use App\Modules\Intelligence\Models\IntegrationProvider;
use App\Modules\Intelligence\Models\IntelligenceSetting;
use App\Modules\Intelligence\Services\EndpointPolicy;
use App\Modules\Intelligence\Services\IntegrationStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class IntegrationsController extends Controller
{
    private function guard(Request $r): void
    {
        abort_unless($r->user()->isActive() && $r->user()->hasPermission('settings.manage'), 403);
        abort_unless(Schema::hasTable('integration_providers'), 503);
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $providers = IntegrationProvider::where('owner_id', $r->user()->id)->whereIn('driver', ['webhook', 'sms', 'storage', 'email'])->orderBy('name')->get()->map(function ($row) {
            return [...$row->toArray(), 'has_secret' => ! empty($row->secrets['bearer_token'])];
        });
        $jobs = IntegrationJob::where('owner_id', $r->user()->id)->latest('id')->paginate(25);

        return Inertia::render('Intelligence/Integrations', ['emailAccounts' => app(EmailAccess::class)->accounts($r->user())->get(['id', 'address']), 'storageDisks' => app(IntegrationStorage::class)->disks(), 'providers' => $providers, 'jobs' => $jobs, 'crmEnabled' => (bool) (IntelligenceSetting::find(1)?->configuration['pbx_crm_enabled'] ?? false)]);
    }

    public function crm(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['enabled' => 'required|boolean']);
        DB::transaction(function () use ($v) {
            $row = IntelligenceSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $config = $row->configuration;
            $config['pbx_crm_enabled'] = $v['enabled'];
            $row->update(['configuration' => $config, 'revision' => $row->revision + 1]);
            app(AuditService::class)->record('intelligence.crm.configuration', $row, null, ['enabled' => $v['enabled']]);
        });

        return back()->with('success', 'اتصال سوابق تماس به مشتری ذخیره شد.');
    }

    public function save(Request $r, EndpointPolicy $policy, ?IntegrationProvider $provider = null)
    {
        $this->guard($r);
        $v = $r->validate(['disk' => 'required_if:driver,storage|nullable|string|max:80', 'email_account_id' => 'required_if:driver,email|nullable|integer|exists:unit_email_accounts,id', 'email_to' => 'required_if:driver,email|nullable|array|max:10', 'email_to.*' => 'required|email:rfc|max:254', 'email_subject' => 'required_if:driver,email|nullable|string|max:255', 'email_body' => 'required_if:driver,email|nullable|string|max:4000', 'driver' => 'required|in:webhook,sms,storage,email', 'recipient' => 'required_if:driver,sms|nullable|string|max:100', 'recipient_field' => 'required_if:driver,sms|nullable|string|max:40|regex:/^[A-Za-z][A-Za-z0-9_]*$/', 'message_field' => 'required_if:driver,sms|nullable|string|max:40|different:recipient_field|regex:/^[A-Za-z][A-Za-z0-9_]*$/', 'message' => 'required_if:driver,sms|nullable|string|max:1000', 'name' => 'required|string|max:150', 'revision' => ($provider ? 'required' : 'nullable').'|integer|min:1', 'endpoint' => 'required_if:driver,webhook,sms|nullable|url:https|max:1000', 'allow_lan' => 'required|boolean', 'supports_idempotency' => 'required|boolean', 'is_active' => 'required|boolean', 'bearer_token' => 'nullable|string|max:4096', 'clear_secret' => 'required|boolean']);
        $host = strtolower(trim(parse_url($v['endpoint'] ?? '', PHP_URL_HOST) ?? '', '[]'));
        if ($v['driver'] === 'email') {
            $account = EmailAccount::findOrFail($v['email_account_id']);
            abort_unless($account->is_active && app(EmailAccess::class)->mailbox($r->user(), $account), 403);
        } elseif ($v['driver'] === 'storage') {
            app(IntegrationStorage::class)->validate($v['disk']);
        } else {
            $policy->inspect($v['endpoint'], [$host], $v['allow_lan']);
        }
        DB::transaction(function () use ($r, $v, $host, $provider) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $row = $provider ? IntegrationProvider::whereKey($provider->id)->lockForUpdate()->firstOrFail() : new IntegrationProvider(['owner_id' => $r->user()->id, 'driver' => $v['driver']]);
            abort_unless($row->owner_id === $r->user()->id && in_array($row->driver, ['webhook', 'sms', 'storage', 'email'], true), 403);
            if ($row->exists) {
                abort_unless($row->revision === (int) $v['revision'], 409);
                $row->revision++;
            } elseif (IntegrationProvider::where('owner_id', $r->user()->id)->count() >= 25) {
                abort(422, 'حداکثر ۲۵ اتصال قابل تعریف است.');
            }$secrets = $row->secrets ?? [];
            if ($v['clear_secret']) {
                $secrets = [];
            } elseif (! empty($v['bearer_token'])) {
                $secrets = ['bearer_token' => $v['bearer_token']];
            }$row->fill(['driver' => $v['driver'], 'name' => $v['name'], 'configuration' => ['endpoint' => $v['endpoint'] ?? '', 'allowed_hosts' => [$host], 'allow_lan' => $v['allow_lan'], ...collect($v)->only(['email_account_id', 'email_to', 'email_subject', 'email_body', 'disk', 'recipient', 'recipient_field', 'message_field', 'message'])->all()], 'secrets' => $secrets, 'is_active' => $v['is_active'], 'supports_idempotency' => $v['supports_idempotency']]);
            $row->save();
            app(AuditService::class)->record('intelligence.integration.saved', $row, null, ['revision' => $row->revision, 'is_active' => $row->is_active]);
        });

        return back()->with('success', 'اتصال ذخیره شد؛ ارسال فقط با اجرای قاعدهٔ فعال انجام می‌شود.');
    }
}
