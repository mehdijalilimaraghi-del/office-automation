<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";
import PersianTimeInput from "@/Components/PersianTimeInput.vue";
import AppSelect from "@/Components/AppSelect.vue";

import { computed, ref, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { normalizeDigits, persianDigits } from "@/Utils/persianNumbers";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useDraftLeaveDialog } from "@/Utils/useDraftLeaveDialog";
import DraftLeaveDialog from "@/Components/DraftLeaveDialog.vue";
import { durationMinutes, faNumber, payrollMonths, salaryFields, slipLabels, requestId } from "@/Utils/payroll";
import { previewAttendance, fillScheduledAttendance, validAttendanceShift, type AttendanceRow, type PayrollDay, type PayrollShift } from "@/Utils/payrollAttendance";

type Entry = { id: number; kind: string; day: number; month: number; revision: number; payload: Record<string, string | number | null> };
const props = defineProps<{
    mode: string; people: Array<{ id: number; name: string }>; userId: number | null; year: number; month: number;
    days: PayrollDay[]; shift: PayrollShift; workweek: number; thursdayShift: PayrollShift; entries: Entry[]; preview: Record<string, number | string | string[]> | null; slipId: number | null;
    annualSalaries?: Array<{ month: number; revision: number; payload: Record<string, number> }>; publishedMonths?: number[];
    selectedPerson?: { id: number; name: string } | null; availablePeople?: Array<{ id: number; name: string }>; attendanceReadOnly?: boolean;
}>();
const filters = ref({ user_id: props.userId, year: props.year, month: props.month });
const showEmployeePicker = ref(false);
const newEmployeeId = ref<number | null>(null);
const rosterSelection = computed(() => props.people.some(person => person.id === filters.value.user_id) ? filters.value.user_id : null);
function selectRosterPerson(value: unknown) {
    filters.value.user_id = typeof value === 'number' ? value : null;
}
function openEmployeeCalendar() {
    if (!newEmployeeId.value) return;
    router.get(route('payroll.index'), {
        mode: 'attendance', year: props.year, month: props.month, user_id: newEmployeeId.value,
    }, { preserveState: true, replace: true, onSuccess: () => { showEmployeePicker.value = false; newEmployeeId.value = null; } });
}
const attendanceLocked = computed(() => !!props.slipId || !!props.attendanceReadOnly);
const yearDraft = ref(persianDigits(String(props.year)));
function updateYear(event: Event) {
    const input = event.target as HTMLInputElement;
    const digits = normalizeDigits(input.value).replace(/[^0-9]/g, "").slice(0, 4);
    yearDraft.value = persianDigits(digits);
    input.value = yearDraft.value;
}
const rows = ref<AttendanceRow[]>([]);
const initial = ref("");
const annual = useForm({ user_id: 0, year: 0, rows: [] as Array<{ month: number; revision: number; payload: Record<string, number> }> });
const annualInitial = ref("");
const annualDirty = computed(() => JSON.stringify(annual.rows) !== annualInitial.value);
function copyDown(index: number, field: string) {
    for (let i = index + 1; i < annual.rows.length; i++) {
        if (!props.publishedMonths?.includes(i + 1)) annual.rows[i].payload[field] = annual.rows[index].payload[field];
    }
}
function saveAnnual() {
    const old = JSON.parse(annualInitial.value) as typeof annual.rows;
    const changed = annual.rows.filter((row, i) => JSON.stringify(row) !== JSON.stringify(old[i]));
    annual.transform(data => ({ ...data, rows: changed })).post(route('payroll.salary.year.save'), { preserveScroll: true });
}
const fillMessage = ref("");
const shiftReady = computed(() => validAttendanceShift(props.shift) && (props.workweek === 5 || (props.workweek === 6 && validAttendanceShift(props.thursdayShift))));
function nonWorkingDay(day: PayrollDay) { return day.holiday || day.weekday === 6 || (day.weekday === 5 && props.workweek === 5); }
const attendance = useForm({ user_id: 0, year: 0, month: 0, revision: 0, preview: { OverTime: 0, UnderTime: 0, Leave: 0, Mission: 0 }, rows: [] as Array<{ day: number; revision: number; payload: Record<string, string | number | null> }> });
const upload = useForm({ file: null as File | null, year: 0, month: 0, overwrite: false });
const fileInput = ref<HTMLInputElement | null>(null);
const movement = useForm({ user_id: 0, year: 0, month: 0, kind: "transaction", amount: 0, note: "", request_key: requestId() });
const publish = useForm({ user_id: 0, year: 0, month: 0, reviewed: false });
const dayLabels = ["شنبه", "یکشنبه", "دوشنبه", "سه‌شنبه", "چهارشنبه", "پنجشنبه", "جمعه"];
const types = ["", "ساعتی", "ساعتی بیمه", "تمام وقت", "حقوق ثابت", "سرباز"];
const busy = computed(() => attendance.processing || annual.processing || upload.processing || movement.processing || publish.processing);
function entry(kind: string) { return props.entries.find(e => e.kind === kind && e.month === props.month); }
function reset() {
    annual.user_id = props.userId ?? 0; annual.year = props.year;
    annual.rows = Array.from({ length: 12 }, (_, i) => {
        const existing = props.annualSalaries?.find(e => e.month === i + 1);
        return { month: i + 1, revision: existing?.revision ?? 0, payload: { Type: Number(existing?.payload.Type ?? 3), ...Object.fromEntries(Object.keys(salaryFields).map(k => [k, Number(existing?.payload[k] ?? 0)])) } };
    });
    annualInitial.value = JSON.stringify(annual.rows);
    fillMessage.value = "";
    filters.value = { user_id: props.userId, year: props.year, month: props.month };
    yearDraft.value = persianDigits(String(props.year));
    rows.value = props.days.map(d => {
        const e = props.entries.find(x => x.kind === "attendance" && x.day === d.day && x.month === props.month);
        const p = e?.payload ?? {};
        const enter = String(p.Enter ?? "");
        return { day: d.day, revision: e?.revision ?? 0, status: enter === "*" ? "leave" : enter === "**" ? "mission" : "work",
            enter: enter.startsWith("*") ? "" : enter, left: String(p.Left ?? ""), leave: String(p.Leave ?? ""),
            home: String(p.Home ?? ""), lunch: Number(p.Lunch ?? 0) };
    });
    initial.value = JSON.stringify(rows.value);
    publish.user_id = props.userId ?? 0; publish.year = props.year; publish.month = props.month; publish.reviewed = false;
    movement.user_id = props.userId ?? 0; movement.year = props.year; movement.month = props.month;
    movement.defaults();
    upload.year = props.year; upload.month = props.month;
}
watch(() => [props.userId, props.year, props.month, props.entries, props.days], reset, { immediate: true });
const rowsDirty = computed(() => JSON.stringify(rows.value) !== initial.value);
function fillShift() {
    if (attendanceLocked.value || busy.value || !shiftReady.value) return;
    const result = fillScheduledAttendance(rows.value, props.days, props.shift, props.workweek, props.thursdayShift);
    rows.value = result.rows;
    fillMessage.value = result.filled
        ? `${faNumber(result.filled)} روز کاری تکمیل شد. برای ثبت نهایی، ساعت کاری و خلاصه را ذخیره کنید.`
        : "روز کاری خالی برای تکمیل وجود ندارد.";
}
const dirty = computed(() => (props.mode === "attendance" && (rowsDirty.value || upload.file !== null || upload.overwrite)) || (props.mode === "salary" && annualDirty.value) || (props.mode === "transactions" && movement.isDirty));
function clearUpload() {
    upload.reset("file", "overwrite");
    if (fileInput.value) fileInput.value.value = "";
}
const leaveDialog = useDraftLeaveDialog(() => dirty.value && !busy.value, clearUpload);
function search() {
    const year = Number(normalizeDigits(yearDraft.value));
    const changedPeriod = year !== props.year || filters.value.month !== props.month;
    router.get(route("payroll.index"), { mode: props.mode, year, month: filters.value.month, user_id: props.mode === 'attendance' && changedPeriod ? null : filters.value.user_id }, { preserveState: true, replace: true });
}
const live = computed(() => previewAttendance(rows.value, props.days, props.shift, props.workweek, props.thursdayShift));
const canSave = computed(() => !attendanceLocked.value && !busy.value && shiftReady.value && !live.value.error &&
    (rowsDirty.value || (props.entries.some(e => e.kind === "attendance" && e.month === props.month)
        && (!entry("summary") || Object.entries(live.value.totals).some(([key, value]) => durationMinutes(entry("summary")?.payload[key]) !== value)))));
