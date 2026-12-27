const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ts = require('typescript');
const output = ts.transpileModule(fs.readFileSync('resources/js/Utils/permissionScopes.ts', 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS },
}).outputText;
const context = { exports: {} };
vm.runInNewContext(output, context);
const { resolvePermissionScope, permissionScopeOptions } = context.exports;
const scopes = ['self', 'department', 'department_tree', 'project', 'organization'].map(value => ({ value, label: value }));
for (const code of ['external_parties.edit', 'external_parties.delete', 'users.view']) {
    assert.equal(resolvePermissionScope(code, 'department', scopes), 'organization');
    assert.equal(resolvePermissionScope(code, undefined, scopes), 'organization');
    assert.equal(permissionScopeOptions(code, scopes).length, 1);
}
assert.equal(resolvePermissionScope('projects.create', 'project', scopes), 'department');
assert.equal(resolvePermissionScope('tasks.view', 'department', scopes), 'department');
assert.equal(resolvePermissionScope('projects.view', undefined, scopes), 'project');
console.log('PASS permission scopes: legacy values, organization permissions and operational scopes.');
