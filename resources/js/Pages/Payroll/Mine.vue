<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import { payrollMonths, faNumber } from "@/Utils/payroll";
defineProps<{ slips: Array<{ id: number; year: number; month: number; created_at: string }> }>();
</script>
<template>
    <PayrollLayout title="فیش‌های حقوقی من" active="mine" subtitle="فقط فیش‌های منتشرشده برای حساب شما در این بخش نمایش داده می‌شوند.">
        <section class="space-y-3 rounded-2xl border bg-white p-5">
            <p v-if="!slips.length" class="p-8 text-center text-sm text-slate-500">هنوز فیشی برای شما منتشر نشده است.</p>
            <Link v-for="s in slips" :key="s.id" :href="route('payroll.slip', s.id)" class="flex items-center justify-between rounded-xl border p-4 hover:bg-slate-50">
                <strong>فیش {{ payrollMonths[s.month-1] }} {{ faNumber(s.year) }}</strong><span class="text-sm text-indigo-700">مشاهده و چاپ</span>
            </Link>
        </section>
    </PayrollLayout>
</template>
