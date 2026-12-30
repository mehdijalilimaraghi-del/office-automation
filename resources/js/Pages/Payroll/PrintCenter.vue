<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import PayrollLayout from '@/Components/PayrollLayout.vue';
import AppSelect from '@/Components/AppSelect.vue';
import Modal from '@/Components/Modal.vue';
import PersianNumberInput from '@/Components/PersianNumberInput.vue';
import { faNumber, payrollMonths } from '@/Utils/payroll';
import type { PrintIdentity, Settlement } from '@/Utils/payrollPrint';

type Person = { id: number; name: string; slip_id: number | null; insurance: boolean; settlement: boolean };
type EmployeeData = { identity: PrintIdentity; profile_revision: number; net: number | null;
    allocation: { company: number; personal: number; confirmed: boolean; revision: number } | null;
    defaults: Record<string, number | null>; settlement: Settlement | null; settlement_revision: number };
type Result = { gross: Record<string, number>; remaining: Record<string, number>; total: number; overpaid: boolean };
type Editor = 'profile' | 'allocation' | 'settlement';
const props = defineProps<{ year: number; month: number; people: Person[] }>();
const year = ref(props.year), month = ref(props.month);
const variant = ref<'normal' | 'insurance' | 'settlement'>('normal');
const paper = ref<'a4' | 'a5' | 'bulk'>('a4');
const selected = ref<number[]>([]);
const eligible = computed(() => props.people.filter(p => variant.value === 'settlement' ? p.settlement
    : variant.value === 'insurance' ? p.insurance : !!p.slip_id));
watch([variant, () => props.year, () => props.month], () => { selected.value = []; });
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
function changePeriod() { router.get(route('payroll.print.center'), { year: year.value, month: month.value }, { preserveState: false }); }
function toggleAll() { selected.value = selected.value.length === eligible.value.length ? [] : eligible.value.map(p => p.id); }
const editing = ref<Editor | null>(null), person = ref<Person | null>(null), data = ref<EmployeeData | null>(null);
const busy = ref(false), error = ref(''), notice = ref('');
const profile = ref({ education: '', gender: '', bank_account: '', iban: '' });
const company = ref<number | null>(null);
const settlement = ref<Record<string, number | null>>({});
const result = ref<Result | null>(null), reviewed = ref(false);
const fields: Array<[string, string]> = [
    ['daily', 'مزد روزانه مبنای سنوات و مرخصی'], ['bonus_daily', 'مزد روزانه مبنای عیدی'],
    ['minimum_daily', 'حداقل مزد روزانه سال'], ['worked_days', 'روزهای کارکرد سال'],
    ['service_days', 'روزهای سابقه مشمول سنوات'], ['leave_days', 'مانده تأییدشده مرخصی (روز)'],
    ['paid_bonus', 'عیدی پرداخت‌شده'], ['paid_severance', 'سنوات پرداخت‌شده'], ['paid_leave', 'مرخصی پرداخت‌شده'],
];
const amountFields = new Set(['daily', 'bonus_daily', 'minimum_daily', 'paid_bonus', 'paid_severance', 'paid_leave']);
watch(settlement, () => { result.value = null; reviewed.value = false; }, { deep: true });
function message(e: unknown) {
    if (axios.isAxiosError(e)) {
        const errors = e.response?.data?.errors as Record<string, string[]> | undefined;
        return errors ? Object.values(errors).flat()[0] : e.response?.data?.message || 'عملیات انجام نشد. دوباره تلاش کنید.';
    }
    return 'عملیات انجام نشد. دوباره تلاش کنید.';
}
async function open(p: Person, mode: Editor) {
    person.value = p; editing.value = mode; data.value = null; error.value = ''; notice.value = ''; busy.value = true;
    result.value = null; reviewed.value = false;
    try {
        const response = await axios.get<EmployeeData>(route('payroll.print.employee', p.id), { params: { year: props.year, month: props.month } });
        data.value = response.data;
        const i = response.data.identity;
        profile.value = { education: i.education ?? '', gender: i.gender ?? '', bank_account: i.bank_account ?? '', iban: i.iban ?? '' };
        company.value = response.data.allocation?.company ?? null;
        settlement.value = { ...response.data.defaults, ...(response.data.settlement?.inputs ?? {}) };
    } catch (e) { error.value = message(e); }
    finally { busy.value = false; }
}
function close() { if (!busy.value) { editing.value = null; data.value = null; error.value = ''; } }
function values() { return { ...settlement.value, year: props.year, month: props.month }; }
async function preview() {
    if (!person.value) return;
    busy.value = true; error.value = '';
    try { result.value = (await axios.post<Result>(route('payroll.print.settlement.preview', person.value.id), values())).data; }
    catch (e) { error.value = message(e); }
    finally { busy.value = false; }
}
async function save() {
    if (!person.value || !data.value) return;
    busy.value = true; error.value = '';
    try {
        if (editing.value === 'profile') {
            await axios.put(route('payroll.print.profile', person.value.id), { ...profile.value, revision: data.value.profile_revision });
        } else if (editing.value === 'allocation' && person.value.slip_id) {
            await axios.put(route('payroll.print.allocation', person.value.slip_id), { company: company.value, revision: data.value.allocation?.revision ?? 0 });
        } else if (editing.value === 'settlement') {
            await axios.put(route('payroll.print.settlement.save', person.value.id), { ...values(), revision: data.value.settlement_revision, reviewed: reviewed.value });
        }
        editing.value = null; notice.value = 'اطلاعات با موفقیت ذخیره شد.';
        router.reload({ only: ['people'] });
    } catch (e) { error.value = message(e); }
    finally { busy.value = false; }
}
</script>

