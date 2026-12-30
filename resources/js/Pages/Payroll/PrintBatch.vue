<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PayslipSheet from '@/Components/Payroll/PayslipSheet.vue';
import { faNumber, payrollMonths } from '@/Utils/payroll';
import type { PrintSnapshot, Settlement } from '@/Utils/payrollPrint';

const props = defineProps<{
    sheets: Array<{ year: number; month: number; snapshot?: PrintSnapshot; settlement?: Settlement }>;
    variant: 'normal' | 'insurance' | 'settlement'; paper: 'a4' | 'a5' | 'bulk';
    organization?: string | null; logoUrl?: string | null;
}>();
async function print() {
    await document.fonts.ready;
    await Promise.all(Array.from(document.images, image => image.decode().catch(() => undefined)));
    window.print();
}
const labels: Record<string, string> = { bonus: 'عیدی', severance: 'سنوات', leave: 'مانده مرخصی' };
const pages = computed(() => {
    const count = props.paper === 'bulk' ? 4 : 1;
    return Array.from({ length: Math.ceil(props.sheets.length / count) }, (_, i) => props.sheets.slice(i * count, (i + 1) * count));
});
</script>

<template>
    <Head title="پیش‌نمایش چاپ فیش" />
    <main dir="rtl" class="print-page" :class="'paper-' + paper">
        <div class="toolbar">
            <div><h1>پیش‌نمایش چاپ</h1><p>{{ faNumber(sheets.length) }} فیش</p></div>
            <Link :href="route('payroll.print.center', { year: sheets[0]?.year, month: sheets[0]?.month })">بازگشت</Link>
            <button type="button" @click="print">چاپ</button>
        </div>
        <div v-for="(page, pageIndex) in pages" :key="pageIndex" class="sheet-list">
            <div v-for="(sheet, index) in page" :key="index" class="sheet-cell">
                <PayslipSheet v-if="sheet.snapshot && variant !== 'settlement'"
                    :slip="{ year: sheet.year, month: sheet.month, snapshot: sheet.snapshot, organization, logo_url: logoUrl }" :variant="variant" />
                <article v-else-if="sheet.settlement" class="settlement-sheet">
                    <header>
                        <img v-if="logoUrl" :src="logoUrl" alt="لوگوی سازمان">
                        <strong>{{ organization || 'سازمان' }}</strong><h2>فیش تسویه</h2>
                    </header>
                    <p>کارمند {{ sheet.settlement.employee_name }} · {{ payrollMonths[sheet.month - 1] }} {{ faNumber(sheet.year) }}</p>
                    <p>کد کارمند {{ sheet.settlement.identity.employee_code || '—' }} · شماره ملی {{ sheet.settlement.identity.national_id || '—' }}</p>
                    <table><thead><tr><th>شرح</th><th>مبلغ محاسبه‌شده</th><th>مانده قابل پرداخت</th></tr></thead>
                        <tbody><tr v-for="(label, key) in labels" :key="key"><th>{{ label }}</th><td>{{ faNumber(sheet.settlement.result.gross[key]) }} ریال</td><td>{{ faNumber(sheet.settlement.result.remaining[key]) }} ریال</td></tr></tbody>
                    </table>
                    <footer>جمع مانده قابل پرداخت {{ faNumber(sheet.settlement.result.total) }} ریال</footer>
                    <div class="signatures">امضای مسئول مالی <span>امضای کارمند</span></div>
                </article>
            </div>
        </div>
    </main>
</template>

<style scoped>
.print-page { padding: 1.5rem; min-height: 100vh; background: #f1f5f9; color: #111; font-family: Vazirmatn, Tahoma, Arial, sans-serif; }
.toolbar { max-width: 210mm; margin: 0 auto 1rem; display: flex; align-items: center; gap: .75rem; }
.toolbar div { margin-inline-end: auto; } .toolbar h1 { font-weight: 700; } .toolbar p { font-size: .85rem; }
.toolbar a, .toolbar button { padding: .65rem 1rem; border: 1px solid #cbd5e1; border-radius: .7rem; background: white; }
.toolbar button { background: #4338ca; color: white; }
.sheet-list { display: flex; flex-direction: column; align-items: center; gap: 5mm; overflow-x: auto; }
.sheet-cell { flex: none; }
.settlement-sheet { box-sizing: border-box; width: 200mm; min-height: 136mm; background: white; border: .3mm solid #222; padding: 4mm; font-size: 11pt; }
.settlement-sheet header, .signatures { display: flex; align-items: center; justify-content: space-between; gap: 3mm; }
.settlement-sheet header img { width: 17mm; height: 19mm; object-fit: contain; }
.settlement-sheet h2, .settlement-sheet footer { font-weight: 800; }
.settlement-sheet table { width: 100%; border-collapse: collapse; margin: 5mm 0; }
.settlement-sheet td, .settlement-sheet th { border: .25mm solid #222; padding: 2mm; text-align: center; }
.signatures { margin-top: 8mm; }
.paper-bulk .sheet-list { display: grid; grid-template-columns: repeat(2, 135mm); justify-content: center; gap: 4mm; }
.paper-bulk .sheet-cell { width: 135mm; height: 92mm; overflow: hidden; }
.paper-bulk .sheet-cell > :deep(article) { zoom: .67; }
@page batchA5 { size: A5 landscape; margin: 2mm; }
@page batchA4 { size: A4 landscape; margin: 10mm; }
@page batchFour { size: A4 landscape; margin: 6mm; }
@media print {
    :global(html), :global(body) { margin: 0 !important; padding: 0 !important; background: white !important; }
    .print-page { padding: 0; min-height: 0; background: white; } .toolbar { display: none; }
    .sheet-list { overflow: visible; display: block; }
    .sheet-list { break-after: page; break-inside: avoid; }
    .paper-a5 .sheet-cell { page: batchA5; } .paper-a4 .sheet-cell { page: batchA4; }
    .paper-a5 .sheet-cell > :deep(.payslip) { width: 206mm; min-height: 142mm; font-size: 8.5pt; line-height: 1.3; }
    .paper-a4 .sheet-cell > :deep(article) { zoom: 1.35; }
    .paper-bulk .sheet-list { page: batchFour; display: grid; grid-template-columns: repeat(2, 135mm); gap: 4mm; break-after: page; break-inside: avoid; }
    .paper-bulk .sheet-cell { break-after: auto; }
    .sheet-list:last-child { break-after: auto; }
}
</style>
