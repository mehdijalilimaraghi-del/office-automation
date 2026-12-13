<script setup lang="ts">
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, router } from "@inertiajs/vue3";
import { ref } from "vue";
const props = defineProps<{
    report: {
        healthy: boolean;
        observed_at: string;
        php: string;
        checks: Array<{
            key: string;
            status: string;
            label: string;
            action: string;
        }>;
        queue_counts: Record<string, number | null>;
        runtime: Record<
            string,
            {
                last_seen_at: string | null;
                age_seconds: number | null;
                last_failure: { at: string; exception_class: string } | null;
            }
        >;
    };
}>();
const refreshing = ref(false);
function refresh() {
    refreshing.value = true;
    router.reload({
        only: ["report"],
        onFinish: () => (refreshing.value = false),
    });
}
const time = (v: string | null) =>
    v
        ? new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: "Asia/Tehran",
          }).format(new Date(v))
        : "هنوز ثبت نشده";
</script>
<template>
    <Head title="سلامت و آمادگی سامانه" /><AuthenticatedLayout
        ><template #header
            ><div class="flex flex-wrap justify-between gap-4">
                <div>
                    <h1 class="text-xl font-bold">سلامت و آمادگی سامانه</h1>
                    <p class="mt-2 text-sm text-slate-500">
                        گزارش همین فرایند وب؛ مقادیر محرمانه و جزئیات اتصال
                        نمایش داده نمی‌شوند.
                    </p>
                </div>
                <button
                    :disabled="refreshing"
                    class="min-h-11 rounded-xl border bg-white px-4"
                    @click="refresh"
                >
                    {{ refreshing ? "در حال بررسی…" : "بررسی دوباره" }}
                </button>
            </div></template
        >
        <main class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <section class="rounded-2xl border bg-white p-6">
                <h2
                    class="font-bold"
                    :class="
                        report.healthy ? 'text-emerald-800' : 'text-red-700'
                    "
                >
                    {{
                        report.healthy
                            ? "بررسی‌های پایه موفق است"
                            : "موارد نیازمند اصلاح وجود دارد"
                    }}
                </h2>
                <p class="mt-3 text-sm text-slate-500">
                    {{ time(report.observed_at) }} · PHP {{ report.php }}
                </p>
                <p class="mt-3 text-sm leading-7 text-slate-600">
                    این گزارش جای آزمون واقعی تلفن، فکس، ایمیل، چاپ یا بازیابی
                    Backup را نمی‌گیرد. هشدارهای اجرای زمان‌بندی و صف را نیز
                    بررسی کنید.
                </p>
                <a
                    :href="route('system.health', { format: 'json' })"
                    class="mt-4 inline-flex min-h-11 items-center text-sm text-indigo-700"
                    >مشاهدهٔ گزارش JSON برای پشتیبانی</a
                >
            </section>
            <section
                aria-label="بررسی‌های فنی"
                class="grid gap-4 md:grid-cols-2"
            >
                <article
                    v-for="check in report.checks"
                    :key="check.key"
                    class="rounded-2xl border bg-white p-5"
                >
                    <div class="flex justify-between gap-3">
                        <h2 class="font-bold">{{ check.label }}</h2>
                        <span
                            class="shrink-0 rounded-full px-3 py-1 text-xs"
                            :class="
                                check.status === 'ok'
                                    ? 'bg-emerald-50 text-emerald-800'
                                    : check.status === 'warning'
                                      ? 'bg-amber-50 text-amber-800'
                                      : 'bg-red-50 text-red-700'
                            "
                            >{{
                                check.status === "ok"
                                    ? "آماده"
                                    : check.status === "warning"
                                      ? "نیازمند بررسی"
                                      : "نیازمند اصلاح"
                            }}</span
                        >
                    </div>
                    <p class="mt-3 text-sm leading-7 text-slate-500">
                        {{ check.action }}
                    </p>
                </article>
            </section>
            <section class="rounded-2xl border bg-white p-6">
                <h2 class="mb-4 font-bold">پردازش پس‌زمینه</h2>
                <article
                    v-for="(row, key) in report.runtime"
                    :key="key"
                    class="border-b py-4 last:border-0"
                >
                    <h3 class="font-semibold">
                        {{ key === "scheduler" ? "زمان‌بندی" : "پردازش صف" }}
                    </h3>
                    <p class="mt-2 text-sm">
                        آخرین حضور: {{ time(row.last_seen_at) }}
                    </p>
                    <p
                        v-if="row.last_failure"
                        class="mt-2 text-sm text-amber-800"
                    >
                        خطایی در {{ time(row.last_failure.at) }} ثبت شده است؛
                        گزارش عملیاتی را بررسی کنید.
                    </p>
                </article>
            </section>
        </main></AuthenticatedLayout
    >
</template>
