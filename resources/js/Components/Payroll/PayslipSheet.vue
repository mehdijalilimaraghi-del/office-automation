<script setup lang="ts">
import { computed } from 'vue';
import { faNumber, payrollMonths, durationMinutes } from '@/Utils/payroll';
import { rialWords } from '@/Utils/rialWords';
import { localizeMixedText, persianDigits } from '@/Utils/persianNumbers';
import type { PrintSlip } from '@/Utils/payrollPrint';

const props = withDefaults(defineProps<{ slip: PrintSlip; variant?: 'normal' | 'insurance' }>(), { variant: 'normal' });
const details = computed(() => props.slip.snapshot.print_details ?? {});
const monthName = computed(() => payrollMonths[props.slip.month - 1] ?? '');
const insured = computed(() => props.variant === 'insurance');
const salaryTypes: Record<number, string> = { 1: 'ساعتی', 2: 'ساعتی بیمه', 3: 'تمام وقت', 4: 'حقوق ثابت', 5: 'سرباز' };
const income = [['base', 'پایه حقوق'], ['housing', 'حق مسکن'], ['food', 'بن خواربار'], ['transport', 'ایاب و ذهاب'],
    ['marriage', 'حق تأهل'], ['children', 'حق اولاد'], ['seniority', 'سنوات ماهانه'], ['overtime', 'اضافه کار'], ['mission', 'حق مأموریت']];
const other = [['reward', 'پاداش']];
const deductions = [['loan', 'وام'], ['shortfall', 'کسر کار'], ['insurance', 'بیمه'], ['tax', 'مالیات'], ['supplementary', 'بیمه تکمیلی']];
const rows = computed(() => insured.value ? income.filter(([key]) => ['base', 'housing', 'food', 'marriage', 'children', 'seniority'].includes(key)) : income);
const value = (key: string) => insured.value && income.some(([k]) => k === key)
    ? props.slip.snapshot.insurance_print?.income[key] : props.slip.snapshot[key];
const money = (v: unknown) => typeof v === 'number' ? faNumber(v) + ' ریال' : '—';
const display = (v: unknown) => v == null || v === '' ? '—' : localizeMixedText(String(v));
const duration = (v: unknown) => {
    if (v == null) return '—';
    const minutes = durationMinutes(v);
    return persianDigits(Math.floor(minutes / 60) + ':' + String(minutes % 60).padStart(2, '0'));
};
const gross = computed(() => insured.value ? Object.values(props.slip.snapshot.insurance_print?.income ?? {}).reduce((a, b) => a + b, 0) : Number(props.slip.snapshot.gross ?? 0));
const net = computed(() => insured.value ? gross.value - (props.slip.snapshot.insurance_print?.employee_insurance ?? 0) - Number(props.slip.snapshot.tax ?? 0) : Number(props.slip.snapshot.net ?? 0));
const otherIncome = computed(() => insured.value ? 0 : Number(props.slip.snapshot.reward ?? 0));
</script>

