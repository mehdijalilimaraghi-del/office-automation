<script setup lang="ts">

import { computed, ref, watch } from "vue";
import PersianNumberInput from "@/Components/PersianNumberInput.vue";
import PersianTimeInput from "@/Components/PersianTimeInput.vue";
import AppSelect from "@/Components/AppSelect.vue";
import Modal from "@/Components/Modal.vue";
import { router, useForm } from "@inertiajs/vue3";
import axios from "axios";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useDraftLeaveDialog } from "@/Utils/useDraftLeaveDialog";
import DraftLeaveDialog from "@/Components/DraftLeaveDialog.vue";
import { faNumber, payrollMonths } from "@/Utils/payroll";
import { persianDigits } from "@/Utils/persianNumbers";
type Bracket = { year: number; level: number; lower_amount: number; upper_amount: number | null; percent: number; previous_tax: number };
type Holiday = { year: number; month: number; day: number; is_active: boolean | number; occasion?: string | null };
const props = defineProps<{
    settings: { department_id: number | null; delegates: number[]; revision: number; shift_start: number | null; shift_end: number | null; lunch_minutes: number | null;
        workweek_days: number; thursday_start: number | null; thursday_end: number | null; thursday_lunch: number | null };
    departments: Array<{ id: number; name: string; manager: { name: string } | null }>;
    people: Array<{ id: number; name: string; departments: Array<{ id: number }> }>;
    canConfigure: boolean; canEditSettings: boolean; canManageRules: boolean; brackets: Bracket[];
    holidayEndpoints?: { preview: string; import: string } | null;
    holidays: Holiday[];
}>();
const clock = (n: number | null) => n === null ? "" : String(Math.floor(n / 60)).padStart(2,"0") + ":" + String(n % 60).padStart(2,"0");
const minutes = (s: string) => s ? Number(s.split(":")[0]) * 60 + Number(s.split(":")[1]) : null;
const form = useForm({ ...props.settings, shift_start: clock(props.settings.shift_start), shift_end: clock(props.settings.shift_end),
    thursday_start: clock(props.settings.thursday_start), thursday_end: clock(props.settings.thursday_end) });
const tax = useForm<Bracket>({ year: 1405, level: 1, lower_amount: 0, upper_amount: null, percent: 0, previous_tax: 0 });
const currentYear = Number(new Intl.DateTimeFormat('en-US-u-ca-persian', { year: 'numeric', timeZone: 'Asia/Tehran' })
    .formatToParts(new Date()).find(part => part.type === 'year')?.value);
// SQL Server can return numeric columns as strings. Normalize before comparing or incrementing them.
const brackets = computed(() => props.brackets.map(b => ({
    year: Number(b.year), level: Number(b.level), lower_amount: Number(b.lower_amount),
    upper_amount: b.upper_amount === null ? null : Number(b.upper_amount),
    percent: Number(b.percent), previous_tax: Number(b.previous_tax),
})));
const years = computed(() => [...new Set(brackets.value.map(b => b.year))].sort((a, b) => b - a));
const selectedYear = ref(years.value[0] ?? currentYear);
const taxDialog = ref(false);
const editingBracket = ref(false);
const unlimited = ref(false);
const yearRows = computed(() => brackets.value.filter(b => b.year === selectedYear.value).sort((a, b) => a.level - b.level));
const draftYearRows = computed(() => brackets.value.filter(b => b.year === tax.year).sort((a, b) => a.level - b.level));
const lastDraftBracket = computed(() => draftYearRows.value.at(-1));
watch(years, values => { if (!values.includes(selectedYear.value) && values.length) selectedYear.value = values[0]; });
watch(() => tax.year, year => {
    if (!taxDialog.value || editingBracket.value || !Number.isInteger(year) || year < 1300 || year > 1600) return;
    tax.level = (lastDraftBracket.value?.level ?? 0) + 1;
    tax.lower_amount = lastDraftBracket.value?.upper_amount ?? 0;
    tax.upper_amount = null;
    tax.percent = 0;
    tax.previous_tax = 0;
    unlimited.value = false;
    tax.clearErrors();
});
const holiday = useForm({ year: currentYear, month: 1, day: 1, is_active: true, occasion: '' });
const holidayYear = ref(props.holidays.length ? Math.max(...props.holidays.map(h => Number(h.year))) : currentYear);
const holidayDialog = ref(false);
const editingHoliday = ref(false);
const holidayYears = computed(() => [...new Set([Number(holidayYear.value), currentYear, ...props.holidays.map(h => Number(h.year))])].sort((a, b) => b - a));
const holidayRows = computed(() => props.holidays.filter(h => Number(h.year) === Number(holidayYear.value))
    .map(h => ({ year: Number(h.year), month: Number(h.month), day: Number(h.day), occasion: h.occasion ?? '', is_active: h.is_active === true || Number(h.is_active) === 1 }))
    .sort((a, b) => a.month - b.month || a.day - b.day));
