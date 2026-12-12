<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Operations\Services\OperationsSettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class OperationsController extends Controller
{
    public function guard(Request $r): void
    {
        abort_unless($r->user()->isActive(), 403);
        abort_unless(app(OperationsAccess::class)->ready(), 503, 'ساختار منابع و عملیات هنوز به‌روز نشده است.');
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $a = app(OperationsAccess::class);
        $counts = $a->visible($r->user())->selectRaw('kind,status,COUNT(*) as total')->groupBy('kind', 'status')->get();

        return Inertia::render('Operations/Index', ['summary' => $counts, 'staff' => array_combine(OperationsAccess::DOMAINS, array_map(fn ($domain) => $a->staff($r->user(), $domain), OperationsAccess::DOMAINS)), 'managers' => array_values(array_filter(OperationsAccess::DOMAINS, fn ($domain) => $a->manager($r->user(), $domain))), 'canConfigure' => $r->user()->hasPermission('settings.manage'), 'pending' => $a->pending($r->user())->latest('submitted_at')->limit(15)->get(['id', 'title', 'kind', 'status', 'submitted_at'])]);
    }

    public function settings(Request $r)
    {
        $this->guard($r);
        abort_unless($r->user()->hasPermission('settings.manage'), 403);

        return Inertia::render('Operations/Settings', ['settings' => OperationsSetting::findOrFail(1), 'departments' => Department::where('is_active', true)->with('manager:id,name')->orderBy('name')->get(['id', 'name', 'manager_id']), 'users' => User::operational()->where('status', 'active')->with('departments:id,name')->orderBy('name')->get(['id', 'name'])]);
    }

    public function saveSettings(Request $r, OperationsSettingsService $service)
    {
        $this->guard($r);
        abort_unless($r->user()->hasPermission('settings.manage'), 403);
        $rules = ['revision' => 'required|integer|min:1', 'approval_policies' => 'present|array', 'approval_policies.*' => 'array|max:20', 'approval_policies.*.*.type' => 'required|in:user,department,requester_manager', 'approval_policies.*.*.id' => 'required_unless:approval_policies.*.*.type,requester_manager|nullable|integer|min:1'];
        foreach (OperationsAccess::DOMAINS as $domain) {
            $rules[$domain.'.department_id'] = 'nullable|integer|exists:departments,id';
            $rules[$domain.'.delegates'] = 'present|array|max:100';
            $rules[$domain.'.delegates.*'] = 'integer|distinct|exists:users,id';
        }
        $v = $r->validate($rules);
        $service->save($r->user(), $v);

        return back()->with('success', 'تنظیمات منابع و عملیات ذخیره شد.');
    }

    public function delegates(Request $r, string $domain, OperationsSettingsService $service)
    {
        $this->guard($r);
        $a = app(OperationsAccess::class);
        abort_unless(in_array($domain, OperationsAccess::DOMAINS, true) && $a->manager($r->user(), $domain), 403);
        $s = OperationsSetting::findOrFail(1);

        return Inertia::render('Operations/Delegates', ['domain' => $domain, 'revision' => $s->revision, 'selected' => $s->configuration[$domain]['delegates'], 'users' => User::operational()->where('status', 'active')->whereHas('departments', fn ($q) => $q->where('departments.id', $s->configuration[$domain]['department_id']))->get(['id', 'name'])]);
    }

    public function saveDelegates(Request $r, string $domain, OperationsSettingsService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'delegates' => 'present|array|max:100', 'delegates.*' => 'required|integer|distinct|exists:users,id']);
        $service->delegates($r->user(), $domain, $v['delegates'], $v['revision']);

        return back()->with('success', 'مسئولان واحد ذخیره شدند.');
    }
}
