<?php

use App\Core\Departments\Http\Controllers\DepartmentController;
use App\Core\Departments\Http\Controllers\PositionController;
use App\Core\Permissions\Http\Controllers\PermissionController;
use App\Core\Roles\Http\Controllers\RoleController;
use App\Core\Roles\Http\Controllers\RolePermissionController;
use App\Core\Users\Http\Controllers\UserController;
use App\Core\Users\Http\Controllers\UserInvitationController;
use App\Core\CustomFields\Http\Controllers\CustomFieldController;
use App\Core\Settings\Http\Controllers\OrganizationSettingsController;
use App\Core\ExternalParties\Http\Controllers\ExternalPartyController;
use App\Modules\Projects\Http\Controllers\ProjectController;
use App\Modules\Projects\Http\Controllers\ProjectSectionController;
use App\Modules\Projects\Http\Controllers\ProjectMemberController;
use App\Modules\Projects\Http\Controllers\ProjectRoleController;
use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Documents\Http\Controllers\ArchiveController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Http\Controllers\ProfileController;
use App\Modules\Dashboard\Http\Controllers\DashboardController;
use App\Modules\Cartable\Http\Controllers\CartableController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Correspondence\Http\Controllers\CorrespondenceController;
use App\Modules\Correspondence\Http\Controllers\CorrespondencePrintController;
use App\Modules\Correspondence\Http\Controllers\CorrespondenceTemplateController;
use App\Modules\Correspondence\Http\Controllers\CreateProjectFromCorrespondenceController;
use App\Modules\Correspondence\Http\Controllers\CorrespondenceScannerController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));

Route::post('/correspondence/scanner/upload/{token}', [CorrespondenceScannerController::class, 'upload'])->middleware('throttle:10,1')->name('correspondence.scanner.upload');