<template>
    <article dir="rtl" class="payslip" :aria-label="insured ? 'فیش اعلامی بیمه' : 'فیش حقوقی'">
        <header class="slip-header">
            <div class="organization">
                <div class="logo-space"><img v-if="slip.logo_url" :src="slip.logo_url" alt="لوگوی سازمان" /></div>
                <strong>{{ slip.organization || details.organization || 'سازمان' }}</strong>
            </div>
            <div class="period"><strong>{{ insured ? 'فیش اعلامی بیمه' : 'فیش حقوقی' }}</strong><span>ماه {{ monthName }}</span><span>سال {{ faNumber(slip.year) }}</span></div>
            <div class="work-time">
                <template v-if="!insured">
                    <span>اضافه کار <b>{{ duration(details.overtime_minutes) }}</b></span>
                    <span>کسر کار <b>{{ duration(details.shortfall_minutes) }}</b></span>
                    <span>مأموریت <b>{{ display(details.mission_days) }}</b></span>
                </template>
                <template v-else><span>روز بیمه <b>{{ display(slip.snapshot.insurance_print?.days) }}</b></span></template>
            </div>
            <div class="date-range"><strong>بازه محاسبه</strong><span>از ۱ {{ monthName }}</span>
                <span>تا {{ details.month_days ? faNumber(details.month_days) + ' ' + monthName : 'پایان ماه' }}</span>
                <span>کارکرد: {{ display(insured ? slip.snapshot.insurance_print?.days : slip.snapshot.days) }} روز</span>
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
                    <div><dt>تحصیلات</dt><dd>{{ display(details.education) }}</dd></div>
                    <div><dt>جنسیت</dt><dd>{{ display(details.gender) }}</dd></div>
                    <div><dt>سمت</dt><dd>{{ display(details.position) }}</dd></div>
                    <div><dt>شماره حساب</dt><dd>{{ display(details.bank_account) }}</dd></div>
                    <div><dt>شماره شبا</dt><dd>{{ display(details.iban) }}</dd></div>
                    <div><dt>نوع حقوق</dt><dd>{{ details.salary_type ? salaryTypes[details.salary_type] : '—' }}</dd></div>
                </dl>
            </section>
            <section class="income">
                <h2>حقوق و مزایا</h2>
                <div class="income-columns">
                    <dl><div v-for="[key, label] in rows" :key="key"><dt>{{ label }}</dt><dd>{{ money(value(key)) }}</dd></div></dl>
                    <dl v-if="!insured"><div v-for="[key, label] in other" :key="key"><dt>{{ label }}</dt><dd>{{ money(value(key)) }}</dd></div></dl>
                </div>
                <div v-if="!insured" class="income-subtotals">
                    <div>جمع حقوق <b>{{ money(gross - otherIncome) }}</b></div>
                    <div>جمع سایر <b>{{ money(otherIncome) }}</b></div>
                </div>
                <div class="income-totals">جمع درآمدها <b>{{ money(gross) }}</b></div>
            </section>
            <section class="deductions">
                <h2>کسورات</h2>
                <dl v-if="!insured"><div v-for="[key, label] in deductions" :key="key"><dt>{{ label }}</dt><dd>{{ money(value(key)) }}</dd></div></dl>
                <dl v-else><div><dt>بیمه سهم فرد</dt><dd>{{ money(slip.snapshot.insurance_print?.employee_insurance) }}</dd></div>
                    <div><dt>مالیات</dt><dd>{{ money(slip.snapshot.tax) }}</dd></div></dl>
                <div class="deduction-total">جمع کسور <b>{{ money(insured ? gross - net : slip.snapshot.deductions) }}</b></div>
            </section>
        </div>
        <footer class="net-pay">
            <div class="net-line"><strong>خالص قابل پرداخت: {{ money(net) }}</strong><span>{{ rialWords(net) }}</span></div>
            <div v-if="!insured && slip.snapshot.allocation" class="allocation">
                <span>{{ slip.snapshot.allocation.confirmed ? 'حساب شرکت' : 'پیشنهاد حساب شرکت' }} <b>{{ money(slip.snapshot.allocation.company) }}</b></span>
                <span>{{ slip.snapshot.allocation.confirmed ? 'حساب شخصی' : 'پیشنهاد حساب شخصی' }} <b>{{ money(slip.snapshot.allocation.personal) }}</b></span>
            </div>
        </footer>
    </article>
</template>

<style scoped>
.payslip { box-sizing: border-box; width: 200mm; min-height: 136mm; flex: none; display: flex; flex-direction: column; background: white; color: #111; border: .3mm solid #222; font: 600 9pt/1.4 Vazirmatn, Tahoma, Arial, sans-serif; }
.slip-header { display: grid; grid-template-columns: 1.5fr .8fr .95fr 1fr; min-height: 25mm; border-bottom: .3mm solid #222; align-items: center; padding: 1.5mm 2mm; gap: 2mm; }
.slip-header > div { display: flex; flex-direction: column; gap: .5mm; }
.slip-header .organization { flex-direction: row; align-items: center; gap: 2mm; font-size: 13pt; font-weight: 800; }
.logo-space { width: 17mm; height: 19mm; flex: none; display: grid; place-items: center; }
.logo-space img { max-width: 100%; max-height: 100%; object-fit: contain; }
.period strong { font-size: 12pt; }
.work-time span { display: flex; justify-content: space-between; gap: 1mm; }
.slip-body { display: grid; grid-template-columns: 27% 48% 25%; flex: 1; min-height: 94mm; }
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
.net-pay { border-top: .3mm solid #222; padding: 1mm 2mm; }
.net-line, .allocation, .allocation span { display: flex; justify-content: space-between; align-items: baseline; gap: 2mm; }
.net-line strong { white-space: nowrap; font-size: 10pt; }
.net-line span { text-align: center; flex: 1; }
.allocation { margin-top: 1mm; padding-top: 1mm; border-top: .2mm solid #777; }
.allocation span { flex: 1; }
</style>
