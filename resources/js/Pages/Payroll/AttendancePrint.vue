<script setup lang="ts">
import { computed } from 'vue';
import { persianDigits } from '@/Utils/persianNumbers';
import { payrollMonths } from '@/Utils/payroll';

type Day = { day: number; weekday: number; date: string; holiday: boolean };
type Values = { Enter?: string | null; Left?: string | null; Leave?: string | null };
type Person = { id: number; name: string; days: Record<number, Values> };
const props = defineProps<{ year: number; month: number; days: Day[]; people: Person[] }>();
const weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
const sheets = computed(() => {
    const result: Person[][] = [];
    for (let i = 0; i < props.people.length; i += 3) result.push(props.people.slice(i, i + 3));
    return result;
});
function value(person: Person, day: number, field: keyof Values) {
    const raw = person.days[day]?.[field] ?? '';
    if (raw === '*') return field === 'Enter' ? 'مرخصی' : '';
    if (raw === '**') return field === 'Enter' ? 'مأموریت' : '';
    return persianDigits(String(raw));
}
function printReport() { window.print(); }
</script>

<template>
    <main dir="rtl" class="report">
        <div class="report-actions">
            <div><h1>پیش‌نمایش چاپ ساعت کاری</h1><p>کارکرد ثبت‌شدهٔ {{ payrollMonths[month - 1] }} {{ persianDigits(String(year)) }}</p></div>
            <button v-if="sheets.length" type="button" class="print-button" @click="printReport">چاپ گزارش</button>
        </div>
        <p v-if="!sheets.length" class="empty">برای این ماه کارکرد روزانه‌ای ثبت نشده است.</p>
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
                        <th v-for="person in sheet" :key="person.id" colspan="3" class="person-name">{{ person.name }}</th>
                    </tr>
                    <tr>
                        <template v-for="person in sheet" :key="person.id">
                            <th>ورود</th><th>خروج</th><th class="group-end">م. ساعتی</th>
                        </template>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="day in days" :key="day.day" :class="day.holiday ? 'holiday' : day.weekday === 6 ? 'friday' : day.weekday === 5 ? 'thursday' : ''">
                        <th>{{ weekdays[day.weekday] }}</th><td dir="ltr">{{ persianDigits(day.date) }}</td>
                        <template v-for="person in sheet" :key="person.id">
                            <td>{{ value(person, day.day, 'Enter') }}</td>
                            <td>{{ value(person, day.day, 'Left') }}</td>
                            <td class="group-end">{{ value(person, day.day, 'Leave') }}</td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
    </main>
</template>

<style scoped>
.report { padding: 1.5rem; color: #17212b; font-family: Vazirmatn, Tahoma, sans-serif; }
.report-actions { max-width: 194mm; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.report-actions h1 { font-size: 1.2rem; font-weight: 700; }
.report-actions p { color: #526170; font-size: .85rem; }
.print-button { background: #4338ca; color: white; border-radius: .75rem; padding: .65rem 1.2rem; font-weight: 600; }
.empty { text-align: center; padding: 2rem; }
.sheet { width: 194mm; max-width: none; background: white; margin: 0 auto 1.5rem; padding: 3mm; box-shadow: 0 2px 12px #0002; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; color: #111; }
.day-col { width: 19mm; } .date-col { width: 22mm; }
th, td { border: .25mm solid #333; text-align: center; vertical-align: middle; padding: .5mm; overflow-wrap: anywhere; }
thead th { font-weight: 700; }
.month-title { background: #83b9ba; font-size: 13pt; height: 9mm; }
.person-name { height: 7mm; border-left-width: .7mm; }
.group-end { border-left-width: .7mm; }
thead tr:last-child { height: 6mm; }
tbody tr { height: 7.7mm; }
.holiday { background: #e6b6e6; }
.thursday { background: #fff3a1; }
.friday { background: #c3ed9b; }
@page { size: A4 portrait; margin: 8mm; }
@media print {
    :global(html), :global(body) { margin: 0 !important; padding: 0 !important; min-height: 0 !important; background: white !important; }
    .report { padding: 0; }
    .report-actions, .empty { display: none; }
    .sheet { width: 100%; padding: 0; margin: 0; box-shadow: none; break-after: page; }
    .sheet:last-child { break-after: auto; }
    table { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    tr { break-inside: avoid; }
  }
</style>
