<script setup lang="ts">
import PayrollLayout from "@/Components/PayrollLayout.vue";
import { faNumber, payrollMonths, slipLabels } from "@/Utils/payroll";
defineProps<{ slip: { year: number; month: number; snapshot: Record<string, number | string | string[]> } }>();
const print = () => window.print();
</script>
<template>
    <PayrollLayout title="فیش حقوقی" active="mine">
        <div class="payroll-print mx-auto max-w-3xl space-y-5 rounded-2xl border bg-white p-6">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b pb-5">
                <div><p class="text-sm text-slate-500">فیش حقوقی منتشرشده</p><h2 class="mt-2 text-xl font-bold">{{ slip.snapshot.employee_name }}</h2>
                    <p class="mt-1 text-sm">{{ payrollMonths[slip.month-1] }} {{ faNumber(slip.year) }}</p></div>
                <button class="print-action rounded-xl bg-indigo-700 px-4 py-3 text-sm text-white" @click="print">چاپ فیش</button>
            </header>
            <dl class="grid gap-2 sm:grid-cols-2"><div v-for="(label,key) in slipLabels" :key="key" class="flex justify-between gap-3 rounded-lg border p-3 text-sm">
                <dt>{{ label }}</dt><dd class="font-semibold">{{ key === 'days' ? faNumber(slip.snapshot[key]) : faNumber(slip.snapshot[key]) + ' ریال' }}</dd>
            </div></dl>
        </div>
    </PayrollLayout>
</template>
<style>
@media print {
    body * { visibility: hidden !important; }
    .payroll-print, .payroll-print * { visibility: visible !important; }
    .payroll-print { position: absolute; inset: 0; width: 100%; max-width: none; border: 0; }
    .payroll-print .print-action { display: none !important; }
}
</style>
