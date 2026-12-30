<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { persianDigits } from '@/Utils/persianNumbers';
import { payrollMonths } from '@/Utils/payroll';

type Day = { day: number; weekday: number; date: string; holiday: boolean };
type Person = { id: number; name: string };
const props = defineProps<{ year: number; month: number; days: Day[]; people: Person[] }>();
const weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
const sheets = computed(() => {
    const result: Array<Array<Person | null>> = [];
    for (let i = 0; i < Math.max(props.people.length, 1); i += 3) {
        const sheet: Array<Person | null> = props.people.slice(i, i + 3);
        while (sheet.length < 3) sheet.push(null);
        result.push(sheet);
    }
    return result;
});
function printReport() { window.print(); }
onMounted(async () => {
    if (new URLSearchParams(window.location.search).get('print') === '1') {
        await document.fonts.ready;
        printReport();
    }
});
</script>

<template>
    <main dir="rtl" class="report">
        <div class="report-actions">
            <div><h1>چاپ ساعت کاری</h1><p>فرم ثبت ساعت کاری {{ payrollMonths[month - 1] }} {{ persianDigits(String(year)) }}</p></div>
            <button type="button" class="print-button" @click="printReport">چاپ ساعت کاری</button>
        </div>
        <div v-for="(sheet, index) in sheets" :key="index" class="sheet">
            <table>
                <colgroup>
                    <col class="day-col"><col class="date-col">
                    <col v-for="n in sheet.length * 3" :key="n">
                </colgroup>
                <thead>
                    <tr><th :colspan="2 + sheet.length * 3" class="month-title">{{ payrollMonths[month - 1] }} {{ persianDigits(String(year)) }}</th></tr>
                    <tr>
                        <th rowspan="2">روز</th><th rowspan="2">تاریخ</th>
                        <th v-for="(person, i) in sheet" :key="i" colspan="3" class="person-name" :class="{ 'group-divider': i < sheet.length - 1 }">{{ person?.name ?? '' }}</th>
                    </tr>
                    <tr>
                        <template v-for="(_, i) in sheet" :key="i">
                            <th>ورود</th><th>خروج</th><th :class="{ 'group-divider': i < sheet.length - 1 }">م. ساعتی</th>
                        </template>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="day in days" :key="day.day" :class="day.holiday ? 'holiday' : day.weekday === 6 ? 'friday' : day.weekday === 5 ? 'thursday' : ''">
                        <th>{{ weekdays[day.weekday] }}</th><td dir="ltr">{{ persianDigits(day.date) }}</td>
                        <template v-for="(_, i) in sheet" :key="i">
                            <td></td><td></td><td :class="{ 'group-divider': i < sheet.length - 1 }"></td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
    </main>
</template>

<style scoped>
.report { padding: 1.5rem; color: #17212b; font-family: Vazirmatn, Tahoma, sans-serif; overflow-x: auto; }
.report-actions { max-width: 194mm; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.report-actions h1 { font-size: 1.2rem; font-weight: 700; }
.report-actions p { color: #526170; font-size: .85rem; }
.print-button { background: #4338ca; color: white; border-radius: .75rem; padding: .65rem 1.2rem; font-weight: 600; }
.print-button:hover { background: #3730a3; }
.print-button:focus-visible { outline: 2px solid #4338ca; outline-offset: 3px; }
.sheet { width: 194mm; max-width: none; background: white; margin: 0 auto 1.5rem; padding: 3mm; box-shadow: 0 2px 12px #0002; }
table { width: 100%; height: 279mm; border-collapse: collapse; table-layout: fixed; font-size: 10pt; color: #111; }
.day-col { width: 19mm; } .date-col { width: 22mm; }
th, td { border: .25mm solid #333; text-align: center; vertical-align: middle; padding: 0 .5mm; line-height: 1.15; overflow-wrap: anywhere; }
thead th { font-weight: 700; }
.month-title { background: #83b9ba; font-size: 13pt; height: 9mm; }
.person-name { height: 7mm; }
.group-divider { border-left: .6mm solid #333; }
thead tr:last-child { height: 6mm; }
.holiday { background: #e6b6e6; }
.thursday { background: #fff3a1; }
.friday { background: #c3ed9b; }
@page { size: A4 portrait; margin: 8mm; }
@media print {
    :global(html), :global(body) { margin: 0 !important; padding: 0 !important; min-height: 0 !important; background: white !important; }
    .report { padding: 0; overflow: visible; }
    .report-actions { display: none; }
    .sheet { width: 100%; padding: 0; margin: 0; box-shadow: none; break-after: page; }
    .sheet:last-child { break-after: auto; }
    table { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    tr { break-inside: avoid; }
  }
</style>