type HolidayPreview = { year: number; fingerprint: string; source: string; offline: boolean; days: Array<{ month: number; day: number; title: string; estimate: boolean; exists: boolean; current_occasion: string | null; occasion_changed: boolean }> };
const importDialog = ref(false);
const importYear = ref(currentYear);
const preview = ref<HolidayPreview | null>(null);
const importBusy = ref(false);
const importError = ref('');
const importMessage = ref('');
const newHolidays = computed(() => preview.value?.days.filter(d => !d.estimate && !d.exists).length ?? 0);
const changedOccasions = computed(() => preview.value?.days.filter(d => !d.estimate && d.occasion_changed).length ?? 0);
const importable = computed(() => newHolidays.value + changedOccasions.value);
function openImport() {
    importYear.value = holidayYear.value;
    preview.value = null;
    importError.value = '';
    importMessage.value = '';
    importDialog.value = true;
}
watch(importYear, () => { preview.value = null; importError.value = ''; });
function holidayEndpoint(action: 'preview' | 'import'): string {
    const provided = props.holidayEndpoints?.[action];
    if (provided) return provided;
    // An Inertia page can remain open across deployment with older props.
    const path = window.location.pathname;
    if (!/\/settings\/?$/.test(path)) throw new Error('Missing holiday endpoint');
    return path.replace(/\/settings\/?$/, `/holidays/${action}`);
}
async function loadPreview() {
    if (importBusy.value) return;
    importBusy.value = true;
    importError.value = '';
    preview.value = null;
    try {
        const { data } = await axios.get<HolidayPreview>(holidayEndpoint('preview'), { params: { year: importYear.value } });
        preview.value = data;
    } catch (error) {
        importError.value = holidayRequestError(error, 'دریافت تعطیلات ممکن نشد.');
    } finally { importBusy.value = false; }
}
async function confirmImport() {
    if (!preview.value || !importable.value || importBusy.value) return;
    const selected = preview.value;
    importBusy.value = true;
    importError.value = '';
    try {
        const { data } = await axios.post<{ count: number; updated: number }>(holidayEndpoint('import'), { year: selected.year, fingerprint: selected.fingerprint });
        holidayYear.value = selected.year;
        importMessage.value = `${persianDigits(String(data.count))} تعطیلی جدید ثبت و مناسبت ${persianDigits(String(data.updated ?? 0))} تاریخ به‌روز شد.`;
        importDialog.value = false;
        router.reload({ only: ['holidays'] });
    } catch (error) {
        importError.value = holidayRequestError(error, 'ثبت تعطیلات ممکن نشد.');
        if (axios.isAxiosError(error) && error.response?.status === 409) preview.value = null;
    } finally { importBusy.value = false; }
}
function holidayRequestError(error: unknown, fallback: string): string {
    if (!axios.isAxiosError(error)) return 'مسیر دریافت تعطیلات در دسترس نیست. صفحه را تازه‌سازی کنید.';
    const message = error.response?.data?.message;
    if (typeof message === 'string' && /[\u0600-\u06ff]/.test(message)) return message;
    if (error.response?.status === 401 || error.response?.status === 419) return 'نشست شما پایان یافته است. صفحه را تازه‌سازی کنید.';
    if (error.response?.status === 403) return 'دسترسی به تنظیمات تعطیلات ندارید.';
    if (error.response?.status === 404) return 'مسیر دریافت تعطیلات روی سرور یافت نشد. نسخه سامانه را بررسی کنید.';
    return error.response?.status ? `${fallback} (HTTP ${error.response.status})` : `${fallback} ارتباط با سرور را بررسی کنید.`;
}
const members = computed(() => props.people.filter(p => p.departments.some(d => d.id === Number(form.department_id))));
const leaveDialog = useDraftLeaveDialog(() => !form.processing && (form.isDirty || (holidayDialog.value && holiday.isDirty)));
function openHoliday(record?: Holiday) {
    holiday.clearErrors();
    editingHoliday.value = !!record;
    holiday.defaults({ year: record ? Number(record.year) : holidayYear.value, month: record ? Number(record.month) : 1,
        day: record ? Number(record.day) : 1, is_active: record ? record.is_active === true || Number(record.is_active) === 1 : true,
        occasion: record?.occasion ?? '' });
    holiday.reset();
    holidayDialog.value = true;
}
function saveHoliday() {
    if (!editingHoliday.value && props.holidays.some(h => Number(h.year) === Number(holiday.year) && Number(h.month) === Number(holiday.month) && Number(h.day) === Number(holiday.day))) {
        holiday.setError('day', 'این تاریخ قبلاً ثبت شده است. وضعیت آن را در فهرست تغییر دهید.');
        return;
    }
    holiday.post(route('payroll.holidays.save'), { preserveScroll: true, onSuccess: () => {
        holidayYear.value = holiday.year;
        holidayDialog.value = false;
        holiday.defaults();
    } });
}
function toggleHoliday(h: typeof props.holidays[number]) {
    holiday.clearErrors();
    holiday.transform(() => ({ year: h.year, month: h.month, day: h.day, is_active: !(h.is_active === true || Number(h.is_active) === 1) }))
        .post(route('payroll.holidays.save'), { preserveScroll: true, onFinish: () => holiday.transform(data => data) });
}
function save() {
    form.transform(data => ({ ...data, shift_start: minutes(data.shift_start), shift_end: minutes(data.shift_end),
        thursday_start: minutes(data.thursday_start), thursday_end: minutes(data.thursday_end) }))
        .put(route("payroll.settings.save"), { onSuccess: page => {
            form.revision = (page.props.settings as typeof props.settings).revision;
            form.defaults();
        } });
}
function openBracket(mode: 'add' | 'edit', bracket?: Bracket) {
    tax.clearErrors();
    editingBracket.value = mode === 'edit';
    const last = yearRows.value.at(-1);
    const values: Bracket = bracket ?? {
        year: selectedYear.value,
        level: (last?.level ?? 0) + 1,
        lower_amount: last?.upper_amount ?? 0,
        upper_amount: null, percent: 0, previous_tax: 0,
    };
    tax.defaults({ ...values });
    tax.reset();
    unlimited.value = mode === 'edit' && values.upper_amount === null;
    taxDialog.value = true;
}
function saveBracket() {
    if (!editingBracket.value && brackets.value.some(b => b.year === tax.year && b.level === tax.level)) {
        tax.setError('level', 'این پله برای سال انتخاب‌شده قبلاً ثبت شده است.');
        return;
    }
    tax.transform(data => ({ ...data, upper_amount: unlimited.value ? null : data.upper_amount }))
        .post(route('payroll.tax.save'), { preserveScroll: true, onSuccess: () => {
            selectedYear.value = tax.year;
            taxDialog.value = false;
        } });
}
</script>
<template>
    <PayrollLayout title="تنظیمات مالی" active="settings" subtitle="واحد مسئول، مسئولان مجاز، ساعت شیفت و پله‌های مالیاتی را تعیین کنید.">
        <Errors :errors="{ ...form.errors, ...holiday.errors }" />
        <form v-if="canEditSettings" class="space-y-5 rounded-2xl border bg-white p-5" @submit.prevent="save">
            <h2 class="font-bold">مسئولیت و ساعت کاری</h2>
            <label class="block text-sm">واحد مسئول حقوق
                <select v-if="canConfigure" v-model="form.department_id" class="mt-2 block w-full rounded-xl border-slate-300" @change="form.delegates = []">
                    <option :value="null">تعیین نشده</option><option v-for="d in departments" :key="d.id" :value="d.id" :disabled="!d.manager">{{ d.name }} · {{ d.manager?.name ?? 'بدون مدیر' }}</option>
                </select>
                <span v-else class="mt-2 block text-slate-600">واحد تعیین‌شده توسط مدیر سامانه</span>
            </label>
            <fieldset><legend class="text-sm font-semibold">مسئولان منتخب واحد</legend>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label v-for="p in members" :key="p.id" class="flex items-center gap-2 rounded-xl border p-3 text-sm"><input v-model="form.delegates" type="checkbox" :value="p.id"> {{ p.name }}</label>
                </div>
                <p v-if="!members.length" class="mt-2 text-sm text-slate-500">ابتدا واحد دارای اعضای فعال را انتخاب کنید.</p>
            </fieldset>
            <label class="block text-sm font-semibold">روزهای کاری هفته
                <select v-model.number="form.workweek_days" class="mt-2 block w-full rounded-xl border-slate-300">
                    <option :value="5">شنبه تا چهارشنبه</option><option :value="6">شنبه تا پنجشنبه</option>
                </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="text-sm">شروع شیفت<PersianTimeInput v-model="form.shift_start" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                <label class="text-sm">پایان شیفت<PersianTimeInput v-model="form.shift_end" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                <label class="text-sm">ناهار، دقیقه<PersianNumberInput v-model="form.lunch_minutes" :min="0" :max="720" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
            </div>
            <fieldset v-if="form.workweek_days === 6" class="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4">
                <legend class="px-2 text-sm font-semibold">شیفت پنجشنبه</legend>
                <div class="grid gap-4 sm:grid-cols-3">
                    <label class="text-sm">شروع پنجشنبه<PersianTimeInput v-model="form.thursday_start" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                    <label class="text-sm">پایان پنجشنبه<PersianTimeInput v-model="form.thursday_end" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                    <label class="text-sm">ناهار پنجشنبه، دقیقه<PersianNumberInput v-model="form.thursday_lunch" :min="0" :max="720" class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                </div>
            </fieldset>
            <p class="text-xs leading-6 text-slate-600">کار در روزهای غیرکاری و تعطیلات ثبت‌شده اضافه‌کار محسوب می‌شود.</p>
            <button :disabled="form.processing" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white">ذخیره تنظیمات</button>
        </form>
        <section v-if="canManageRules" class="space-y-4 rounded-2xl border bg-white p-5">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div><h2 class="font-bold">پله‌های مالیاتی سالانه</h2>
                    <p class="mt-2 text-sm leading-7 text-slate-500">سال را برای مشاهده پله‌های ثبت‌شده انتخاب کنید. برای سال جدید نیز از افزودن پله استفاده کنید. مبالغ به ریال هستند.</p></div>
                <button type="button" class="rounded-xl bg-indigo-700 px-4 py-3 text-sm text-white" @click="openBracket('add')">افزودن پله</button>
            </header>
            <div v-if="years.length" class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <label class="text-sm font-semibold">سال مالیاتی
                        <AppSelect v-model="selectedYear" class="mt-2 w-40"><option v-for="year in years" :key="year" :value="year">{{ persianDigits(String(year)) }}</option></AppSelect>
                    </label>
                </div>
                <div class="overflow-auto rounded-xl border">
                    <table class="w-full text-right text-sm">
                        <thead class="bg-slate-50 text-slate-600"><tr><th class="p-3">پله</th><th class="p-3">حد پایین</th><th class="p-3">حد بالا</th><th class="p-3">درصد</th><th class="p-3">مالیات پله‌های قبل</th><th class="p-3">عملیات</th></tr></thead>
                        <tbody><tr v-for="b in yearRows" :key="b.level" class="border-t">
                            <td class="p-3">{{ faNumber(b.level) }}</td><td class="p-3">{{ faNumber(b.lower_amount) }}</td>
                            <td class="p-3">{{ b.upper_amount === null ? 'بدون سقف' : faNumber(b.upper_amount) }}</td>
                            <td class="p-3">{{ faNumber(b.percent) }}٪</td><td class="p-3">{{ faNumber(b.previous_tax) }}</td>
                            <td class="p-3"><button type="button" class="font-semibold text-indigo-700" @click="openBracket('edit', b)">ویرایش</button></td>
                        </tr></tbody>
                    </table>
                </div>
            </div>
            <p v-else class="rounded-xl border border-dashed p-6 text-center text-sm text-slate-500">هنوز پله‌ای ثبت نشده است. با افزودن پله، سال و نخستین بازه را وارد کنید.</p>
            <Modal :show="taxDialog" max-width="lg" @close="!tax.processing && (taxDialog = false)">
                <form dir="rtl" class="space-y-5 p-6" @submit.prevent="saveBracket">
                    <div><h3 class="text-lg font-bold">{{ editingBracket ? 'ویرایش پله مالیاتی' : 'ثبت پله مالیاتی' }}</h3>
                        <p class="mt-2 text-sm text-slate-500">سال را انتخاب یا برای سال جدید وارد کنید. مبالغ را به ریال بنویسید.</p></div>
                    <Errors :errors="tax.errors" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm">سال<PersianNumberInput v-model="tax.year" :min="1300" :max="1600" :readonly="editingBracket" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                        <label class="text-sm">شماره پله<PersianNumberInput v-model="tax.level" :min="1" :max="100" :readonly="editingBracket" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                        <label class="text-sm">حد پایین<PersianNumberInput v-model="tax.lower_amount" grouped :min="0" :max="1000000000000" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                        <label class="text-sm">حد بالا<PersianNumberInput v-model="tax.upper_amount" grouped :min="0" :max="1000000000000" :disabled="unlimited" :required="!unlimited" class="mt-2 block w-full rounded-xl border-slate-300 disabled:bg-slate-100" /></label>
                        <label class="text-sm">درصد<PersianNumberInput v-model="tax.percent" :min="0" :max="100" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                        <label class="text-sm">مالیات پله‌های قبل<PersianNumberInput v-model="tax.previous_tax" grouped :min="0" :max="1000000000000" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                    </div>
                    <p v-if="!editingBracket && lastDraftBracket?.upper_amount === null && tax.level > lastDraftBracket.level" class="rounded-xl bg-amber-50 p-3 text-sm leading-6 text-amber-900">پله آخر این سال سقف ندارد. برای افزودن پله بعدی، ابتدا در جدول سال مربوطه سقف پله آخر را تعیین کنید.</p>
                    <label class="flex items-center gap-2 text-sm"><input v-model="unlimited" type="checkbox" class="rounded border-slate-300" />این پله سقف ندارد</label>
                    <footer class="flex justify-end gap-3 border-t pt-4">
                        <button type="button" class="rounded-xl border px-4 py-2 text-sm" @click="taxDialog = false">انصراف</button>
                        <button :disabled="tax.processing" class="rounded-xl bg-indigo-700 px-5 py-2 text-sm text-white disabled:opacity-50">ذخیره پله</button>
                    </footer>
                </form>
            </Modal>
        </section>
        <section v-if="canManageRules" class="space-y-4 rounded-2xl border bg-white p-5">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div><h2 class="font-bold">تعطیلات تقویم کارکرد</h2>
                    <p class="mt-2 text-sm leading-7 text-slate-500">تعطیلات فعال در محاسبه کارکرد روزهای غیرکاری لحاظ می‌شوند.</p></div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded-xl border border-indigo-200 px-4 py-2.5 text-sm font-semibold text-indigo-700" @click="openImport">دریافت تعطیلات سال</button>
                    <button type="button" class="rounded-xl bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white" @click="openHoliday()">ثبت تعطیلی</button>
                </div>
            </header>
            <p v-if="importMessage" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ importMessage }}</p>
            <label class="block text-sm font-semibold">سال تقویم
                <select v-model.number="holidayYear" class="mt-2 block min-h-11 w-40 rounded-xl border-slate-300">
                    <option v-for="year in holidayYears" :key="year" :value="year">{{ persianDigits(String(year)) }}</option>
                </select>
            </label>
            <div v-if="holidayRows.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <article v-for="h in holidayRows" :key="h.month+':'+h.day" class="flex flex-col items-start gap-3 rounded-xl border p-4">
                    <div><p class="font-semibold">{{ persianDigits(String(h.day)) }} {{ payrollMonths[h.month-1] }}</p>
                        <p class="mt-1 break-words text-sm text-slate-600">{{ h.occasion || 'مناسبت ثبت نشده' }}</p>
                        <span class="mt-2 inline-block rounded-full px-2 py-1 text-xs" :class="h.is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">{{ h.is_active ? 'فعال' : 'غیرفعال' }}</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" :disabled="holiday.processing" class="rounded-lg border px-3 py-2 text-xs font-semibold text-indigo-700" @click="openHoliday(h)">ویرایش مناسبت</button>
                        <button type="button" :disabled="holiday.processing" class="rounded-lg border px-3 py-2 text-xs font-semibold text-indigo-700" @click="toggleHoliday(h)">{{ h.is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}</button>
                    </div>
                </article>
            </div>
            <div v-else class="space-y-3 rounded-xl border border-dashed p-6 text-center text-sm text-slate-500">
                <p>برای این سال تعطیلی ثبت نشده است.</p>
                <button type="button" class="font-semibold text-indigo-700 underline" @click="openImport">دریافت تعطیلات این سال</button>
            </div>
            <Modal :show="importDialog" max-width="2xl" @close="!importBusy && (importDialog = false)">
                <div dir="rtl" class="space-y-4 p-6">
                    <header>
                        <h3 class="text-lg font-bold">دریافت تعطیلات رسمی سال</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">سال را انتخاب کنید و پیش از ثبت، تاریخ‌ها را بررسی کنید. منبع آنلاین مستقل است. تاریخ‌ها را با <a class="text-indigo-700 underline" href="https://calendar.ut.ac.ir/" target="_blank" rel="noopener noreferrer">تقویم مرکز تقویم دانشگاه تهران</a> تطبیق دهید.</p>
                    </header>
                    <form class="flex flex-wrap items-end gap-3" @submit.prevent="loadPreview">
                        <label class="text-sm font-semibold">سال شمسی
                            <PersianNumberInput v-model="importYear" :min="1347" :max="1600" :disabled="importBusy" required class="mt-2 block w-36 rounded-xl border-slate-300" />
                        </label>
                        <button :disabled="importBusy" class="rounded-xl bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">{{ importBusy ? 'در حال پردازش…' : 'دریافت پیش‌نمایش' }}</button>
                    </form>
                    <p v-if="importError" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ importError }}</p>
                    <template v-if="preview">
                        <p class="text-sm text-slate-600">{{ persianDigits(String(newHolidays)) }} تاریخ جدید و {{ persianDigits(String(changedOccasions)) }} مناسبت نیازمند به‌روزرسانی است. وضعیت فعال یا غیرفعال تاریخ‌های موجود حفظ می‌شود. تاریخ‌های تخمینی ثبت نمی‌شوند.</p>
                        <div class="max-h-72 overflow-y-auto rounded-xl border">
                            <table class="w-full text-right text-sm">
                                <thead class="sticky top-0 bg-slate-100"><tr><th class="p-3">تاریخ</th><th class="p-3">مناسبت</th><th class="p-3">وضعیت</th></tr></thead>
                                <tbody><tr v-for="d in preview.days" :key="d.month+':'+d.day" class="border-t">
                                    <td class="whitespace-nowrap p-3">{{ persianDigits(String(d.day)) }} {{ payrollMonths[d.month-1] }}</td>
                                    <td class="p-3">{{ d.title }}
                                        <p v-if="d.occasion_changed" class="mt-1 text-xs text-slate-500">مناسبت فعلی {{ d.current_occasion || 'خالی' }}</p>
                                    </td>
                                    <td class="p-3 text-xs">{{ d.estimate ? 'تخمینی، ثبت نمی‌شود' : d.occasion_changed ? 'به‌روزرسانی مناسبت' : d.exists ? 'بدون تغییر' : 'جدید' }}</td>
                                </tr></tbody>
                            </table>
                        </div>
                        <p class="text-xs text-slate-500">منبع داده <a href="https://www.persian-calendar.com/developers" target="_blank" rel="noopener noreferrer" class="text-indigo-700 underline">Persian Calendar API</a></p>
                        <p v-if="preview.offline" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">منبع آنلاین در دسترس نبود. پیش‌نمایش از نسخه محلی تقویم نمایش داده شده است.</p>
                    </template>
                    <footer class="flex flex-wrap justify-end gap-3 border-t pt-4">
                        <button type="button" :disabled="importBusy" class="rounded-xl border px-4 py-2 text-sm" @click="importDialog = false">بستن</button>
                        <button type="button" :disabled="importBusy || !importable" class="rounded-xl bg-indigo-700 px-5 py-2 text-sm text-white disabled:opacity-50" @click="confirmImport">تأیید و ثبت تغییرات</button>
                    </footer>
                </div>
            </Modal>
            <Modal :show="holidayDialog" max-width="md" @close="!holiday.processing && (holidayDialog = false)">
                <form dir="rtl" class="space-y-5 p-6" @submit.prevent="saveHoliday">
                    <h3 class="text-lg font-bold">{{ editingHoliday ? 'ویرایش مناسبت تعطیلی' : 'ثبت تعطیلی تقویم' }}</h3>
                    <Errors :errors="holiday.errors" />
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm">روز<PersianNumberInput v-model="holiday.day" :disabled="editingHoliday" :min="1" :max="31" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                        <label class="text-sm">ماه<select v-model.number="holiday.month" :disabled="editingHoliday" class="mt-2 block w-full rounded-xl border-slate-300"><option v-for="(m,i) in payrollMonths" :key="m" :value="i+1">{{ m }}</option></select></label>
                        <label class="text-sm">سال<PersianNumberInput v-model="holiday.year" :disabled="editingHoliday" :min="1300" :max="1600" required class="mt-2 block w-full rounded-xl border-slate-300" /></label>
                    </div>
                    <label class="block text-sm">مناسبت
                        <textarea v-model="holiday.occasion" maxlength="1000" rows="3" class="mt-2 block w-full rounded-xl border-slate-300" placeholder="نام مناسبت تعطیلی" />
                    </label>
                    <footer class="flex justify-end gap-3 border-t pt-4">
                        <button type="button" class="rounded-xl border px-4 py-2 text-sm" @click="holidayDialog = false">انصراف</button>
                        <button :disabled="holiday.processing" class="rounded-xl bg-indigo-700 px-5 py-2 text-sm text-white">ذخیره تعطیلی</button>
                    </footer>
                </form>
            </Modal>
        </section>
        <DraftLeaveDialog :show="leaveDialog.showing.value" @cancel="leaveDialog.cancel" @discard="leaveDialog.discard" />
    </PayrollLayout>
</template>
