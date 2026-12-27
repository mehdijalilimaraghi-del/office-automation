export interface ScopeOption { value: string; label: string }

export function supportsScopeSelection(code: string): boolean {
    return code.startsWith('tasks.') || code.startsWith('projects.');
}

export function defaultPermissionScope(code: string): string {
    if (code === 'projects.create') return 'department';
    return supportsScopeSelection(code) ? 'project' : 'organization';
}

export function permissionScopeOptions(code: string, scopes: ScopeOption[]): ScopeOption[] {
    if (!supportsScopeSelection(code)) return scopes.filter((scope) => scope.value === 'organization');
    if (code === 'projects.create') {
        return scopes.filter((scope) => ['department', 'department_tree', 'organization'].includes(scope.value));
    }
    return scopes;
}

export function resolvePermissionScope(code: string, stored: string | undefined, scopes: ScopeOption[]): string {
    return permissionScopeOptions(code, scopes).some((option) => option.value === stored)
        ? stored! : defaultPermissionScope(code);
}
