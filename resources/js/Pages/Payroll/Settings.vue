<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useDraftLeaveDialog } from "@/Utils/useDraftLeaveDialog";
import DraftLeaveDialog from "@/Components/DraftLeaveDialog.vue";
import { faNumber, payrollMonths } from "@/Utils/payroll";
type Bracket = { year: number; level: number; lower_amount: number; upper_amount: number | null; percent: number; previous_tax: number };
const props = defineProps<{
    settings: { department_id: number | null; delegates: number[]; revision: number; shift_start: number | null; shift_end: number | null; lunch_minutes: number | null;
        workweek_days: number; thursday_start: number | null; thursday_end: number | null; thursday_lunch: number | null };
    departments: Array<{ id: number; name: string; manager: { name: string } | null }>;
    people: Array<{ id: number; name: string; departments: Array<{ id: number }> }>;
    canConfigure: boolean; canEditSettings: boolean; canManageRules: boolean; brackets: Bracket[];
    holidays: Array<{ year: number; month: number; day: number; is_active: boolean | number }>;
}>();
const clock = (n: number | null) => n === null ? "" : String(Math.floor(n / 60)).padStart(2,"0") + ":" + String(n % 60).padStart(2,"0");
const minutes = (s: string) => s ? Number(s.split(":")[0]) * 60 + Number(s.split(":")[1]) : null;
const form = useForm({ ...props.settings, shift_start: clock(props.settings.shift_start), shift_end: clock(props.settings.shift_end),
    thursday_start: clock(props.settings.thursday_start), thursday_end: clock(props.settings.thursday_end) });