Route::get('/users/invitations/{token}', [UserInvitationController::class, 'accept'])->middleware('guest')->name('users.invitation.accept');
Route::post('/users/invitations', [UserInvitationController::class, 'store'])->middleware('guest')->name('users.invitation.store');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/archive/departments', [\App\Modules\Documents\Http\Controllers\DepartmentArchiveController::class, 'index'])->name('archive.departments.index');
    Route::get('/archive/departments/{department}', [\App\Modules\Documents\Http\Controllers\DepartmentArchiveController::class, 'edit'])->name('archive.departments.edit');
    Route::put('/archive/departments/{department}', [\App\Modules\Documents\Http\Controllers\DepartmentArchiveController::class, 'update'])->name('archive.departments.update');
    Route::get('/archive/central', [ArchiveController::class, 'index'])->name('archive.central.index');
    Route::get('/archive/central/create', [ArchiveController::class, 'create'])->name('archive.central.create');
    Route::put('/archive/{document}/visibility', [ArchiveController::class, 'updateVisibility'])->whereNumber('document')->name('archive.visibility.update');
    Route::get('/archive/create', [ArchiveController::class, 'create'])->name('archive.create');
    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::post('/archive', [ArchiveController::class, 'store'])->name('archive.store');
    Route::put('/archive/locations', [ArchiveController::class, 'updateLocationCatalog'])
        ->middleware('permission:settings.manage')->name('archive.locations.update');
    Route::put('/archive/{document}/access', [ArchiveController::class, 'updateAccess'])->whereNumber('document')->name('archive.access.update');
    Route::delete('/archive/{document}/access/{user}', [ArchiveController::class, 'revokeAccess'])->whereNumber(['document', 'user'])->name('archive.access.destroy');
    Route::post('/archive/{document}/references', [ArchiveController::class, 'addReference'])->whereNumber('document')->name('archive.references.store');
    Route::put('/archive/approval-policy', [ArchiveController::class, 'updateApprovalPolicy'])
        ->middleware('permission:settings.manage')->name('archive.approval-policy.update');
    Route::get('/archive/{document}/correspondence-files/{file}', [ArchiveController::class, 'downloadCorrespondenceFile'])->whereNumber(['document', 'file'])->name('archive.correspondence-files.download');
    Route::get('/archive/{document}', [ArchiveController::class, 'show'])->whereNumber('document')->name('archive.show');
    Route::post('/archive/{document}/custody', [ArchiveController::class, 'recordCustody'])->whereNumber('document')->name('archive.custody.store');
    Route::post('/archive/{document}/versions', [ArchiveController::class, 'addVersion'])->whereNumber('document')->name('archive.versions.store');
    Route::prefix('archive/scanner')->name('archive.scanner.')->group(function (): void {
        Route::post('/start', [ArchiveController::class, 'startScan'])->name('start');
        Route::get('/status/{token}', [ArchiveController::class, 'scanStatus'])->name('status');
        Route::get('/preview/{token}', [ArchiveController::class, 'scanPreview'])->name('preview');
    });

    Route::get('/cartable', [CartableController::class, 'index'])->middleware('permission:cartable.view')->name('cartable.index');

    Route::get('/settings/correspondence-template', [CorrespondenceTemplateController::class, 'edit'])->middleware('permission:settings.manage')->name('correspondence.template.edit');
    Route::put('/settings/correspondence-template', [CorrespondenceTemplateController::class, 'update'])->middleware('permission:settings.manage')->name('correspondence.template.update');

    Route::prefix('correspondence')->name('correspondence.')->group(function (): void {
        Route::get('/', [CorrespondenceController::class, 'index'])->middleware('permission:correspondence.view')->name('index');
        Route::get('/create', [CorrespondenceController::class, 'create'])->middleware('permission:correspondence.create')->name('create');
        Route::get('/body-templates', [\App\Modules\Correspondence\Http\Controllers\CorrespondenceBodyTemplateController::class, 'index'])->middleware('permission:correspondence.create')->name('body-templates.index');
        Route::get('/body-templates/{template}', [\App\Modules\Correspondence\Http\Controllers\CorrespondenceBodyTemplateController::class, 'show'])->whereNumber('template')->middleware('permission:correspondence.create')->name('body-templates.show');
        Route::post('/body-templates', [\App\Modules\Correspondence\Http\Controllers\CorrespondenceBodyTemplateController::class, 'store'])->middleware('permission:correspondence.create')->name('body-templates.store');
        Route::get('/preview-token', [CorrespondencePrintController::class, 'previewToken'])->middleware('permission:correspondence.create')->name('preview.token');
        Route::post('/preview', [CorrespondencePrintController::class, 'preview'])->middleware('permission:correspondence.create')->name('preview');
        Route::get('/{correspondence}/edit', [CorrespondenceController::class, 'edit'])->name('edit');
        Route::get('/related-search', [CorrespondenceController::class, 'searchRelated'])->middleware('permission:correspondence.create')->name('related-search');
        Route::get('/{correspondence}/print', CorrespondencePrintController::class)->middleware('permission:correspondence.view')->name('print');
        Route::get('/{correspondence}', [CorrespondenceController::class, 'show'])->middleware('permission:correspondence.view')->name('show');
        Route::post('/', [CorrespondenceController::class, 'store'])->middleware('permission:correspondence.create')->name('store');
        Route::put('/{correspondence}', [CorrespondenceController::class, 'update'])->name('update');
        Route::delete('/{correspondence}', [CorrespondenceController::class, 'destroy'])->name('destroy');
        Route::post('/scanner/start', [CorrespondenceScannerController::class, 'start'])->middleware('permission:correspondence.create')->name('scanner.start');
        Route::get('/scanner/status/{token}', [CorrespondenceScannerController::class, 'status'])->middleware('permission:correspondence.create')->name('scanner.status');
        Route::get('/scanner/preview/{token}', [CorrespondenceScannerController::class, 'preview'])->middleware('permission:correspondence.create')->name('scanner.preview');
        Route::post('/{correspondence}/copies', [CorrespondenceController::class, 'addCopies'])->name('copies.store');
        Route::post('/{correspondence}/actions', [CorrespondenceController::class, 'action'])->name('actions.store');
        Route::post('/{correspondence}/create-project', CreateProjectFromCorrespondenceController::class)->middleware('permission:projects.create')->name('create-project');
        Route::put('/{correspondence}/external-tracking', [CorrespondenceController::class, 'updateExternalTracking'])->name('external-tracking.update');
        Route::post('/{correspondence}/register', [CorrespondenceController::class, 'register'])->name('register');
    });

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{provider}/check', [\App\Modules\Notifications\Http\Controllers\MessengerUserController::class, 'check'])
        ->whereIn('provider', ['bale', 'telegram'])->middleware('throttle:6,1,messenger-check:')->name('notifications.messenger.check');
    Route::post('/notifications/{provider}/test', [\App\Modules\Notifications\Http\Controllers\MessengerUserController::class, 'test'])
        ->whereIn('provider', ['bale', 'telegram'])->middleware('throttle:3,1,messenger-test:')->name('notifications.messenger.test');
    Route::middleware(['permission:settings.manage', 'throttle:10,1'])->prefix('settings/telegram/mozilla')->name('telegram.mozilla.')->group(function () {
        Route::post('/start', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'mozillaStart'])->name('start');
        Route::get('/callback', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'mozillaCallback'])->name('callback');
        Route::delete('/', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'mozillaForget'])->name('forget');
    });
    Route::get('/settings/telegram', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'edit'])->middleware('permission:settings.manage')->name('telegram.settings.edit');
    Route::put('/settings/telegram', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'configure'])->middleware('permission:settings.manage')->name('telegram.settings.update');
    Route::post('/settings/telegram/test-proxy', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'testProxy'])->middleware(['permission:settings.manage', 'throttle:4,1'])->name('telegram.settings.test-proxy');
    Route::delete('/settings/telegram', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'destroy'])->middleware('permission:settings.manage')->name('telegram.settings.destroy');
    Route::post('/notifications/telegram/pair', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'pair'])->middleware('throttle:6,1')->name('notifications.telegram.pair');
    Route::put('/notifications/telegram/preferences', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'preferences'])->name('notifications.telegram.preferences');
    Route::delete('/notifications/telegram', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'disconnect'])->name('notifications.telegram.disconnect');
    Route::put('/notifications/messenger-mode', [\App\Modules\Notifications\Http\Controllers\TelegramController::class, 'mode'])->name('notifications.messenger.mode');
    Route::get('/settings/bale', [\App\Modules\Notifications\Http\Controllers\BaleController::class, 'edit'])
        ->middleware('permission:settings.manage')->name('bale.settings.edit');
    Route::put('/settings/bale', [\App\Modules\Notifications\Http\Controllers\BaleController::class, 'configure'])
        ->middleware('permission:settings.manage')->name('bale.settings.update');
    Route::post('/notifications/bale/pair', [\App\Modules\Notifications\Http\Controllers\BaleController::class, 'pair'])
        ->middleware('throttle:6,1')->name('notifications.bale.pair');
    Route::put('/notifications/bale/preferences', [\App\Modules\Notifications\Http\Controllers\BaleController::class, 'preferences'])
        ->name('notifications.bale.preferences');
    Route::delete('/notifications/bale/connection', [\App\Modules\Notifications\Http\Controllers\BaleController::class, 'disconnect'])
        ->name('notifications.bale.disconnect');
    Route::get('/notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->name('users.update');
    Route::post('/users/{user}/invite', [UserController::class, 'invite'])->middleware('permission:users.invite')->name('users.invite');
    Route::put('/users/{user}/departments', [UserController::class, 'syncDepartments'])->middleware('permission:users.manage_departments')->name('users.departments.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete')->name('users.destroy');
    Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->middleware('permission:users.toggle_status')->name('users.toggle-status');

    Route::get('/settings/organization/logo', [OrganizationSettingsController::class, 'logo'])
        ->middleware('permission:settings.manage')
        ->name('settings.organization.logo');
    Route::get('/settings/organization/letterhead', [OrganizationSettingsController::class, 'letterhead'])
        ->middleware('permission:settings.manage')
        ->name('settings.organization.letterhead');
    Route::get('/settings/organization/stamp', [OrganizationSettingsController::class, 'stamp'])
        ->middleware('permission:settings.manage')
        ->name('settings.organization.stamp');
    Route::get('/settings/organization', [OrganizationSettingsController::class, 'edit'])
        ->middleware('permission:settings.manage')
        ->name('settings.organization.edit');
    Route::put('/settings/organization', [OrganizationSettingsController::class, 'update'])
        ->middleware('permission:settings.manage')
        ->name('settings.organization.update');

    Route::get('/custom-fields', [CustomFieldController::class, 'index'])->middleware('permission:custom_fields.manage')->name('custom-fields.index');
    Route::post('/custom-fields', [CustomFieldController::class, 'store'])->middleware('permission:custom_fields.manage')->name('custom-fields.store');
    Route::put('/custom-fields/{customField}', [CustomFieldController::class, 'update'])->middleware('permission:custom_fields.manage')->name('custom-fields.update');
    Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->middleware('permission:custom_fields.manage')->name('custom-fields.destroy');

    Route::get('/departments', [DepartmentController::class, 'index'])->middleware('permission:departments.view')->name('departments.index');
    Route::get('/departments/{department}/signature', [DepartmentController::class, 'signature'])->middleware('permission:departments.view')->name('departments.signature');
    Route::post('/departments', [DepartmentController::class, 'store'])->middleware('permission:departments.create')->name('departments.store');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->middleware('permission:departments.edit')->name('departments.update');
    Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->middleware('permission:departments.delete')->name('departments.destroy');
    Route::patch('/departments/{department}/toggle-status', [DepartmentController::class, 'toggleStatus'])->middleware('permission:departments.toggle_status')->name('departments.toggle-status');
    Route::post('/departments/{department}/positions', [PositionController::class, 'store'])->middleware('permission:departments.manage_positions')->name('departments.positions.store');
    Route::put('/departments/{department}/positions/{position}', [PositionController::class, 'update'])->middleware('permission:departments.manage_positions')->name('departments.positions.update');
    Route::delete('/departments/{department}/positions/{position}', [PositionController::class, 'destroy'])->middleware('permission:departments.manage_positions')->name('departments.positions.destroy');
    Route::post('/departments/{department}/positions/{position}/members', [PositionController::class, 'assign'])->middleware('permission:departments.manage_positions')->name('departments.positions.members.store');
    Route::delete('/departments/{department}/positions/{position}/members/{user}', [PositionController::class, 'unassign'])->middleware('permission:departments.manage_positions')->name('departments.positions.members.destroy');

    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->name('roles.destroy');
    Route::patch('/roles/{role}/toggle-status', [RoleController::class, 'toggleStatus'])->middleware('permission:roles.toggle_status')->name('roles.toggle-status');

    Route::get('/roles/{role}/permissions', [RolePermissionController::class, 'edit'])->middleware('permission:roles.manage_permissions')->name('roles.permissions.edit');
    Route::put('/roles/{role}/permissions', [RolePermissionController::class, 'update'])->middleware('permission:roles.manage_permissions')->name('roles.permissions.update');

    Route::get('/projects', [ProjectController::class, 'index'])->middleware('permission:projects.view')->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->middleware('permission:projects.create')->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->middleware('permission:projects.create')->name('projects.store');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->middleware('permission:projects.view')->name('projects.show');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->middleware('permission:projects.delete')->name('projects.destroy');
    Route::post('/projects/{project}/sections', [ProjectSectionController::class, 'store'])->name('projects.sections.store');
    Route::put('/projects/{project}/sections/{section}', [ProjectSectionController::class, 'update'])->name('projects.sections.update');
    Route::delete('/projects/{project}/sections/{section}', [ProjectSectionController::class, 'destroy'])->name('projects.sections.destroy');

    Route::scopeBindings()->group(function () {
        Route::post('/projects/{project}/roles', [ProjectRoleController::class, 'store'])->middleware('permission:projects.manage_roles')->name('projects.roles.store');
        Route::put('/projects/{project}/roles/{role}', [ProjectRoleController::class, 'update'])->middleware('permission:projects.manage_roles')->name('projects.roles.update');
        Route::patch('/projects/{project}/roles/{role}/toggle-status', [ProjectRoleController::class, 'toggleStatus'])->middleware('permission:projects.manage_roles')->name('projects.roles.toggle-status');
        Route::delete('/projects/{project}/roles/{role}', [ProjectRoleController::class, 'destroy'])->middleware('permission:projects.manage_roles')->name('projects.roles.destroy');
        Route::post('/projects/{project}/members', [ProjectMemberController::class, 'store'])->middleware('permission:projects.manage_members')->name('projects.members.store');
        Route::put('/projects/{project}/members/{member}', [ProjectMemberController::class, 'updateRole'])->middleware('permission:projects.manage_members')->name('projects.members.update-role');
        Route::delete('/projects/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])->middleware('permission:projects.manage_members')->name('projects.members.destroy');
    });

    Route::get('/tasks', [TaskController::class, 'index'])->middleware('permission:tasks.view')->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'store'])->middleware('permission:tasks.create')->name('tasks.store');
    Route::post('/tasks/{task}/documents', [DocumentController::class, 'storeForTask'])
        ->name('tasks.documents.store');
    Route::delete('/tasks/{task}/documents/{document}', [DocumentController::class, 'destroyForTask'])->name('tasks.documents.destroy');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->middleware('permission:tasks.view')->name('tasks.show');
    Route::put('/tasks/{task}', [TaskController::class, 'update'])->middleware('permission:tasks.update')->name('tasks.update');
    Route::put('/tasks/{task}/external-parties', [TaskController::class, 'updateExternalParties'])->middleware('permission:tasks.update')->name('tasks.external-parties.update');
    Route::patch('/tasks/{task}/assign', [TaskController::class, 'assign'])->middleware('permission:tasks.assign')->name('tasks.assign');
    Route::patch('/tasks/{task}/refer', [TaskController::class, 'refer'])->middleware('permission:tasks.refer')->name('tasks.refer');
    Route::post('/tasks/{task}/accept-responsibility', [TaskController::class, 'acceptResponsibility'])->middleware('permission:tasks.assign')->name('tasks.accept-responsibility');
    Route::put('/tasks/{task}/participants', [TaskController::class, 'updateParticipants'])->middleware('permission:tasks.update')->name('tasks.participants.update');
    Route::post('/tasks/{task}/activities', [TaskController::class, 'storeActivity'])->middleware('permission:tasks.update')->name('tasks.activities.store');
    Route::patch('/tasks/{task}/activities/{activity}/complete', [TaskController::class, 'completeActivity'])->middleware('permission:tasks.update')->name('tasks.activities.complete');
    Route::put('/tasks/{task}/activities/{activity}', [TaskController::class, 'updateActivity'])->middleware('permission:tasks.update')->name('tasks.activities.update');
    Route::delete('/tasks/{task}/activities/{activity}', [TaskController::class, 'destroyActivity'])->middleware('permission:tasks.update')->name('tasks.activities.destroy');
    Route::patch('/tasks/{task}/status', [TaskController::class, 'changeStatus'])->middleware('permission:tasks.change_status')->name('tasks.change-status');

    Route::post('/projects/{project}/documents', [DocumentController::class, 'storeForProject'])
        ->name('documents.projects.store');

    Route::post('/project-sections/{section}/documents', [DocumentController::class, 'storeForSection'])
        ->name('documents.sections.store');

    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])
        ->name('documents.download');

    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])
        ->middleware('permission:documents.delete')
        ->name('documents.destroy');

    Route::patch('/tasks/{task}/submit', [TaskController::class, 'submit'])->name('tasks.submit');
    Route::patch('/tasks/{task}/approve', [TaskController::class, 'approve'])->middleware('permission:tasks.review')->name('tasks.approve');
    Route::patch('/tasks/{task}/return', [TaskController::class, 'returnFromReview'])->middleware('permission:tasks.review')->name('tasks.return');
    Route::post('/tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comments.store');
    Route::put('/tasks/{task}/comments/{comment}', [TaskController::class, 'updateComment'])->name('tasks.comments.update');
    Route::delete('/tasks/{task}/comments/{comment}', [TaskController::class, 'destroyComment'])->name('tasks.comments.destroy');
    Route::post('/tasks/{task}/work-logs', [TaskController::class, 'workLog'])->middleware('permission:tasks.log_work')->name('tasks.work-logs.store');
    Route::post('/tasks/{task}/reminders', [TaskController::class, 'reminder'])->middleware('permission:tasks.create_reminder')->name('tasks.reminders.store');
    Route::put('/tasks/{task}/reminders/{reminder}', [TaskController::class, 'updateReminder'])->middleware('permission:tasks.update')->name('tasks.reminders.update');
    Route::delete('/tasks/{task}/reminders/{reminder}', [TaskController::class, 'destroyReminder'])->middleware('permission:tasks.update')->name('tasks.reminders.destroy');

    Route::scopeBindings()->group(function () {
        Route::patch('/tasks/{task}/reminders/{reminder}/status', [TaskController::class, 'updateReminderStatus'])
            ->middleware('permission:tasks.view')
            ->name('tasks.reminders.update-status');
    });

    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->middleware('permission:tasks.delete')->name('tasks.destroy');

    Route::get('/external-parties', [ExternalPartyController::class, 'index'])->middleware('permission:external_parties.view')->name('external-parties.index');
    Route::post('/external-parties/organizations', [ExternalPartyController::class, 'storeOrganization'])->middleware('permission:external_parties.create')->name('external-parties.organizations.store');
    Route::put('/external-parties/organizations/{organization}', [ExternalPartyController::class, 'updateOrganization'])->middleware('permission:external_parties.edit')->name('external-parties.organizations.update');
    Route::delete('/external-parties/organizations/{organization}', [ExternalPartyController::class, 'destroyOrganization'])->middleware('permission:external_parties.delete')->name('external-parties.organizations.destroy');
    Route::post('/external-parties/departments', [ExternalPartyController::class, 'storeDepartment'])->middleware('permission:external_parties.create')->name('external-parties.departments.store');
    Route::put('/external-parties/departments/{department}', [ExternalPartyController::class, 'updateDepartment'])->middleware('permission:external_parties.edit')->name('external-parties.departments.update');
    Route::delete('/external-parties/departments/{department}', [ExternalPartyController::class, 'destroyDepartment'])->middleware('permission:external_parties.delete')->name('external-parties.departments.destroy');
    Route::post('/external-parties/contacts', [ExternalPartyController::class, 'storeContact'])->middleware('permission:external_parties.create')->name('external-parties.contacts.store');
    Route::put('/external-parties/contacts/{contact}', [ExternalPartyController::class, 'updateContact'])->middleware('permission:external_parties.edit')->name('external-parties.contacts.update');
    Route::delete('/external-parties/contacts/{contact}', [ExternalPartyController::class, 'destroyContact'])->middleware('permission:external_parties.delete')->name('external-parties.contacts.destroy');

    Route::get('/permissions', [PermissionController::class, 'index'])->middleware('permission:permissions.view')->name('permissions.index');
});

require __DIR__.'/auth.php';

Route::get('/system/health',\App\Http\Controllers\OperationalHealthController::class)->middleware(['auth','verified','throttle:10,1'])->name('system.health');
