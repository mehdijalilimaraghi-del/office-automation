const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ts = require('typescript');
const output = ts.transpileModule(fs.readFileSync('resources/js/Utils/navigation.ts', 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText;
const moduleContext = { exports: {} }; vm.runInNewContext(output, moduleContext);
const build = moduleContext.exports.buildNavigation;
const active = route => pattern => pattern.endsWith('.*') ? route.startsWith(pattern.slice(0, -1)) : pattern.endsWith('*') ? route.startsWith(pattern.slice(0, -1)) : route === pattern;
const allowed = { cartable_view: true, documents_view: true, archive_central: true, archive_units_manage: true, email_access: true, telephony_access: true, telephony_manage: true, settings_manage: true };
for (const [current, group] of [['email.message','communications'],['archive.central.show','documents'],['archive.departments.show','documents'],['cartable.index','work'],['telephony.phonebook.edit','communications'],['telephony.scenarios','settings']]) {
 const groups = build(allowed, active(current), () => true);
 assert.equal(groups.filter(g => g.items.some(i => i.active)).length, 1, current);
 assert.equal(groups.find(g => g.items.some(i => i.active)).id, group, current);
}
const limited = build({}, active('dashboard'), () => true);
assert.equal(limited.length, 1); assert.equal(limited[0].id, 'work');
assert.ok(!limited.flatMap(g => g.items).some(i => ['central','email','sales'].includes(i.id)));
assert.ok(!build({ sales_access: true }, active('sales.index'), name => !name.startsWith('sales.')).some(g => g.id === 'sales'));
assert.equal(build({ correspondence_create: true }, active('correspondence.create'), () => true).find(g => g.id === 'documents').items[0].route, 'correspondence.create');
for (const g of build(allowed, active('dashboard'), () => true)) {
 assert.ok(g.items.length); for (const i of g.items) assert.ok(i.icon && i.label && i.route);
}
console.log('PASS navigation: role filtering, empty groups, missing routes, creation-only permission, active nested pages and consistent icons.');

assert.ok(build({planning_access:true},active('planning.index'),()=>true).flatMap(g=>g.items).some(i=>i.id==='planning'&&i.active&&i.icon==='CalendarDays'));

assert.ok(build({operations_access:true},active('operations.assets.show'),()=>true).flatMap(g=>g.items).some(i=>i.id==='operations'&&i.active&&i.icon==='Building2'));
assert.ok(!build({},active('operations.index'),()=>true).flatMap(g=>g.items).some(i=>i.id==='operations'));
