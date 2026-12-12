<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { operationsDate, type OperationsPage } from "@/types/operations";
defineProps<{
    employee: { id: number; name: string };
    entries: OperationsPage<{
        id: number;
        kind: string;
        delta_minutes: number;
        reason: string;
        created_at: string;
        policy_name: string;
    }>;
}>();
const labels: Record<string, string> = {
    adjustment: "اصلاح مانده",
    approved_leave: "مصرف مرخصی",
    leave_reversal: "برگشت مانده",
};
</script>
<template>
    <OperationsLayout
        :title="`گردش ماندهٔ مرخصی ${employee.name}`"
        subtitle="هر تغییر مانده با سند مستقل نگهداری می‌شود؛ حذف یا بازنویسی گردش‌های قبلی انجام نمی‌شود."
        ><template #actions
            ><Link
                :href="route('operations.hr.employee', employee.id)"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت به پرونده</Link
            ></template
        >
        <section class="rounded-2xl border bg-white p-5">
            <p
                v-if="!entries.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                گردشی برای ماندهٔ مرخصی ثبت نشده است.
            </p>
            <article
                v-for="entry in entries.data"
                :key="entry.id"
                class="border-b py-5"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h2 class="font-semibold">
                        {{ entry.policy_name }} ·
                        {{ labels[entry.kind] ?? entry.kind }}
                    </h2>
                    <span
                        class="text-sm font-semibold"
                        :class="
                            entry.delta_minutes < 0
                                ? 'text-rose-700'
                                : 'text-emerald-700'
                        "
                        >{{ entry.delta_minutes > 0 ? "+" : ""
                        }}{{
                            Number(entry.delta_minutes).toLocaleString("fa-IR")
                        }}
                        دقیقه</span
                    >
                </div>
                <p
                    class="mt-3 whitespace-pre-wrap break-words text-sm leading-7 text-slate-600"
                >
                    {{ entry.reason }}
                </p>
                <time class="mt-3 block text-xs text-slate-500">{{
                    operationsDate(entry.created_at)
                }}</time>
            </article>
            <Pagination :data="entries" /></section
    ></OperationsLayout>
</template>