function hours(minutes: number) {
    return [Math.floor(minutes / 60), minutes % 60].map(n => faNumber(n).padStart(2, "۰")).join(":");
}
function saveRows() {
    const invalid = document.querySelector<HTMLInputElement>('[data-persian-number]:invalid, [data-persian-time]:invalid');
    if (invalid) { invalid.reportValidity(); return; }
    if (!canSave.value) return;
    const changed = rows.value.filter(r => {
        const old = JSON.parse(initial.value) as AttendanceRow[];
        return JSON.stringify(r) !== JSON.stringify(old.find(x => x.day === r.day));
    });
    attendance.revision = entry("summary")?.revision ?? 0;
    attendance.preview = live.value.totals;
    attendance.user_id = props.userId ?? 0; attendance.year = props.year; attendance.month = props.month;
    attendance.rows = changed.map(r => ({ day: r.day, revision: r.revision, payload: {
        Enter: r.status === "leave" ? "*" : r.status === "mission" ? "**" : r.enter || null,
        Left: r.status === "work" ? r.left || null : null, Leave: r.status === "work" ? r.leave || null : null,
        Home: r.status === "work" ? r.home || null : null, Lunch: r.status === "work" ? r.lunch : 0,
    } }));
    attendance.post(route("payroll.attendance.save"), { preserveScroll: true });
}
function sendFile() { upload.post(route("payroll.attendance.import"), { forceFormData: true, preserveScroll: true, onSuccess: clearUpload }); }
function addMovement() { movement.post(route("payroll.movements.save"), { preserveScroll: true, onSuccess: () => { movement.amount = 0; movement.note = ""; movement.request_key = requestId(); movement.defaults(); } }); }
function exportUrl(all: boolean) { return route("payroll.attendance.export", { year: props.year, month: props.month, ...(all ? {} : { user_id: props.userId }) }); }
const attendancePrintUrl = computed(() => {
    const year = Number(normalizeDigits(yearDraft.value));
    return year >= 1300 && year <= 1600
        ? route('payroll.attendance.print', { year, month: filters.value.month, print: 1 })
        : null;
});
function movementLabel(kind: string) { return ({ transaction: "تراکنش", loan: "وام / کسر", payment: "پرداخت حقوق" } as Record<string, string>)[kind] ?? kind; }
const movements = computed(() => props.entries.filter(e => ["transaction", "loan", "payment"].includes(e.kind)));
</script>
<template>
    <PayrollLayout :title="({ attendance: 'ساعت کاری', salary: 'مدیریت دستمزد', slips: 'فیش حقوقی', transactions: 'تراکنش‌ها' } as Record<string,string>)[mode]"
        :active="mode" :subtitle="mode === 'salary' ? 'کارمند و سال را انتخاب کنید.' : 'دوره و کارمند را انتخاب کنید. اطلاعات هر دوره جداگانه نگهداری می‌شود.'">
        <form :class="mode === 'salary' ? 'md:grid-cols-[1fr_9rem_auto]' : 'md:grid-cols-[1fr_9rem_9rem_auto]'" class="grid gap-4 rounded-2xl border bg-white p-5" @submit.prevent="search()">
            <label class="text-sm font-semibold">{{ mode === 'attendance' ? 'کارمند دارای کارکرد در دوره' : 'کارمند' }}
                <AppSelect :model-value="mode === 'attendance' ? rosterSelection : filters.user_id" @update:model-value="selectRosterPerson" :required="mode !== 'attendance'" class="mt-2">
                    <option :value="null" :disabled="mode !== 'attendance'">انتخاب کارمند</option>
                    <option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
                </AppSelect>
            </label>
            <label class="text-sm font-semibold">سال<input  :value="yearDraft" @input="updateYear" type="text" inputmode="numeric" pattern="(?:۱[۳-۵][۰-۹]{2}|۱۶۰۰)" title="سال باید بین ۱۳۰۰ و ۱۶۰۰ باشد" required dir="ltr" class="mt-2 min-h-11 w-full rounded-xl border-slate-300"></label>
            <label v-if="mode !== 'salary'" class="text-sm font-semibold">ماه<AppSelect v-model="filters.month" class="mt-2"><option v-for="(m,i) in payrollMonths" :key="m" :value="i+1">{{ m }}</option></AppSelect></label>
            <div class="flex flex-wrap items-end gap-2">
                <button class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white">نمایش دوره</button>
                <a v-if="mode === 'attendance' && attendancePrintUrl" :href="attendancePrintUrl" target="_blank" rel="noopener"
                    class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm font-semibold text-indigo-800">چاپ ساعت کاری</a>
            </div>
        </form>
        <div v-if="mode === 'attendance'" class="space-y-3">
            <button type="button" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700" :aria-expanded="showEmployeePicker" @click="showEmployeePicker = !showEmployeePicker">
                ثبت کارکرد کارمند دیگر
            </button>
            <div v-if="showEmployeePicker" class="flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
                <label class="min-w-52 flex-1 text-sm font-semibold">کارمند بدون کارکرد در این دوره
                    <AppSelect v-model="newEmployeeId" class="mt-2"><option :value="null" disabled>انتخاب کارمند</option>
                        <option v-for="p in availablePeople" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </AppSelect>
                </label>
                <button type="button" :disabled="!newEmployeeId" class="rounded-xl bg-indigo-700 px-4 py-3 text-sm font-semibold text-white disabled:opacity-50" @click="openEmployeeCalendar">باز کردن تقویم</button>
            </div>
        </div>
        <p v-if="!userId" class="rounded-2xl border border-dashed bg-white p-10 text-center text-slate-500">برای مشاهده اطلاعات، کارمند و دوره را انتخاب کنید.</p>
        <template v-else>
            <template v-if="mode === 'attendance'">
                <Errors :errors="{ ...attendance.errors, ...upload.errors }" />
                <section class="space-y-4 rounded-2xl border bg-white p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><h2 class="font-bold">تقویم کارکرد ماهانه</h2><p class="mt-1 text-xs text-slate-500">{{ payrollMonths[month-1] }} {{ persianDigits(String(year)) }} · {{ selectedPerson?.name }}</p></div>
                        <div class="flex flex-wrap gap-2">
                            <a :href="exportUrl(false)" class="rounded-xl border px-3 py-2 text-sm">اکسل کارمند</a>
                            <button type="button" :disabled="attendanceLocked || busy || !shiftReady" class="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-800 disabled:opacity-50" @click="fillShift">تکمیل ساعت‌ها از شیفت</button>
                            <a :href="exportUrl(true)" class="rounded-xl border px-3 py-2 text-sm">اکسل همه</a>
                        </div>
                    </div>
                    <p v-if="!shiftReady" class="text-sm text-amber-800">برای تکمیل خودکار، ساعت شروع و پایان معتبر شیفت را در <Link :href="route('payroll.settings')" class="underline">تنظیمات حقوق</Link> مشخص کنید.</p>
                    <p v-else class="text-xs leading-6 text-slate-500">روزهای کاری خالی با ساعت شیفت همان روز تکمیل می‌شوند. در صورت تعریف ناهار، یک وعده لحاظ می‌شود. تعطیلات، مرخصی و مأموریت تغییر نمی‌کنند.</p>
                    <p v-if="fillMessage" role="status" class="rounded-xl bg-indigo-50 p-3 text-sm text-indigo-900">{{ fillMessage }}</p>
                    <p v-if="slipId" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">فیش این دوره منتشر شده است؛ ویرایش کارکرد آن بسته است.</p>
                    <p v-else-if="attendanceReadOnly" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">این کارمند دیگر فعال نیست؛ کارکرد پیشین فقط قابل مشاهده است.</p>
                    <div class="max-h-[65vh] overflow-auto rounded-xl border">
                        <table class="w-full min-w-[790px] border-collapse text-center text-sm">
                            <thead class="sticky top-0 z-10 bg-slate-100 text-slate-700"><tr>
                                <th class="p-3">روز</th><th>تاریخ</th><th>وضعیت</th><th>ورود</th><th>خروج</th><th>مرخصی ساعتی</th><th>دورکاری</th><th>ناهار</th>
                            </tr></thead>
                            <tbody><tr v-for="(row,i) in rows" :key="row.day" class="border-t"
                                :class="days[i].holiday ? 'bg-purple-100' : days[i].weekday === 6 ? 'bg-emerald-50' : nonWorkingDay(days[i]) ? 'bg-amber-50' : 'bg-white'">
                                <td class="whitespace-nowrap px-2 py-2">{{ dayLabels[days[i].weekday] }}<span v-if="nonWorkingDay(days[i])" class="block text-xs text-slate-600">{{ days[i].holiday ? 'تعطیل' : 'غیرکاری' }}</span></td><td dir="ltr" class="whitespace-nowrap">{{ days[i].date }}</td>
                                <td><AppSelect v-model="row.status" :disabled="attendanceLocked" :aria-label="'وضعیت روز '+row.day" class="m-1 w-36"><option value="work">کاری</option><option value="leave">مرخصی</option><option value="mission">مأموریت</option></AppSelect></td>
                                <td v-for="key in (['enter','left','leave','home'] as const)" :key="key"><PersianTimeInput v-model="row[key]" :disabled="attendanceLocked || row.status !== 'work'" :aria-label="key+' روز '+row.day" dir="ltr" class="m-1 w-28 rounded-lg border-slate-300 text-xs" /></td>
                                <td><PersianNumberInput v-model="row.lunch" :min="0" :max="24" :disabled="attendanceLocked || row.status !== 'work'" :aria-label="'ناهار روز '+row.day" class="m-1 w-16 rounded-lg border-slate-300 text-xs" /></td>
                            </tr></tbody>
                        </table>
                    </div>
                    <section v-if="!slipId && shiftReady" aria-label="خلاصه کارکرد" class="rounded-xl bg-slate-50 p-4">
                        <h3 class="text-sm font-bold">خلاصه کارکرد ماه</h3>
                        <div aria-live="polite">
                            <p v-if="live.error" class="mt-2 text-sm text-amber-900">{{ live.error }}</p>
                            <dl v-else class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                                <div><dt>اضافه‌کار</dt><dd dir="ltr" class="text-right font-bold text-emerald-800">{{ hours(live.totals.OverTime) }}</dd></div>
                                <div><dt>کسری کار</dt><dd dir="ltr" class="text-right font-bold text-rose-800">{{ hours(live.totals.UnderTime) }}</dd></div>
                                <div><dt>مرخصی</dt><dd class="font-bold">{{ faNumber(live.totals.Leave) }} روز</dd></div>
                                <div><dt>مأموریت</dt><dd class="font-bold">{{ faNumber(live.totals.Mission) }} روز</dd></div>
                            </dl>
                        </div>
                    </section>
                    <button :disabled="!canSave" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50" @click="saveRows">{{ attendance.processing ? 'در حال ذخیره…' : 'ذخیره ساعت کاری و خلاصه کارکرد' }}</button>
                    <p class="text-xs leading-6 text-slate-500">محاسبه بر اساس روزهای ثبت‌شده، شیفت تنظیم‌شده، جمعه و تعطیلات تعریف‌شده انجام می‌شود. روزهای ثبت‌نشده به‌عنوان غیبت محاسبه نمی‌شوند.</p>
                </section>
                <form class="space-y-3 rounded-2xl border bg-white p-5" @submit.prevent="sendFile">
                    <h2 class="font-bold">ورود از اکسل</h2><p class="text-sm text-slate-500">فایل خروجی همین دوره را تکمیل و بارگذاری کنید. شناسه کارمند و تاریخ را تغییر ندهید.</p>
                    <input ref="fileInput" type="file" accept=".xlsx" required @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
                    <label class="flex items-center gap-2 text-sm"><input v-model="upload.overwrite" type="checkbox"> جایگزینی روزهای ثبت‌شده با اطلاعات فایل</label>
                    <button :disabled="upload.processing" class="rounded-xl bg-slate-800 px-5 py-3 text-sm text-white">ورود اطلاعات</button>
                </form>
            </template>
            <template v-if="mode === 'salary'">
                <Errors :errors="annual.errors" />
                <form class="space-y-4 rounded-2xl border bg-white p-5" @submit.prevent="saveAnnual">
                    <h2 class="font-bold">جدول دستمزد سالانه</h2>
                    <p class="text-sm leading-7 text-slate-600">برای تکرار مقدار یک خانه تا پایان سال از دکمه کنار همان خانه استفاده کنید. ماه‌های دارای فیش منتشرشده تغییر نمی‌کنند.</p>
                    <div class="max-h-[65vh] overflow-auto rounded-xl border"><table class="min-w-max text-sm"><thead class="sticky top-0 bg-slate-100"><tr><th class="p-3">ماه</th><th class="p-3">نوع حقوق</th><th v-for="(label,key) in salaryFields" :key="key" class="p-3">{{ label }}</th></tr></thead>
                        <tbody><tr v-for="(row,i) in annual.rows" :key="row.month" class="border-t"><th class="p-2">{{ payrollMonths[i] }}<span v-if="publishedMonths?.includes(row.month)" class="block text-xs text-amber-800">فیش منتشرشده</span></th>
                            <td class="p-1"><select v-model.number="row.payload.Type" :disabled="publishedMonths?.includes(row.month)" :aria-label="'نوع حقوق '+payrollMonths[i]" class="w-32 rounded-lg text-sm"><option v-for="n in 5" :key="n" :value="n">{{ types[n] }}</option></select><button type="button" :disabled="publishedMonths?.includes(row.month)" :aria-label="'تکرار نوع حقوق از '+payrollMonths[i]" class="px-2 text-indigo-700 disabled:opacity-40" @click="copyDown(i,'Type')">↓</button></td>
                            <td v-for="(label,key) in salaryFields" :key="key" class="whitespace-nowrap p-1"><PersianNumberInput v-model="row.payload[key]" :min="0" :max="1000000000000" required :disabled="publishedMonths?.includes(row.month)" :aria-label="label+' '+payrollMonths[i]" class="w-32 rounded-lg text-sm disabled:bg-slate-100" /><button type="button" :disabled="publishedMonths?.includes(row.month)" :aria-label="'تکرار '+label+' از '+payrollMonths[i]" class="px-2 text-indigo-700 disabled:opacity-40" @click="copyDown(i,String(key))">↓</button></td>
                        </tr></tbody></table></div>
                    <button :disabled="!annualDirty || annual.processing" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50">ذخیره تغییرات سال</button>
                </form>

            </template>
            <template v-if="mode === 'slips'">
                <Errors :errors="publish.errors" />
                <section v-if="preview" class="space-y-4 rounded-2xl border bg-white p-5">
                    <h2 class="font-bold">پیش‌نمایش فیش</h2>
                    <p class="rounded-xl bg-amber-50 p-3 text-sm leading-7 text-amber-900">محاسبه بر اساس قواعد برنامه پیشین است. پیش از انتشار، مبالغ و پله‌های مالیاتی را با فیش تأییدشده تطبیق دهید.</p>
                    <p v-for="warning in (preview.warnings as string[])" :key="warning" class="text-sm text-rose-700">{{ warning }}</p>
                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><div v-for="(label,key) in slipLabels" :key="key" class="flex justify-between gap-3 rounded-xl bg-slate-50 p-3 text-sm"><dt>{{ label }}</dt><dd class="font-semibold">{{ faNumber(preview[key]) }}</dd></div></dl>
                    <Link v-if="slipId" :href="route('payroll.slip', slipId)" class="inline-block rounded-xl bg-indigo-700 px-5 py-3 text-sm text-white">مشاهده فیش منتشرشده</Link>
                    <form v-else class="space-y-3" @submit.prevent="publish.post(route('payroll.publish'), { preserveScroll: true })">
                        <label class="flex items-center gap-2 text-sm"><input v-model="publish.reviewed" type="checkbox" required> محاسبات این دوره را بررسی و تأیید می‌کنم.</label>
                        <button :disabled="!publish.reviewed || busy" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm text-white disabled:opacity-50">انتشار برای کارمند</button>
                    </form>
                </section>
                <p v-else class="rounded-2xl border bg-white p-8 text-slate-500">ابتدا اطلاعات حقوق این ماه را در مدیریت دستمزد ثبت کنید.</p>
            </template>
            <template v-if="mode === 'transactions'">
                <Errors :errors="movement.errors" />
                <form class="grid gap-4 rounded-2xl border bg-white p-5 sm:grid-cols-2" @submit.prevent="addMovement">
                    <h2 class="font-bold sm:col-span-2">ثبت تراکنش</h2>
                    <label class="text-sm">نوع<select v-model="movement.kind" class="mt-2 w-full rounded-xl border-slate-300"><option value="transaction">تراکنش عمومی</option><option value="loan">وام / کسر دوره</option><option value="payment">پرداخت حقوق</option></select></label>
                    <label class="text-sm">مبلغ به ریال<PersianNumberInput v-model="movement.amount" required :min="1" class="mt-2 w-full rounded-xl border-slate-300" /></label>
                    <label class="text-sm sm:col-span-2">شرح<input v-model="movement.note" required maxlength="500" class="mt-2 w-full rounded-xl border-slate-300"></label>
                    <button class="rounded-xl bg-indigo-700 px-5 py-3 text-sm text-white">ثبت تراکنش</button>
                </form>
                <section class="rounded-2xl border bg-white p-5"><h2 class="mb-4 font-bold">تراکنش‌های دوره</h2>
                    <p v-if="!movements.length" class="text-sm text-slate-500">تراکنشی ثبت نشده است.</p>
                    <div v-for="e in movements" :key="e.id" class="flex flex-wrap justify-between gap-3 border-t py-3 text-sm"><span>{{ movementLabel(e.kind) }} · {{ e.payload.Coment }}</span><strong>{{ faNumber(e.payload.Amount) }} ریال</strong></div>
                </section>
            </template>
        </template>
        <DraftLeaveDialog :show="leaveDialog.showing.value" @cancel="leaveDialog.cancel" @discard="leaveDialog.discard" />
    </PayrollLayout>
</template>