const tax = useForm<Bracket>({ year: 1405, level: 1, lower_amount: 0, upper_amount: 0, percent: 0, previous_tax: 0 });
const holiday = useForm({ year: 1405, month: 1, day: 1, is_active: true });
const members = computed(() => props.people.filter(p => p.departments.some(d => d.id === Number(form.department_id))));
const leaveDialog = useDraftLeaveDialog(() => !form.processing && !tax.processing && !holiday.processing && (form.isDirty || tax.isDirty || holiday.isDirty));
function save() {
    form.transform(data => ({ ...data, shift_start: minutes(data.shift_start), shift_end: minutes(data.shift_end),
        thursday_start: minutes(data.thursday_start), thursday_end: minutes(data.thursday_end) }))
        .put(route("payroll.settings.save"), { onSuccess: page => {
            form.revision = (page.props.settings as typeof props.settings).revision;
            form.defaults();
        } });
}
function editBracket(b: Bracket) { Object.assign(tax, { year:b.year, level:b.level, lower_amount:b.lower_amount, upper_amount:b.upper_amount, percent:b.percent, previous_tax:b.previous_tax }); }
</script>
<template>
    <PayrollLayout title="تنظیمات مالی" active="settings" subtitle="واحد مسئول، مسئولان مجاز، ساعت شیفت و پله‌های مالیاتی را تعیین کنید.">
        <Errors :errors="{ ...form.errors, ...tax.errors, ...holiday.errors }" />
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
                <label class="text-sm">شروع شیفت<input v-model="form.shift_start" type="time" class="mt-2 block w-full rounded-xl border-slate-300"></label>
                <label class="text-sm">پایان شیفت<input v-model="form.shift_end" type="time" class="mt-2 block w-full rounded-xl border-slate-300"></label>
                <label class="text-sm">ناهار، دقیقه<input v-model.number="form.lunch_minutes" type="number" min="0" max="720" class="mt-2 block w-full rounded-xl border-slate-300"></label>
            </div>
            <fieldset v-if="form.workweek_days === 6" class="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4">
                <legend class="px-2 text-sm font-semibold">شیفت پنجشنبه</legend>
                <div class="grid gap-4 sm:grid-cols-3">
                    <label class="text-sm">شروع پنجشنبه<input v-model="form.thursday_start" type="time" class="mt-2 block w-full rounded-xl border-slate-300"></label>
                    <label class="text-sm">پایان پنجشنبه<input v-model="form.thursday_end" type="time" class="mt-2 block w-full rounded-xl border-slate-300"></label>
                    <label class="text-sm">ناهار پنجشنبه، دقیقه<input v-model.number="form.thursday_lunch" type="number" min="0" max="720" class="mt-2 block w-full rounded-xl border-slate-300"></label>
                </div>
            </fieldset>
            <p class="text-xs leading-6 text-slate-600">کار در روزهای غیرکاری و تعطیلات ثبت‌شده اضافه‌کار محسوب می‌شود.</p>
            <button :disabled="form.processing" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white">ذخیره تنظیمات</button>
        </form>
        <section v-if="canManageRules" class="space-y-4 rounded-2xl border bg-white p-5">
            <h2 class="font-bold">پله‌های مالیاتی سالانه</h2>
            <p class="text-sm leading-7 text-slate-500">مبالغ به ریال است. تغییر پله بر پیش‌نمایش‌های بعدی اثر دارد؛ فیش‌های منتشرشده ثابت می‌مانند.</p>
            <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="tax.post(route('payroll.tax.save'), { preserveScroll: true, onSuccess: () => tax.defaults() })">
                <label v-for="(label,key) in {year:'سال',level:'شماره پله',lower_amount:'حد پایین',upper_amount:'حد بالا',percent:'درصد',previous_tax:'مالیات پله‌های قبل'}" :key="key" class="text-sm">{{ label }}
                    <input v-model.number="tax[key]" type="number" min="0" :required="key !== 'upper_amount'" class="mt-2 block w-full rounded-xl border-slate-300">
                </label>
                <button class="self-end rounded-xl bg-indigo-700 px-4 py-3 text-sm text-white">ذخیره پله</button>
            </form>
            <div class="overflow-auto"><table class="w-full text-right text-sm"><thead><tr class="border-b"><th>سال</th><th>پله</th><th>حد پایین</th><th>حد بالا</th><th>درصد</th><th></th></tr></thead>
                <tbody><tr v-for="b in brackets" :key="b.year+':'+b.level" class="border-b"><td>{{ faNumber(b.year) }}</td><td>{{ faNumber(b.level) }}</td><td>{{ faNumber(b.lower_amount) }}</td><td>{{ faNumber(b.upper_amount) }}</td><td>{{ faNumber(b.percent) }}</td><td><button class="text-indigo-700" @click="editBracket(b)">ویرایش</button></td></tr></tbody></table></div>
        </section>
        <section v-if="canManageRules" class="space-y-4 rounded-2xl border bg-white p-5">
            <h2 class="font-bold">تعطیلات تقویم کارکرد</h2>
            <form class="grid gap-3 sm:grid-cols-4" @submit.prevent="holiday.post(route('payroll.holidays.save'), { preserveScroll: true, onSuccess: () => holiday.defaults() })">
                <label class="text-sm">سال<input v-model.number="holiday.year" type="number" min="1300" max="1600" required class="mt-2 block w-full rounded-xl border-slate-300"></label>
                <label class="text-sm">ماه<select v-model.number="holiday.month" class="mt-2 block w-full rounded-xl border-slate-300"><option v-for="(m,i) in payrollMonths" :key="m" :value="i+1">{{ m }}</option></select></label>
                <label class="text-sm">روز<input v-model.number="holiday.day" type="number" min="1" max="31" required class="mt-2 block w-full rounded-xl border-slate-300"></label>
                <button class="self-end rounded-xl bg-indigo-700 px-4 py-3 text-sm text-white">ثبت تعطیلی</button>
            </form>
            <div class="max-h-64 overflow-auto">
                <div v-for="h in holidays.filter(x => Number(x.year) === Number(holiday.year))" :key="h.month+':'+h.day" class="flex items-center justify-between border-b py-2 text-sm">
                    <span>{{ payrollMonths[h.month-1] }} {{ faNumber(h.day) }}</span>
                    <button class="text-indigo-700" @click="holiday.year=h.year; holiday.month=h.month; holiday.day=h.day; holiday.is_active=!Boolean(h.is_active); holiday.post(route('payroll.holidays.save'), { preserveScroll:true, onSuccess: () => holiday.defaults() })">{{ h.is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}</button>
                </div>
            </div>
        </section>
        <DraftLeaveDialog :show="leaveDialog.showing.value" @cancel="leaveDialog.cancel" @discard="leaveDialog.discard" />
    </PayrollLayout>
</template>
