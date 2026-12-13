<script setup lang="ts">
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
defineProps<{ title: string; subtitle?: string }>();
const page = usePage<import("@/types").PageProps>();
const tabs = [
    { name: "intelligence.index", label: "گزارش‌های عملیاتی" },
    { name: "intelligence.sla", label: "مهلت پاسخ و ارجاع تأخیر" },
    { name: "intelligence.rules", label: "قواعد خودکارسازی" },
    ...(page.props.auth.abilities?.settings_manage
        ? [
              { name: "intelligence.integrations", label: "اتصال‌های بیرونی" },
              { name: "intelligence.identity", label: "ورود یکپارچه" },
          ]
        : []),
];
const active = (name: string) =>
    page.url.split("?")[0] ===
    new URL(route(name), "http://localhost").pathname;
</script>
<template>
    <Head :title="title" /><AuthenticatedLayout
        ><template #header
            ><div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="mb-2 text-xs font-semibold text-indigo-600">
                        گزارش و خودکارسازی
                    </p>
                    <h1 class="text-xl font-bold text-slate-900">
                        {{ title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="mt-2 max-w-3xl text-sm leading-7 text-slate-500"
                    >
                        {{ subtitle }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <slot name="actions" />
                </div></div
        ></template>
        <main class="intelligence-space mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <nav
                aria-label="گزارش و خودکارسازی"
                class="flex flex-wrap gap-2 rounded-2xl border bg-white p-2"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.name"
                    :href="route(tab.name)"
                    :aria-current="active(tab.name) ? 'page' : undefined"
                    class="rounded-xl px-4 py-3 text-sm"
                    :class="
                        active(tab.name)
                            ? 'bg-indigo-50 text-indigo-800'
                            : 'text-slate-600 hover:bg-slate-50'
                    "
                    >{{ tab.label }}</Link
                >
            </nav>
            <slot /></main
    ></AuthenticatedLayout>
</template>
<style scoped>
.intelligence-space :deep(input),
.intelligence-space :deep(select),
.intelligence-space :deep(textarea) {
    max-width: 100%;
    border-radius: 0.75rem;
    border-color: #cbd5e1;
}
.intelligence-space :deep(button:focus-visible),
.intelligence-space :deep(a:focus-visible) {
    outline: 3px solid #4f46e5;
    outline-offset: 3px;
}
.intelligence-space :deep(button:disabled) {
    opacity: 0.5;
    cursor: wait;
}
</style>
