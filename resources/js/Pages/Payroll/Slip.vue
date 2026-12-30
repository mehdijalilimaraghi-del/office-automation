<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import PayslipSheet from '@/Components/Payroll/PayslipSheet.vue';
import type { PrintSlip } from '@/Utils/payrollPrint';

const props = defineProps<{ slip: PrintSlip; canManage?: boolean }>();
const paper = ref<'a5' | 'a4'>('a5');
async function print() {
    await document.fonts.ready;
    await Promise.all(Array.from(document.images, image => image.decode().catch(() => undefined)));
    window.print();
}
</script>

<template>
    <Head title="فیش حقوقی" />
    <main dir="rtl" class="slip-page" :class="'paper-' + paper">
        <div class="slip-actions">
            <div><h1>فیش حقوقی</h1><p>مشاهده و چاپ فیش منتشرشده</p></div>
            <div class="action-buttons">
                <Link :href="route(canManage ? 'payroll.print.center' : 'payroll.mine')">بازگشت</Link>
                <label>کاغذ
                    <select v-model="paper"><option value="a5">A5 افقی</option><option value="a4">A4 افقی</option></select>
                </label>
                <button type="button" class="print-button" @click="print">چاپ فیش</button>
            </div>
        </div>
        <div class="slip-scroll"><PayslipSheet :slip="props.slip" /></div>
    </main>
</template>

<style scoped>
.slip-page { min-height: 100vh; padding: 1.5rem; background: #f1f5f9; color: #111; font-family: Vazirmatn, Tahoma, Arial, sans-serif; }
.slip-actions { max-width: 210mm; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
.slip-actions h1 { font-weight: 700; font-size: 1.25rem; }
.slip-actions p { font-size: .85rem; color: #475569; }
.action-buttons { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
.action-buttons a, .action-buttons button, .action-buttons select { padding: .6rem 1rem; border: 1px solid #cbd5e1; background: white; border-radius: .7rem; font-size: .9rem; font-weight: 600; }
.action-buttons .print-button { background: #4338ca; color: white; }
.slip-scroll { overflow-x: auto; display: flex; justify-content: safe center; }
@page slipA5 { size: A5 landscape; margin: 2mm; }
@page slipA4 { size: A4 landscape; margin: 10mm; }
@media print {
    :global(html), :global(body) { margin: 0 !important; padding: 0 !important; background: white !important; }
    .slip-page { min-height: 0; padding: 0; background: white; }
    .slip-actions { display: none; }
    .slip-scroll { overflow: visible; display: block; break-inside: avoid; }
    .paper-a5 .slip-scroll { page: slipA5; }
    .paper-a4 .slip-scroll { page: slipA4; }
    .slip-scroll :deep(.payslip) { margin: 0 auto; }
    .paper-a5 .slip-scroll :deep(.payslip) { width: 206mm; min-height: 142mm; font-size: 8.5pt; line-height: 1.3; }
    .paper-a5 .slip-scroll :deep(.slip-body) { min-height: 98mm; }
    .paper-a4 .slip-scroll :deep(.payslip) { zoom: 1.35; }
}
</style>
