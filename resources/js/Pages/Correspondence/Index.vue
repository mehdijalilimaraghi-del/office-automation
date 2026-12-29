<script setup lang="ts">
import AppSelect from '@/Components/AppSelect.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DepartmentTreeSelect from '@/Components/DepartmentTreeSelect.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

interface CorrespondenceRow {
    id: number;
    type: 'incoming' | 'outgoing' | 'internal';
    classification: 'ordinary' | 'confidential';
    subject: string;
    status: 'draft' | 'registered';
    can_register: boolean;
    can_manage_before_action: boolean;
    can_delete: boolean;
    letter_number: string | null;
    registration_number: string | null;
    registered_at: string | null;
    created_at: string;
    creator: { id: number; name: string } | null;
    registrar: { id: number; name: string } | null;
    created_department: { id: number; name: string } | null;
    recipient_department: { id: number; name: string } | null;
    external_organization: { id: number; name: string } | null;
    external_department: { id: number; name: string; external_organization_id: number } | null;
}
interface PaginationLink { url: string | null; label: string; active: boolean; }
const props = defineProps<{
    correspondences: { data: CorrespondenceRow[]; total: number; from: number | null; to: number | null; links: PaginationLink[] };
    filters: { search: string; type: string; status: string; scope: string; action_filter: string; department_filter: string };
    departments: Array<{ id: number; name: string; parent_id: number | null; icon: string | null; is_active: boolean }>;
    canCreate: boolean;
}>();
const search = ref(props.filters.search);
const type = ref(props.filters.type);
const status = ref(props.filters.status);
const scope = ref(props.filters.scope);
const actionFilter = ref(props.filters.action_filter || 'needs_action');
const departmentFilter = ref<string | number>(props.filters.department_filter || (props.filters.scope === 'all' ? 'all' : 'mine'));
const departmentSpecialOptions = computed(() => scope.value === 'all'
    ? [{ value: 'all', label: 'همه واحدها' }]
    : [{ value: 'mine', label: 'همه واحدهای من' }]);

const typeLabels: Record<string, string> = { incoming: 'وارده', outgoing: 'صادره', internal: 'داخلی' };
const statusLabels: Record<string, string> = { draft: 'پیش‌نویس', registered: 'ثبت‌شده' };
const classificationLabels: Record<string, string> = { ordinary: 'عادی', confidential: 'محرمانه' };
function formatRegisteredAt(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).format(date);
}
function applyFilters(): void {
    router.get(route('correspondence.index'), { scope: scope.value || 'mine', action_filter: scope.value === 'mine' ? (actionFilter.value || 'needs_action') : 'all', department_filter: departmentFilter.value, search: search.value || undefined, type: type.value || undefined, status: status.value || undefined }, { preserveState: true, replace: true });
}

