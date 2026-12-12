<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
withDefaults(defineProps<{ title: string; subtitle?: string; staff?: boolean }>(),{staff:true});
const page=usePage();
function active(tab:{route:string;params:Record<string,string>}):boolean {const target=new URL(route(tab.route,tab.params),'http://localhost');const current=new URL(page.url,'http://localhost');const kind=(page.props as {kind?:string;document?:{kind:string}}).kind??(page.props as {document?:{kind:string}}).document?.kind??'quotation';return (current.pathname===target.pathname||(target.pathname!=='/sales'&&current.pathname.startsWith(target.pathname+'/')))&&(!target.searchParams.has('kind')||target.searchParams.get('kind')===kind);}
const tabs:Array<{label:string;route:string;params:Record<string,string>}>=[{label:'نمای کلی',route:'sales.index',params:{}},{label:'مشتریان',route:'sales.customers.index',params:{}},{label:'کالا و خدمات',route:'sales.catalog',params:{}},{label:'پیش‌فاکتورها',route:'sales.documents.index',params:{kind:'quotation'}},{label:'سفارش‌ها',route:'sales.documents.index',params:{kind:'order'}},{label:'فاکتورها',route:'sales.documents.index',params:{kind:'invoice'}}];
</script>
<template>
 <Head :title="title"/><AuthenticatedLayout>
  <template #header><div class="flex flex-wrap items-start justify-between gap-4"><div class="min-w-0 flex-1"><p class="mb-2 text-xs font-semibold text-indigo-600">مشتریان و فروش</p><h1 class="break-words text-xl font-bold text-slate-900">{{title}}</h1><p v-if="subtitle" class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">{{subtitle}}</p></div><div class="flex flex-wrap gap-2"><slot name="actions"/></div></div></template>
  <div class="sales-workspace mx-auto max-w-7xl space-y-6 p-4 sm:p-6"><nav aria-label="بخش‌های فروش" class="flex flex-wrap gap-1 rounded-2xl border border-slate-200 bg-white p-2"><template v-for="tab in tabs" :key="tab.label"><Link v-if="staff||tab.route==='sales.index'" :href="route(tab.route,tab.params)" :aria-current="active(tab)?'page':undefined" class="rounded-xl px-4 py-2.5 text-sm font-medium hover:bg-slate-100" :class="active(tab)?'bg-indigo-50 text-indigo-800':'text-slate-600'">{{tab.label}}</Link></template><Link v-if="staff" :href="route('sales.reports')" :aria-current="page.url.startsWith('/sales/reports')?'page':undefined" class="rounded-xl px-4 py-2.5 text-sm font-medium hover:bg-slate-100" :class="page.url.startsWith('/sales/reports')?'bg-indigo-50 text-indigo-800':'text-slate-600'">گزارش‌ها</Link><Link v-if="page.props.auth.abilities?.sales_tax||page.props.auth.abilities?.settings_manage" :href="route('sales.tax.index')" :aria-current="page.url.startsWith('/sales/tax')?'page':undefined" class="rounded-xl px-4 py-2.5 text-sm font-medium hover:bg-slate-100" :class="page.url.startsWith('/sales/tax')?'bg-indigo-50 text-indigo-800':'text-slate-600'">پیگیری مالیاتی</Link><Link v-if="page.props.auth.abilities?.settings_manage" :href="route('sales.settings')" :aria-current="page.url.startsWith('/sales/settings')?'page':undefined" :class="page.url.startsWith('/sales/settings')?'bg-indigo-50 text-indigo-800':'text-slate-600'" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">تنظیمات فروش</Link></nav><slot/></div>
 </AuthenticatedLayout>
</template>

<style scoped>
.sales-workspace :deep(a:focus-visible), .sales-workspace :deep(button:focus-visible) {outline:3px solid #4f46e5;outline-offset:3px;}
</style>
