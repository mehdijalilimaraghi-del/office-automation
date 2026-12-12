<script setup lang="ts">
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
defineProps<{ title: string; subtitle?: string }>();
const page = usePage();
const active = (name: string) =>
    page.url.split("?")[0] ===
    new URL(route(name), "http://localhost").pathname;
const tabs = [
    { name: "operations.chat.index", label: "گفت‌وگوی داخلی" },
    { name: "operations.assets.index", label: "دارایی‌های من" },
    { name: "operations.index", label: "نمای کلی" },
    { name: "operations.requests.index", label: "درخواست‌ها" },
    { name: "operations.hr.me", label: "پروندهٔ من" },
];
</script>
<template>
    <Head :title="title" /><AuthenticatedLayout
        ><template #header
            ><div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="mb-2 text-xs font-semibold text-indigo-600">
                        منابع و عملیات سازمان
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
                <div class="flex flex-wrap gap-2">
                    <slot name="actions" />
                </div></div
        ></template>
        <main class="operations-space mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <nav
                aria-label="منابع و عملیات"
                class="flex flex-wrap gap-2 rounded-2xl border bg-white p-2"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.name"
                    :href="route(tab.name)"
                    :aria-current="active(tab.name) ? 'page' : undefined"
                    class="rounded-xl px-4 py-3 text-sm text-slate-700 hover:bg-indigo-50 aria-[current=page]:bg-indigo-50 aria-[current=page]:text-indigo-800"
                    >{{ tab.label }}</Link
                >
            </nav>
            <slot /></main
    ></AuthenticatedLayout>
</template>
<style scoped>
.operations-space :deep(button:focus-visible),
.operations-space :deep(a:focus-visible) {
    outline: 3px solid #4f46e5;
    outline-offset: 3px;
}
.operations-space :deep(input),
.operations-space :deep(select),
.operations-space :deep(textarea) {
    max-width: 100%;
    border-radius: 0.75rem;
    border-color: #cbd5e1;
}
.operations-space :deep(button:disabled) {
    opacity: 0.5;
    cursor: wait;
}
</style>