watch(scope, (nextScope) => { departmentFilter.value = nextScope === 'all' ? 'all' : 'mine'; });
watch([scope, actionFilter, departmentFilter, type, status], () => applyFilters());
watch(search, (_value, _oldValue, onCleanup) => {
    const timeout = setTimeout(() => applyFilters(), 350);
    onCleanup(() => clearTimeout(timeout));
});
function confirmDelete(id: number): void {
    if (window.confirm('این مکاتبه حذف شود؟ این عملیات قابل بازگشت نیست.')) {
        router.delete(route('correspondence.destroy', id), {
            preserveScroll: true,
            onSuccess: () => applyFilters(),
        });
    }
}
function register(id: number): void {
    if (window.confirm('در ثبت نهایی، شماره ثبت دبیرخانه تخصیص می‌یابد و شماره نامه فعلی ثابت می‌ماند. ادامه می‌دهید؟')) {
        router.post(route('correspondence.register', id), {}, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="مکاتبات اداری" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-xl font-bold text-slate-900">مکاتبات اداری</h2><p class="mt-1 text-sm text-slate-500">ثبت و پیگیری نامه‌های وارده، صادره و داخلی</p></div>
                <Link v-if="canCreate" :href="route('correspondence.create')" class="inline-flex items-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">ایجاد مکاتبه</Link>
            </div>
        </template>
        <div class="space-y-5 p-4 sm:p-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <AppSelect v-model="scope" class="rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"><option value="mine">مکاتبات من</option><option value="department">مکاتبات واحد من</option><option value="all">همه مکاتبات مجاز</option></AppSelect>
                    <AppSelect v-if="scope === 'mine'" v-model="actionFilter" class="rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"><option value="needs_action">نیاز به اقدام</option><option value="acted_by_me">اقدام قبلی ثبت‌شده</option><option value="created_by_me">ثبت‌شده توسط من</option><option value="all">همه مکاتبات</option></AppSelect>
                    <DepartmentTreeSelect v-model="departmentFilter" :departments="departments" :special-options="departmentSpecialOptions" :allow-inactive-selection="true" :placeholder="scope === 'all' ? 'همه واحدها' : 'من'" :clearable="false" />
                    <input v-model="search" type="search" placeholder="جست‌وجو در موضوع یا شماره نامه/ثبت" class="rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <AppSelect v-model="type" class="rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"><option value="">همه انواع</option><option value="incoming">وارده</option><option value="outgoing">صادره</option><option value="internal">داخلی</option></AppSelect>
                    <AppSelect v-model="status" class="rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"><option value="">همه وضعیت‌ها</option><option value="draft">پیش‌نویس</option><option value="registered">ثبت‌شده</option></AppSelect>
                </div>
            </section>
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><h3 class="font-bold text-slate-900">{{ scope === 'mine' ? 'مکاتبات من' : scope === 'department' ? 'مکاتبات واحد من' : 'همه مکاتبات مجاز' }}</h3><span class="text-xs text-slate-500">{{ correspondences.total }} مورد</span></div>
                <div v-if="correspondences.data.length" class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-right text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold text-slate-500"><tr><th class="px-5 py-3">موضوع</th><th class="px-5 py-3">نوع</th><th class="px-5 py-3">طبقه‌بندی</th><th class="px-5 py-3">شماره نامه</th><th class="px-5 py-3">شماره ثبت</th><th class="px-5 py-3">واحد</th><th class="px-5 py-3">ایجادکننده</th><th class="px-5 py-3">وضعیت</th><th class="px-5 py-3">عملیات</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in correspondences.data" :key="item.id" class="hover:bg-slate-50/70">
                                <td class="max-w-sm px-5 py-4"><Link :href="route('correspondence.show', item.id)" class="font-semibold text-indigo-700 hover:text-indigo-900 hover:underline">{{ item.subject }}</Link><div v-if="item.registration_number" class="mt-1 text-xs text-slate-500">ثبت نهایی: {{ formatRegisteredAt(item.registered_at) }}</div></td>
                                <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ typeLabels[item.type] }}</td>
                                <td class="whitespace-nowrap px-5 py-4"><span :class="item.classification === 'confidential' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-700'" class="rounded-full px-2.5 py-1 text-xs font-semibold">{{ classificationLabels[item.classification] }}</span></td>
                                <td class="whitespace-nowrap px-5 py-4 font-[Vazirmatn] text-slate-700">{{ item.letter_number ? item.letter_number : '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 font-[Vazirmatn] text-slate-700">{{ item.registration_number ? item.registration_number : '—' }}</td>
                                <td class="px-5 py-4 text-slate-600"><div>{{ item.recipient_department?.name ?? item.created_department?.name ?? '—' }}</div><div v-if="item.external_organization" class="mt-1 text-xs text-teal-700">{{ item.external_organization.name }}<span v-if="item.external_department"> — {{ item.external_department.name }}</span></div></td>
                                <td class="px-5 py-4 text-slate-600">{{ item.creator?.name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4"><span :class="item.status === 'registered' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" class="rounded-full px-2.5 py-1 text-xs font-semibold">{{ statusLabels[item.status] }}</span></td>
                                <td class="whitespace-nowrap px-5 py-4"><div class="flex items-center gap-2"><button v-if="item.can_register && item.status === 'draft'" type="button" class="rounded-lg border border-indigo-200 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50" @click="register(item.id)">ثبت نهایی</button><Link v-if="item.can_manage_before_action" :href="route('correspondence.edit', item.id)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">ویرایش</Link><button v-if="item.can_delete" type="button" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50" @click="confirmDelete(item.id)">حذف</button><span v-if="!item.can_register && !item.can_manage_before_action && !item.can_delete" class="text-xs text-slate-400">—</span></div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="px-6 py-14 text-center"><p class="font-semibold text-slate-800">مکاتبه‌ای پیدا نشد</p><p class="mt-1 text-sm text-slate-500">با تغییر فیلترها جست‌وجو کنید یا یک مکاتبه جدید بسازید.</p></div>
                <div v-if="correspondences.links.length > 3" class="flex flex-wrap gap-2 border-t border-slate-100 px-5 py-4">
                    <button v-for="(link, index) in correspondences.links" :key="index" type="button" :disabled="!link.url" class="rounded-lg border px-3 py-1.5 text-xs disabled:opacity-40" :class="link.active ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-600'" v-html="link.label" @click="link.url && router.visit(link.url)" />
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
