<script setup lang="ts">
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
defineProps<{ title: string; subtitle?: string }>();
const page = usePage();
function active(name: string) {
    const path = page.url.split("?")[0];
    return (
        (name === "planning.index" && path.startsWith("/planning/meetings")) ||
        path === new URL(route(name), "http://localhost").pathname
    );
}
const tabs = [
    { name: "planning.workspace", label: "کارهای من" },
    { name: "planning.index", label: "جلسات و تقویم" },
    { name: "planning.task-planning", label: "برنامه‌ریزی دستورکارها" },
    { name: "planning.search", label: "جست‌وجوی سراسری" },
];
</script>
<template>
    <Head :title="title" /><AuthenticatedLayout
        ><template #header
            ><div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="mb-2 text-xs font-semibold text-indigo-600">
                        همکاری و برنامه‌ریزی
                    </p>
                    <h1 class="break-words text-xl font-bold text-slate-900">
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
        <div class="planning-space mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <nav
                aria-label="برنامه‌ریزی"
                class="flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.name"
                    :href="route(tab.name)"
                    :aria-current="active(tab.name) ? 'page' : undefined"
                    class="rounded-xl px-4 py-3 text-sm font-medium"
                    :class="
                        active(tab.name)
                            ? 'bg-indigo-50 text-indigo-800'
                            : 'text-slate-600 hover:bg-slate-50'
                    "
                    >{{ tab.label }}</Link
                >
            </nav>
            <slot /></div
    ></AuthenticatedLayout>
</template>
<style scoped>
.planning-space :deep(button:focus-visible),
.planning-space :deep(a:focus-visible) {
    outline: 3px solid #4f46e5;
    outline-offset: 3px;
}
</style>
