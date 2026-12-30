<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { faNumber, payrollMonths, durationMinutes } from '@/Utils/payroll';
import { rialWords } from '@/Utils/rialWords';
import { persianDigits } from '@/Utils/persianNumbers';

type PrintDetails = {
    organization?: string | null; first_name?: string | null; last_name?: string | null;
    employee_code?: string | null; national_id?: string | null; position?: string | null;
    salary_type?: number | null; overtime_minutes?: number | string | null;
    shortfall_minutes?: number | string | null; mission_days?: number | null; month_days?: number | null;
};
type Snapshot = Record<string, number | string | string[] | PrintDetails | undefined>;
const props = defineProps<{ slip: { year: number; month: number; snapshot: Snapshot; organization?: string | null; logo_url?: string | null } }>();
const logo = ref<HTMLImageElement | null>(null);
const logoFailed = ref(false);
const details = computed(() => (props.slip.snapshot.print_details ?? {}) as PrintDetails);
const monthName = computed(() => payrollMonths[props.slip.month - 1] ?? '');
const salaryTypes: Record<number, string> = { 1: 'ساعتی', 2: 'ساعتی بیمه', 3: 'تمام وقت', 4: 'حقوق ثابت', 5: 'سرباز' };
const earnings = [
    [['base', 'پایه حقوق'], ['housing', 'حق مسکن'], ['food', 'بن خواربار'], ['transport', 'ایاب و ذهاب'],
        ['marriage', 'حق تأهل'], ['children', 'حق اولاد'], ['seniority', 'سنوات ماهانه'], ['overtime', 'اضافه کار'], ['mission', 'حق مأموریت']],
    [['reward', 'پاداش']],
];
const deductions = [['loan', 'وام'], ['shortfall', 'کسر کار'], ['insurance', 'بیمه'], ['tax', 'مالیات'], ['supplementary', 'بیمه تکمیلی']];
const money = (key: string) => typeof props.slip.snapshot[key] === 'number' || typeof props.slip.snapshot[key] === 'string'
    ? faNumber(props.slip.snapshot[key]) + ' ریال' : '—';
const duration = (value: number | string | null | undefined) => {
    if (value == null) return '—';
    const minutes = durationMinutes(value);
    return persianDigits(Math.floor(minutes / 60) + ':' + String(minutes % 60).padStart(2, '0'));
};
const display = (value: string | number | null | undefined) => value == null || value === '' ? '—' : persianDigits(String(value));
const netWords = computed(() => typeof props.slip.snapshot.net === 'number' ? rialWords(props.slip.snapshot.net) : '');
const otherIncome = computed(() => Number(props.slip.snapshot.reward ?? 0));
const salaryIncome = computed(() => Number(props.slip.snapshot.gross ?? 0) - otherIncome.value);
const print = async () => {
    await document.fonts.ready;
    if (logo.value) await logo.value.decode().catch(() => { logoFailed.value = true; });
    window.print();
};
</script>

<template>
    <Head title="فیش حقوقی" />
    <main dir="rtl" class="slip-page">
        <div class="slip-actions">
            <div><h1>فیش حقوقی</h1><p>مشاهده و چاپ فیش منتشرشده</p></div>
            <div class="action-buttons">
                <button type="button" class="back-button" @click="router.visit(route('payroll.mine'))">فیش‌های من</button>
                <button type="button" class="print-button" @click="print">چاپ فیش</button>
            </div>
        </div>
        <div class="slip-scroll">
            <article class="payslip" aria-label="فیش حقوقی">
                <header class="slip-header">
                    <div class="organization">
                        <img v-if="slip.logo_url && !logoFailed" ref="logo" :src="slip.logo_url" alt="لوگوی سازمان" @error="logoFailed = true" />
                        <strong>{{ slip.organization || details.organization || 'سازمان' }}</strong>
                    </div>
                    <div class="period">
                        <strong>فیش حقوقی</strong>
                        <span>ماه {{ monthName }}</span>
                        <span>سال {{ faNumber(slip.year) }}</span>
                    </div>
                    <div class="work-time">
                        <span>اضافه کار <b>{{ duration(details.overtime_minutes) }}</b></span>
                        <span>کسر کار <b>{{ duration(details.shortfall_minutes) }}</b></span>
                        <span>مأموریت <b>{{ display(details.mission_days) }}</b></span>
                    </div>
                    <div class="date-range">
                        <strong>بازه محاسبه</strong>
                        <span>از ۱ {{ monthName }}</span>
                        <span>تا {{ details.month_days ? faNumber(details.month_days) + ' ' + monthName : 'پایان ماه' }}</span>
                        <span>کارکرد: {{ faNumber(slip.snapshot.days) }} روز</span>
                    </div>
                </header>
                <div class="slip-body">
                    <section class="identity">
                        <h2>مشخصات</h2>
                        <dl>
                            <div><dt>کد کارمند</dt><dd>{{ display(details.employee_code) }}</dd></div>
                            <div><dt>نام</dt><dd>{{ details.first_name || slip.snapshot.employee_name || '—' }}</dd></div>
                            <div><dt>نام خانوادگی</dt><dd>{{ display(details.last_name) }}</dd></div>
                            <div><dt>شماره ملی</dt><dd>{{ display(details.national_id) }}</dd></div>
                            <div><dt>تحصیلات</dt><dd>—</dd></div>
                            <div><dt>جنسیت</dt><dd>—</dd></div>
                            <div><dt>سمت</dt><dd>{{ display(details.position) }}</dd></div>
                            <div><dt>شماره حساب</dt><dd>—</dd></div>
                            <div><dt>شماره شبا</dt><dd>—</dd></div>
                            <div><dt>نوع حقوق</dt><dd>{{ details.salary_type ? salaryTypes[details.salary_type] : '—' }}</dd></div>
                        </dl>
                    </section>
                    <section class="income">
                        <h2>حقوق و مزایا</h2>
                        <div class="income-columns">
                            <dl v-for="(column, index) in earnings" :key="index">
                                <div v-for="[key, label] in column" :key="key"><dt>{{ label }}</dt><dd>{{ money(key) }}</dd></div>
                            </dl>
                        </div>
                        <div class="income-subtotals">
                            <div>جمع حقوق <b>{{ faNumber(salaryIncome) }} ریال</b></div>
                            <div>جمع سایر <b>{{ faNumber(otherIncome) }} ریال</b></div>
                        </div>
                        <div class="income-totals">جمع درآمدها <b>{{ money('gross') }}</b></div>
                    </section>
                    <section class="deductions">
                        <h2>کسورات</h2>
                        <dl>
                            <div v-for="[key, label] in deductions" :key="key"><dt>{{ label }}</dt><dd>{{ money(key) }}</dd></div>
                        </dl>
                        <div class="deduction-total">جمع کسور <b>{{ money('deductions') }}</b></div>
                    </section>
                </div>
                <footer class="net-pay">
                    <strong>خالص قابل پرداخت: {{ money('net') }}</strong>
                    <span>{{ netWords }}</span>
                </footer>
            </article>
        </div>
    </main>
