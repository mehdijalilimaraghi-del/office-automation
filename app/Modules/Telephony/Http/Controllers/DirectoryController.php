<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Core\ExternalParties\Services\PhoneIdentityService;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DirectoryController
{
    public function index(Request $request, PhoneIdentityService $directory, TelephonyAccessService $access): Response
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:80']]);
        $search = $directory->digits(trim($data['search'] ?? ''));
        $pattern = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search).'%';
        $canEdit = app(\App\Core\ExternalParties\Services\PhonebookAccessService::class)->mayManage($request->user());
        $external = $canEdit || $request->user()->hasPermission('external_parties.view');

        return Inertia::render('Telephony/Directory', [
            'search' => $search,
            'extensions' => Extension::query()->where('is_active', true)
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('number', 'like', $pattern)->orWhere('label', 'like', $pattern)))
                ->orderBy('number')->limit(50)->get(['number', 'label', 'owner_type']),
            'contacts' => $external ? $directory->search($search) : [],
            'canViewExternal' => $external,
            'canEditPhonebook' => $canEdit,
            'canManage' => $access->administers($request->user()),
            'canAssign' => $request->user()->managedDepartments()->where('is_active', true)->exists(),
        ]);
    }
}
