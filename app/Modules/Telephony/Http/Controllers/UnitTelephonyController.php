<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Modules\Telephony\Models\UnitResponsibility;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitTelephonyController
{
    public function index(Request $request, TelephonyAccessService $access): Response
    {
        $query = Department::query()->where('is_active', true);
        if (! $access->administers($request->user())) {
            $query->where('manager_id', $request->user()->id);
        }
        $departments = $query->with(['members' => fn ($query) => $query->operational()->where('status', 'active')->orderBy('name')->select(['users.id', 'users.name'])])->orderBy('name')->get(['id', 'name']);
        abort_if($departments->isEmpty(), 403);
        $responsibilities = UnitResponsibility::query()->whereIn('department_id', $departments->pluck('id'))->get()->keyBy('department_id');

        return Inertia::render('Telephony/UnitSettings', [
            'departments' => $departments->map(fn (Department $department) => [
                'id' => $department->id, 'name' => $department->name,
                'responsible_user_id' => $responsibilities->get($department->id)?->user_id,
                'members' => $department->members->map(fn ($member) => $member->only(['id', 'name']))->values(),
            ]),
            'canManage' => $access->administers($request->user()),
        ]);
    }

    public function update(Request $request, int $department, TelephonyAccessService $access): RedirectResponse
    {
        $unit = Department::query()->findOrFail($department);
        abort_unless($access->mayAssign($request->user(), $unit), 403);
        $data = $request->validate(['user_id' => ['nullable', 'integer']]);
        $userId = $data['user_id'] ?? null;
        if ($userId !== null && ! $unit->members()->operational()->where('status', 'active')->where('users.id', $userId)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'مسئول باید از اعضای فعال همین واحد انتخاب شود.']);
        }
        if ($userId === null) {
            UnitResponsibility::query()->where('department_id', $unit->id)->delete();
        } else {
            UnitResponsibility::query()->updateOrCreate(['department_id' => $unit->id], ['user_id' => $userId, 'assigned_by' => $request->user()->id]);
        }

        return back()->with('success', 'مسئول تلفن واحد به‌روز شد؛ دسترسی به صندوق واحد بر همین اساس اعمال می‌شود.');
    }
}