<template>
    <PayrollLayout title="مرکز چاپ فیش" subtitle="چاپ حقوق، اقلام بیمه و تسویه برای مسئولان مالی" active="print">
        <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <form class="grid items-end gap-3 sm:grid-cols-3" @submit.prevent="changePeriod">
                <label class="text-sm font-semibold">سال<PersianNumberInput v-model="year" :min="1300" :max="1600" required class="mt-2 w-full rounded-xl border-slate-300" /></label>
                <label class="text-sm font-semibold">ماه<AppSelect v-model="month" class="mt-2 w-full"><option v-for="(m, i) in payrollMonths" :key="m" :value="i + 1">{{ m }}</option></AppSelect></label>
                <button class="rounded-xl bg-indigo-700 px-4 py-3 text-sm font-semibold text-white">نمایش دوره</button>
            </form>
            <p v-if="notice" role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">{{ notice }}</p>
            <div class="grid gap-3 border-t pt-4 sm:grid-cols-2">
                <label class="text-sm font-semibold">نوع فیش<AppSelect v-model="variant" class="mt-2 w-full"><option value="normal">حقوق</option><option value="insurance">اعلامی بیمه</option><option value="settlement">تسویه</option></AppSelect></label>
                <label class="text-sm font-semibold">چیدمان چاپ<AppSelect v-model="paper" class="mt-2 w-full"><option value="a4">A4 افقی، یک فیش</option><option value="a5">A5 افقی، یک فیش</option><option value="bulk">A4 افقی، چهار فیش</option></AppSelect></label>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">{{ faNumber(eligible.length) }} فیش آماده چاپ</p>
                <button type="button" class="rounded-lg border px-3 py-2 text-sm" :disabled="!eligible.length" @click="toggleAll">{{ selected.length === eligible.length && eligible.length ? 'لغو انتخاب همه' : 'انتخاب همه' }}</button>
                <form v-if="selected.length" :action="route('payroll.print.batch')" method="post" target="_blank">
                    <input type="hidden" name="_token" :value="csrf">
                    <input type="hidden" name="year" :value="props.year"><input type="hidden" name="month" :value="props.month">
                    <input type="hidden" name="variant" :value="variant"><input type="hidden" name="paper" :value="paper">
                    <input v-for="id in selected" :key="id" type="hidden" name="users[]" :value="id">
                    <button class="rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white">پیش‌نمایش چاپ انتخاب‌ها</button>
                </form>
            </div>
            <p v-if="!props.people.length" class="rounded-xl bg-slate-50 p-5 text-sm text-slate-600">برای این دوره اطلاعات حقوق ثبت نشده است.</p>
            <div v-else class="divide-y rounded-xl border">
                <div v-for="p in props.people" :key="p.id" class="flex flex-wrap items-center gap-3 p-3">
                    <label class="flex min-w-40 flex-1 items-center gap-3 text-sm font-semibold">
                        <input v-model="selected" type="checkbox" :value="p.id" :disabled="!eligible.some(x => x.id === p.id)" class="rounded border-slate-300">
                        {{ p.name }}
                    </label>
                    <span v-if="!p.slip_id" class="text-xs text-slate-500">فیش حقوق منتشر نشده</span>
                    <button type="button" class="rounded-lg border px-3 py-2 text-xs" @click="open(p, 'profile')">مشخصات چاپ</button>
                    <button v-if="p.slip_id" type="button" class="rounded-lg border px-3 py-2 text-xs" @click="open(p, 'allocation')">تفکیک پرداخت</button>
                    <button type="button" class="rounded-lg border px-3 py-2 text-xs" @click="open(p, 'settlement')">{{ p.settlement ? 'ویرایش تسویه' : 'محاسبه تسویه' }}</button>
                </div>
            </div>
        </section>
        <Modal :show="!!editing" max-width="2xl" @close="close">
            <div class="space-y-4 p-5 sm:p-6" dir="rtl">
                <h2 class="text-lg font-bold">{{ editing === 'profile' ? 'مشخصات چاپ' : editing === 'allocation' ? 'تفکیک پرداخت' : 'محاسبه فیش تسویه' }} · {{ person?.name }}</h2>
                <p v-if="busy" role="status" class="text-sm">در حال پردازش…</p>
                <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ error }}</p>
                <form v-if="data && editing === 'profile'" class="grid gap-3 sm:grid-cols-2" @submit.prevent="save">
                    <label class="text-sm">تحصیلات<input v-model="profile.education" maxlength="100" class="mt-2 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">جنسیت<AppSelect v-model="profile.gender" class="mt-2 w-full"><option value="">ثبت نشده</option><option>خانم</option><option>آقا</option></AppSelect></label>
                    <label class="text-sm">شماره حساب<input v-model="profile.bank_account" maxlength="40" dir="ltr" class="mt-2 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">شماره شبا<input v-model="profile.iban" maxlength="34" dir="ltr" class="mt-2 w-full rounded-lg border-slate-300"></label>
                    <button :disabled="busy" class="rounded-xl bg-indigo-700 px-4 py-2 text-white">ذخیره مشخصات</button>
                </form>
                <form v-if="data?.allocation && editing === 'allocation'" class="space-y-3" @submit.prevent="save">
                    <p class="text-sm text-slate-600">خالص فیش {{ faNumber(data.net) }} ریال است. مبلغ حساب شرکت را بررسی کنید؛ باقی از حساب شخصی محاسبه می‌شود.</p>
                    <label class="block text-sm">مبلغ حساب شرکت<PersianNumberInput v-model="company" :min="0" :max="data.net ?? 0" grouped required class="mt-2 w-full rounded-lg border-slate-300" /></label>
                    <p>حساب شخصی {{ faNumber(Math.max(0, (data.net ?? 0) - (company ?? 0))) }} ریال</p>
                    <button :disabled="busy" class="rounded-xl bg-indigo-700 px-4 py-2 text-white">تأیید و ذخیره تفکیک</button>
                </form>
                <form v-if="data && editing === 'settlement'" class="space-y-4" @submit.prevent="save">
                    <p class="text-sm leading-7 text-slate-600">پیشنهاد مرخصی از کارکرد و مرخصی ثبت‌شده همین سال محاسبه می‌شود. مانده انتقالی، سابقه خارج از سامانه و پرداخت‌های قبلی را بررسی و اصلاح کنید.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label v-for="[key, label] in fields" :key="key" class="text-sm">{{ label }}
                            <PersianNumberInput v-model="settlement[key]" :min="0" :step="amountFields.has(key) ? 1 : 0.01" :grouped="amountFields.has(key)" required class="mt-2 w-full rounded-lg border-slate-300" />
                        </label>
                    </div>
                    <button type="button" :disabled="busy" class="rounded-xl border px-4 py-2" @click="preview">محاسبه پیش‌نمایش</button>
                    <div v-if="result" class="space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
                        <p v-for="[key, label] in [['bonus','عیدی'],['severance','سنوات'],['leave','مرخصی']]" :key="key">{{ label }}، مانده {{ faNumber(result.remaining[key]) }} ریال</p>
                        <p class="font-bold">جمع {{ faNumber(result.total) }} ریال</p>
                        <p v-if="result.overpaid" class="text-red-700">پرداخت قبلی از محاسبه بیشتر است.</p>
                        <label v-else class="flex items-center gap-2"><input v-model="reviewed" type="checkbox"> محاسبات را بررسی و تأیید می‌کنم.</label>
                        <button :disabled="!reviewed || result.overpaid || busy" class="rounded-xl bg-indigo-700 px-4 py-2 text-white disabled:opacity-50">ذخیره تسویه</button>
                    </div>
                </form>
                <button type="button" :disabled="busy" class="rounded-lg border px-4 py-2 text-sm" @click="close">بستن</button>
            </div>
        </Modal>
    </PayrollLayout>
</template>
