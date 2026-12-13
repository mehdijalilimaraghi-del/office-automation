<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import Errors from "@/Components/SalesErrors.vue";
import IntelligenceLayout from "@/Components/IntelligenceLayout.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import {
    sourceLabels,
    statusLabels,
    slaStatuses,
    exactRial,
    type SourceType,
} from "@/types/intelligence";
import { assetStates } from "@/types/operations";
type Group = {
    total: number;
    statuses: Array<{ status: string; total: number }>;
    daily: Array<{ day: string; total: number }>;
    amount_rial: string | null;
};
const props = defineProps<{
    filters: { from: string; to: string };
    groups: Record<SourceType, Group>;
    performance: Array<{
        person: string;
        department: string;
        total: number;
        completed: number;
        average_hours: number | null;
    }>;
    performanceTruncated: boolean;
    bottlenecks: Array<{
        id: number;
        title: string;
        task_id: number;
        waiting_hours: number | null;
    }>;
    crm: Array<{ stage: string; total: number; amount_rial: string }>;
    resources: {
        assets: Array<{ state: string; total: number }>;
        low_stock: number | null;
    };
    sla: Array<{ status: string; total: number }>;
    canConfigure: boolean;
}>();
const page = usePage();
const from = ref<string | null>(props.filters.from);
const to = ref<string | null>(props.filters.to);
const source = ref<SourceType>("task");
const bucket = ref("weekly");
const loading = ref(false);
function apply() {
    router.get(
        route("intelligence.index"),
        { from: from.value, to: to.value },
        {
            preserveState: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
}
const count = (n: number) => n.toLocaleString("fa-IR");
const dateLabel = (v: string) =>
    new Intl.DateTimeFormat("fa-IR", {
        dateStyle: "medium",
        timeZone: "UTC",
    }).format(new Date(v + "T12:00:00Z"));
const trend = computed(() => {
    const groups = new Map<
        string,
        { key: string; label: string; total: number }
    >();
    for (const row of props.groups[source.value].daily) {
        const date = new Date(row.day.slice(0, 10) + "T12:00:00Z");
        let key = row.day.slice(0, 10);
        let label = dateLabel(key);
        if (bucket.value === "weekly") {
            date.setUTCDate(date.getUTCDate() - ((date.getUTCDay() + 1) % 7));
            key = date.toISOString().slice(0, 10);
            label = "هفتهٔ " + dateLabel(key);
        }
        if (bucket.value === "monthly") {
            const parts = Object.fromEntries(
                new Intl.DateTimeFormat("en-US-u-ca-persian", {
                    year: "numeric",
                    month: "2-digit",
                    timeZone: "UTC",
                })
                    .formatToParts(date)
                    .map((p) => [p.type, p.value]),
            );
            key = parts.year + "-" + parts.month;
            label = new Intl.DateTimeFormat("fa-IR", {
                year: "numeric",
                month: "long",
                timeZone: "UTC",
            }).format(date);
        }
        const current = groups.get(key) ?? { key, label, total: 0 };
        current.total += row.total;
        groups.set(key, current);
    }
    return [...groups.values()];
});
const max = computed(() => Math.max(1, ...trend.value.map((row) => row.total)));
const stages: Record<string, string> = {
    new: "جدید",
    qualified: "ارزیابی‌شده",
    proposal: "پیشنهاد",
    negotiation: "مذاکره",
    won: "موفق",
    lost: "ناموفق",
};
</script>
<template>
    <IntelligenceLayout
        title="گزارش‌های عملیاتی"
        subtitle="آمار و جزئیات فقط از مواردی محاسبه می‌شوند که اکنون در ماژول اصلی اجازهٔ مشاهدهٔ آن‌ها را دارید."
        ><template #actions
            ><Link
                v-if="canConfigure"
                :href="route('intelligence.sla')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >تنظیم مهلت پاسخ</Link
            ></template
        >
        <Errors :errors="page.props.errors" />
        <form
            class="grid gap-5 rounded-2xl border bg-white p-5 sm:grid-cols-3"
            @submit.prevent="apply"
        >
            <label class="text-sm"
                >از تاریخ<JalaliDatePicker
                    v-model="from"
                    required
                    class="mt-2 block" /></label
            ><label class="text-sm"
                >تا تاریخ<JalaliDatePicker
                    v-model="to"
                    required
                    class="mt-2 block" /></label
            ><button
                :disabled="loading"
                class="self-end rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
            >
                {{ loading ? "در حال محاسبه…" : "نمایش گزارش" }}
            </button>
        </form>
        <section
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
            aria-label="خلاصهٔ منابع"
        >
            <button
                v-for="(group, type) in groups"
                :key="type"
                class="rounded-2xl border bg-white p-5 text-start"
                :class="
                    source === type
                        ? 'border-indigo-300 ring-2 ring-indigo-100'
                        : ''
                "
                :aria-pressed="source === type"
                @click="source = type"
            >
                <span class="text-sm text-slate-500">{{
                    sourceLabels[type]
                }}</span
                ><strong class="mt-4 block text-3xl text-slate-900">{{
                    count(group.total)
                }}</strong
                ><span
                    v-if="group.amount_rial !== null"
                    class="mt-3 block text-xs text-indigo-700"
                    >{{ exactRial(group.amount_rial) }} ریال</span
                >
            </button>
        </section>
        <section class="space-y-5 rounded-2xl border bg-white p-5">
            <div class="flex flex-wrap justify-between gap-4">
                <div>
                    <h2 class="font-semibold">
                        روند {{ sourceLabels[source] }}
                    </h2>
                    <p class="mt-2 text-xs text-slate-500">
                        تاریخ ثبت موارد، به وقت تهران
                    </p>
                </div>
                <label class="text-sm"
                    >تجمیع<select v-model="bucket" class="mr-3">
                        <option value="daily">روزانه</option>
                        <option value="weekly">هفتگی</option>
                        <option value="monthly">ماهانهٔ شمسی</option>
                    </select></label
                >
            </div>
            <p
                v-if="!trend.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                در این بازه دادهٔ قابل مشاهده‌ای وجود ندارد.
            </p>
            <div v-else class="space-y-3">
                <div
                    v-for="row in trend"
                    :key="row.key"
                    class="grid grid-cols-[minmax(5rem,10rem)_1fr_3rem] items-center gap-3 text-xs"
                >
                    <span class="leading-6 text-slate-500">{{
                        row.label
                    }}</span>
                    <div class="h-5 rounded bg-indigo-50">
                        <div
                            class="h-full rounded bg-indigo-500"
                            :style="{ width: `${(row.total / max) * 100}%` }"
                            :aria-label="`${row.label}: ${count(row.total)}`"
                            role="img"
                        />
                    </div>
                    <span class="text-end font-semibold">{{
                        count(row.total)
                    }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-3 border-t pt-5">
                <span
                    v-for="state in groups[source].statuses"
                    :key="state.status"
                    class="rounded-full bg-slate-50 px-3 py-2 text-xs text-slate-600"
                    >{{ statusLabels[state.status] ?? state.status }}:
                    {{ count(state.total) }}</span
                >
            </div>
            <a
                :href="
                    route('intelligence.export', {
                        source,
                        from: filters.from,
                        to: filters.to,
                    })
                "
                class="inline-block rounded-xl border px-4 py-2 text-sm text-indigo-700"
                >دریافت جزئیات مجاز در Excel (CSV)</a
            >
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">
                عملکرد دستورکارها به تفکیک مسئول و واحد
            </h2>
            <p
                v-if="performanceTruncated"
                role="status"
                class="mt-3 text-xs leading-7 text-amber-800"
            >
                ۲۰۰ گروه با بیشترین تعداد نمایش داده شده‌اند؛ برای جزئیات بیشتر
                بازه را محدود کنید.
            </p>
            <p
                v-if="!performance.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                داده‌ای برای این گزارش وجود ندارد.
            </p>
            <div v-else class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[35rem] text-start text-sm">
                    <caption class="sr-only">
                        تعداد، تکمیل و میانگین زمان دستورکارها
                    </caption>
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="p-3 text-start">مسئول</th>
                            <th class="p-3 text-start">واحد</th>
                            <th class="p-3 text-start">کل</th>
                            <th class="p-3 text-start">تکمیل‌شده</th>
                            <th class="p-3 text-start">
                                میانگین زمان تا تکمیل (ساعت)
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in performance"
                            :key="index"
                            class="border-b"
                        >
                            <td class="p-3">{{ row.person }}</td>
                            <td class="p-3">{{ row.department }}</td>
                            <td class="p-3">{{ count(row.total) }}</td>
                            <td class="p-3">{{ count(row.completed) }}</td>
                            <td class="p-3">
                                {{
                                    row.average_hours === null
                                        ? "—"
                                        : count(row.average_hours)
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-semibold">قدیمی‌ترین مراحل باز گردش کار</h2>
                <p class="mt-2 text-xs text-slate-500">
                    حداکثر ۳۰ مرحله در دامنهٔ قابل مشاهدهٔ شما
                </p>
                <p
                    v-if="!bottlenecks.length"
                    class="py-8 text-center text-sm text-slate-500"
                >
                    مرحلهٔ باز قابل مشاهده‌ای وجود ندارد.
                </p>
                <Link
                    v-for="step in bottlenecks"
                    :key="step.id"
                    :href="route('tasks.show', step.task_id)"
                    class="mt-4 flex flex-wrap justify-between gap-3 rounded-xl border p-4 text-sm"
                    ><span>{{ step.title }}</span
                    ><span class="text-amber-800"
                        >{{
                            step.waiting_hours === null
                                ? "—"
                                : count(step.waiting_hours)
                        }}
                        ساعت</span
                    ></Link
                >
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-semibold">وضعیت فعلی منابع و مهلت‌های شما</h2>
                <div class="mt-5 flex flex-wrap gap-3">
                    <span
                        v-for="row in resources.assets"
                        :key="row.state"
                        class="rounded-xl bg-slate-50 px-4 py-3 text-sm"
                        >دارایی {{ assetStates[row.state] }}:
                        {{ count(row.total) }}</span
                    ><span
                        v-if="resources.low_stock !== null"
                        class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900"
                        >موجودی در حد سفارش یا کمتر:
                        {{ count(resources.low_stock) }}</span
                    ><span
                        v-for="row in sla"
                        :key="row.status"
                        class="rounded-xl bg-indigo-50 px-4 py-3 text-sm text-indigo-800"
                        >{{ slaStatuses[row.status] }}:
                        {{ count(row.total) }}</span
                    >
                </div>
                <p class="mt-4 text-xs leading-7 text-slate-500">
                    این بخش وضعیت فعلی را نشان می‌دهد؛ اعداد بخش‌های بالایی
                    مربوط به بازهٔ انتخابی هستند.
                </p>
            </section>
        </div>
        <section v-if="crm.length" class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">فرصت‌های فروش در بازه</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-3">
                <article
                    v-for="stage in crm"
                    :key="stage.stage"
                    class="rounded-xl border p-4"
                >
                    <h3 class="text-sm font-semibold">
                        {{ stages[stage.stage] ?? stage.stage }}
                    </h3>
                    <p class="mt-3 text-sm">{{ count(stage.total) }} فرصت</p>
                    <p class="mt-2 text-xs text-indigo-700">
                        {{ exactRial(stage.amount_rial) }} ریال
                    </p>
                </article>
            </div>
        </section></IntelligenceLayout
    >
</template>
