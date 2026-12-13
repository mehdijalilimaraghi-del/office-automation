<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Intelligence\Models\IdentityLink;
use App\Modules\Intelligence\Models\IntegrationProvider;
use App\Modules\Intelligence\Services\EndpointPolicy;
use App\Modules\Intelligence\Services\OrganizationIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class IdentityController extends Controller
{
    private function guard(Request $r): void
    {
        abort_unless($r->user()->isActive() && $r->user()->hasPermission('settings.manage'), 403);
        abort_unless(Schema::hasTable('identity_links'), 503);
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $providers = IntegrationProvider::where('owner_id', $r->user()->id)->where('driver', 'oidc')->orderBy('name')->get()->map(fn ($p) => [...$p->toArray(), 'has_secret' => ! empty($p->secrets['client_secret'])]);
        $links = IdentityLink::whereIn('provider_id', $providers->pluck('id'))->orderBy('id')->get()->map(fn ($l) => [...$l->toArray(), 'user_name' => User::find($l->user_id)?->name]);

        return Inertia::render('Intelligence/Identity', ['providers' => $providers, 'links' => $links, 'users' => User::where('status', 'active')->orderBy('name')->get(['id', 'name', 'username']), 'callback' => route('intelligence.identity.callback')]);
    }

    public function save(Request $r, EndpointPolicy $policy, ?IntegrationProvider $provider = null)
    {
        $this->guard($r);
        $v = $r->validate(['name' => 'required|string|max:150', 'revision' => ($provider ? 'required' : 'nullable').'|integer|min:1', 'issuer' => 'required|url:https|max:1000', 'client_id' => 'required|string|max:255', 'allowed_hosts' => 'required|array|min:1|max:10', 'allowed_hosts.*' => 'required|string|max:253|regex:/^[a-zA-Z0-9.:-]+$/', 'allow_lan' => 'required|boolean', 'token_auth_method' => 'required|in:client_secret_basic,client_secret_post,none', 'client_secret' => 'nullable|string|max:4096', 'clear_secret' => 'required|boolean', 'is_active' => 'required|boolean']);
        $policy->inspect($v['issuer'], $v['allowed_hosts'], $v['allow_lan']);
        DB::transaction(function () use ($r, $v, $provider) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $row = $provider ? IntegrationProvider::whereKey($provider->id)->lockForUpdate()->firstOrFail() : new IntegrationProvider(['owner_id' => $r->user()->id, 'driver' => 'oidc']);
            abort_unless($row->owner_id === $r->user()->id && $row->driver === 'oidc', 403);
            if ($row->exists) {
                abort_unless($row->revision === (int) $v['revision'], 409);
                $row->revision++;
            } elseif (IntegrationProvider::where('owner_id', $r->user()->id)->count() >= 25) {
                abort(422);
            }$secrets = $row->secrets ?? [];
            if ($v['clear_secret']) {
                $secrets = [];
            } elseif (! empty($v['client_secret'])) {
                $secrets = ['client_secret' => $v['client_secret']];
            }if ($v['is_active'] && $v['token_auth_method'] !== 'none' && empty($secrets['client_secret'])) {
                throw ValidationException::withMessages(['client_secret' => 'رمز اتصال ورود یکپارچه را وارد کنید.']);
            }$config = collect($v)->only(['issuer', 'client_id', 'allowed_hosts', 'allow_lan', 'token_auth_method'])->all();
            $row->fill(['name' => $v['name'], 'configuration' => $config, 'secrets' => $secrets, 'is_active' => $v['is_active']]);
            $row->save();
            app(AuditService::class)->record('intelligence.identity.provider_saved', $row, null, ['revision' => $row->revision, 'is_active' => $row->is_active]);
        });

        return back()->with('success', 'تنظیمات ورود یکپارچه ذخیره شد؛ ورود محلی همچنان در دسترس است.');
    }

    public function link(Request $r, IntegrationProvider $provider)
    {
        $this->guard($r);
        abort_unless($provider->owner_id === $r->user()->id && $provider->driver === 'oidc', 403);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'subject' => 'required|string|max:255', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($provider, $v) {
            IntegrationProvider::whereKey($provider->id)->lockForUpdate()->firstOrFail();
            $row = IdentityLink::firstOrNew(['provider_id' => $provider->id, 'subject_hash' => hash('sha256', $v['subject'])]);
            if ($row->exists) {
                $row->revision++;
            }$row->fill($v);
            $row->save();
            app(AuditService::class)->record('intelligence.identity.account_linked', $row, null, ['user_id' => $row->user_id, 'is_active' => $row->is_active]);
        });

        return back()->with('success', 'نگاشت حساب ذخیره شد.');
    }

    public function start(Request $r, int $provider, OrganizationIdentity $identity)
    {
        try {
            return redirect()->away($identity->start($r, $provider))->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    public function callback(Request $r, OrganizationIdentity $identity)
    {
        try {
            $user = $identity->complete($r);
            Auth::guard('web')->login($user, false);
            $r->session()->regenerate();
            app(AuditService::class)->record('auth.organization_identity.login', $user);

            return redirect()->intended(route('dashboard', absolute: false));
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    private function failed(\Throwable $e)
    {
        Log::warning('Organization identity login rejected', ['exception_class' => $e::class]);

        return redirect()->route('login')->with('status', 'ورود سازمانی انجام نشد. تنظیمات اتصال و نگاشت حساب را با مسئول سامانه بررسی کنید.');
    }
}