</template>

<style scoped>
.slip-page { min-height: 100vh; padding: 1.5rem; background: #f1f5f9; color: #111; font-family: Vazirmatn, Tahoma, Arial, sans-serif; }
.slip-actions { max-width: 210mm; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.slip-actions h1 { font-weight: 700; font-size: 1.25rem; }
.slip-actions p { font-size: .85rem; color: #475569; }
.action-buttons { display: flex; gap: .5rem; }
.action-buttons button { padding: .6rem 1rem; border-radius: .7rem; font-size: .9rem; font-weight: 600; }
.back-button { border: 1px solid #cbd5e1; background: white; }
.print-button { background: #4338ca; color: white; }
.slip-scroll { overflow-x: auto; }
.payslip { box-sizing: border-box; width: 200mm; min-height: 136mm; margin: 0 auto; display: flex; flex-direction: column; background: white; border: .3mm solid #222; font-size: 9pt; line-height: 1.5; font-weight: 600; }
.slip-header { display: grid; grid-template-columns: 1.3fr .85fr .95fr 1fr; min-height: 29mm; border-bottom: .3mm solid #222; align-items: center; padding: 1.5mm 2mm; gap: 2mm; }
.slip-header > div { display: flex; flex-direction: column; gap: .5mm; }
.slip-header > .organization { flex-direction: row; align-items: center; justify-content: center; gap: 2mm; font-size: 14pt; font-weight: 800; text-align: center; }
.organization img { width: 17mm; height: 19mm; object-fit: contain; flex: none; }
.period strong { font-size: 12pt; }
.date-range strong { margin-bottom: .5mm; }
.work-time span { display: flex; justify-content: space-between; gap: 1mm; }
.slip-body { display: grid; grid-template-columns: 25% 50% 25%; flex: 1; min-height: 96mm; }
.slip-body section { min-width: 0; display: flex; flex-direction: column; }
.identity, .income { border-left: .3mm solid #222; }
.slip-body h2 { text-align: center; font-size: 10pt; font-weight: 800; border-bottom: .3mm solid #222; padding: 1mm; margin: 0; }
.slip-body dl { margin: 0; padding: 1mm 1.5mm; }
.slip-body dl > div, .income-totals, .deduction-total { display: flex; justify-content: space-between; align-items: baseline; gap: 1mm; }
.slip-body dl > div { min-height: 7.5mm; padding: .8mm 0; }
.slip-body dt { white-space: nowrap; }
.slip-body dd { margin: 0; text-align: left; overflow-wrap: anywhere; }
.income-columns { display: grid; grid-template-columns: 1fr 1fr; flex: 1; }
.income-columns > dl:first-child { border-left: .25mm solid #222; }
.income-subtotals { display: grid; grid-template-columns: 1fr 1fr; border-top: .3mm solid #222; }
.income-subtotals > div { display: flex; justify-content: space-between; gap: 1mm; padding: 1mm 1.5mm; }
.income-subtotals > div:first-child { border-left: .25mm solid #222; }
.income-totals, .deduction-total { border-top: .3mm solid #222; padding: 1mm 1.5mm; min-height: 7mm; }
.deduction-total { margin-top: auto; }
.net-pay { min-height: 9mm; display: flex; align-items: center; justify-content: space-between; gap: 3mm; border-top: .3mm solid #222; padding: 1mm 2mm; }
.net-pay strong { white-space: nowrap; font-size: 10pt; }
.net-pay span { text-align: center; flex: 1; }
@page { size: A5 landscape; margin: 5mm; }
@media print {
    :global(html), :global(body) { margin: 0 !important; padding: 0 !important; background: white !important; }
    .slip-page { min-height: 0; padding: 0; background: white; }
    .slip-actions { display: none; }
    .slip-scroll { overflow: visible; }
    .payslip { width: 200mm; margin: 0; break-inside: avoid; }
}
</style>
