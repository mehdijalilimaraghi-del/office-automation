<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import type { OperationsPage } from "@/types/operations";
const props = defineProps<{
    employees: OperationsPage<{
        id: number;
        name: string;
        status: string;
        record_id: number | null;
        personnel_code: string | null;
        employment_status: string | null;
    }>;
    filters: { q?: string };
}>();
const q = ref(props.filters.q ?? "");
const statuses: Record<string, string> = {
    prehire: "پیش از استخدام",
    active: "شاغل",
    suspended: "تعلیق",
    terminated: "پایان همکاری",
};
</script>
<template>
    <OperationsLayout
        title="پروندهٔ کارکنان"
        subtitle="دسترسی این بخش مخصوص مدیر و مسئولان منابع انسانی است."
        ><template #actions
            ><Link
                :href="route('operations.hr.policies')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >سیاست‌های مرخصی</Link
            ></template
        >
        <form
            class="flex flex-wrap gap-3 rounded-2xl border bg-white p-5"
            @submit.prevent="
                router.get(
                    route('operations.hr.index'),
                    { q },
                    { preserveState: true, replace: true },
                )
            "
        >
            <label class="min-w-0 flex-1 text-sm"
                >نام یا کد پرسنلی<input
                    v-model="q"
                    type="search"
                    maxlength="150"
                    class="mt-2 w-full" /></label
            ><button
                class="self-end rounded-xl bg-slate-900 px-5 py-3 text-sm text-white"
            >
                جست‌وجو
            </button>
        </form>
        <section class="overflow-hidden rounded-2xl border bg-white">
            <p
                v-if="!employees.data.length"
                class="p-12 text-center text-sm text-slate-500"
            >
                کارمندی با این مشخصات پیدا نشد.
            </p>
            <Link
                v-for="person in employees.data"
                :key="person.id"
                :href="route('operations.hr.employee', person.id)"
                class="flex flex-wrap justify-between gap-4 border-b p-5 hover:bg-slate-50"
                ><div>
                    <h2 class="font-semibold">{{ person.name }}</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        کد پرسنلی: {{ person.personnel_code ?? "ثبت نشده" }}
                    </p>
                </div>
                <span
                    class="self-center rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-600"
                    >{{
                        person.record_id
                            ? statuses[person.employment_status ?? ""]
                            : "پرونده تشکیل نشده"
                    }}</span
                ></Link
            >
            <div class="px-5 pb-5">
                <Pagination :data="employees" />
            </div></section
    ></OperationsLayout>
</template>
