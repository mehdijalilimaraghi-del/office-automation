<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { operationsDate, type OperationsPage } from "@/types/operations";
defineProps<{
    employee: { id: number; name: string };
    entries: OperationsPage<{
        id: number;
        revision: number;
        actor: string;
        created_at: string;
        snapshot: {
            personnel_code: string;
            employment_type: string;
            employment_status: string;
            started_on: string | null;
            contract_ends_on: string | null;
            private_data: { address?: string; notes?: string };
        };
    }>;
}>();
const types: Record<string, string> = {
    permanent: "دائم",
    fixed_term: "مدت‌معین",
    contractor: "پیمانکار",
    intern: "کارآموز",
    other: "سایر",
};
const statuses: Record<string, string> = {
    prehire: "پیش از استخدام",
    active: "شاغل",
    suspended: "تعلیق",
    terminated: "پایان همکاری",
};
const date = (v: string | null) =>
    v
        ? new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "medium",
              timeZone: "UTC",
          }).format(new Date(v + "T12:00:00Z"))
        : "—";
</script>
<template>
    <OperationsLayout
        :title="`تاریخچهٔ همکاری ${employee.name}`"
        subtitle="نسخه‌های ثبت‌شدهٔ پرونده نگهداری می‌شوند؛ تغییر جدید، اطلاعات گذشته را حذف نمی‌کند."
        ><template #actions
            ><Link
                :href="route('operations.hr.employee', employee.id)"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت به پرونده</Link
            ></template
        >
        <section class="space-y-5 rounded-2xl border bg-white p-5">
            <article
                v-for="entry in entries.data"
                :key="entry.id"
                class="rounded-xl border p-5"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h2 class="font-semibold">
                        نسخهٔ {{ entry.revision.toLocaleString("fa-IR") }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{ entry.actor }} ·
                        {{ operationsDate(entry.created_at) }}
                    </p>
                </div>
                <dl class="mt-5 grid gap-5 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">کد پرسنلی</dt>
                        <dd class="mt-2">
                            {{ entry.snapshot.personnel_code }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">همکاری</dt>
                        <dd class="mt-2">
                            {{ types[entry.snapshot.employment_type] }} ·
                            {{ statuses[entry.snapshot.employment_status] }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">شروع همکاری</dt>
                        <dd class="mt-2">
                            {{ date(entry.snapshot.started_on) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">پایان قرارداد</dt>
                        <dd class="mt-2">
                            {{ date(entry.snapshot.contract_ends_on) }}
                        </dd>
                    </div>
                    <div
                        v-if="entry.snapshot.private_data.address"
                        class="sm:col-span-2"
                    >
                        <dt class="text-slate-500">نشانی ثبت‌شده</dt>
                        <dd class="mt-2 whitespace-pre-wrap">
                            {{ entry.snapshot.private_data.address }}
                        </dd>
                    </div>
                    <div
                        v-if="entry.snapshot.private_data.notes"
                        class="sm:col-span-2"
                    >
                        <dt class="text-slate-500">یادداشت پرونده</dt>
                        <dd class="mt-2 whitespace-pre-wrap leading-7">
                            {{ entry.snapshot.private_data.notes }}
                        </dd>
                    </div>
                </dl>
            </article>
            <p
                v-if="!entries.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                سابقه‌ای ثبت نشده است.
            </p>
            <Pagination :data="entries" /></section
    ></OperationsLayout>
</template>
