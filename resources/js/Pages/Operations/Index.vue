<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import {
    requestKinds,
    operationsDate,
    type BusinessRequest,
} from "@/types/operations";
const props = defineProps<{
    summary: Array<{ kind: string; status: string; total: number }>;
    pending: BusinessRequest[];
    staff: Record<string, boolean>;
    canConfigure: boolean;
    managers: string[];
}>();
const total = computed(() =>
    props.summary.reduce((n, row) => n + Number(row.total), 0),
);
const labels: Record<string, string> = {
    hr: "منابع انسانی",
    procurement: "تدارکات",
    inventory: "انبار",
    assets: "دارایی‌ها",
};
</script>
<template>
    <OperationsLayout
        title="منابع و عملیات"
        subtitle="درخواست‌ها، مسئولیت‌های واحدی و پروندهٔ کارکنان را از مسیرهای مشخص دنبال کنید."
        ><template #actions
            ><Link
                v-if="canConfigure"
                :href="route('operations.settings')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >تنظیم مسئولیت‌ها</Link
            ><Link
                :href="route('operations.requests.create')"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >درخواست جدید</Link
            ></template
        >
        <div class="grid gap-4 sm:grid-cols-3">
            <section class="rounded-2xl border bg-white p-6">
                <p class="text-sm text-slate-500">درخواست‌های قابل مشاهده</p>
                <p class="mt-3 text-3xl font-bold">
                    {{ total.toLocaleString("fa-IR") }}
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-6">
                <p class="text-sm text-slate-500">نیازمند بررسی شما</p>
                <p class="mt-3 text-3xl font-bold text-amber-700">
                    {{ pending.length.toLocaleString("fa-IR") }}
                </p>
            </section>
            <Link
                :href="route('operations.hr.me')"
                class="rounded-2xl border bg-indigo-50 p-6"
                ><h2 class="font-semibold text-indigo-900">
                    پرونده و کارکرد من
                </h2>
                <p class="mt-3 text-sm leading-7 text-indigo-700">
                    سوابق پرسنلی، حضور و ماندهٔ مرخصی
                </p></Link
            >
        </div>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">در صف بررسی شما</h2>
            <p
                v-if="!pending.length"
                class="py-8 text-center text-sm text-slate-500"
            >
                درخواستی منتظر تصمیم شما نیست.
            </p>
            <Link
                v-for="record in pending"
                :key="record.id"
                :href="route('operations.requests.show', record.id)"
                class="mt-4 flex flex-wrap justify-between gap-3 rounded-xl border p-4 hover:bg-slate-50"
                ><span class="font-medium">{{ record.title }}</span
                ><span class="text-sm text-slate-500"
                    >{{ requestKinds[record.kind] }} ·
                    {{ operationsDate(record.submitted_at) }}</span
                ></Link
            >
        </section>
        <section v-if="managers.length" class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">مدیریت مسئولان واحد</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link
                    v-for="domain in managers"
                    :key="domain"
                    :href="route('operations.delegates', domain)"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >مسئولان {{ labels[domain] }}</Link
                >
            </div>
        </section>
        <section
            v-if="staff.procurement"
            class="rounded-2xl border bg-white p-5"
        >
            <h2 class="font-semibold">تدارکات و تأمین</h2>
            <Link
                :href="route('operations.procurement.index')"
                class="mt-4 inline-block rounded-xl border px-4 py-3 text-sm"
                >پرونده‌های خرید و مقایسهٔ پیشنهادها</Link
            >
        </section>
        <section v-if="staff.assets" class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">دارایی‌ها و نگهداری</h2>
            <Link
                :href="route('operations.assets.index')"
                class="mt-4 inline-block rounded-xl border px-4 py-3 text-sm"
                >ثبت، تحویل و گردش تجهیزات</Link
            >
        </section>
        <section v-if="staff.inventory" class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">انبار سازمان</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link
                    :href="route('operations.inventory.index')"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >موجودی انبارها</Link
                ><Link
                    :href="route('operations.inventory.movements')"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >ثبت و پیگیری گردش</Link
                >
            </div>
        </section>
        <section v-if="staff.hr" class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">حوزهٔ مسئولیت شما</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link
                    :href="route('operations.hr.index')"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >پروندهٔ کارکنان</Link
                ><Link
                    :href="route('operations.hr.policies')"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >سیاست‌های مرخصی</Link
                >
            </div>
            <p class="mt-4 text-sm text-slate-500">
                {{
                    Object.entries(staff)
                        .filter(([, enabled]) => enabled)
                        .map(([domain]) => labels[domain])
                        .join("، ")
                }}
            </p>
        </section></OperationsLayout
    >
</template>
