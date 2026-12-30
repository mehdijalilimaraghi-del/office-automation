<script setup lang="ts">
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import type { PageProps } from "@/types";
defineProps<{ title: string; subtitle?: string; active?: string }>();
const page = usePage<PageProps>();
const abilities = page.props.auth.abilities;
const tabs = [
    { key: "attendance", label: "ساعت کاری" },
    { key: "salary", label: "مدیریت دستمزد" },
    { key: "slips", label: "فیش حقوقی" },
    { key: "transactions", label: "تراکنش‌ها" },
];
</script>
<template>
    <Head :title="title" />
    <AuthenticatedLayout>
        <template #header>
            <div>
                <p class="mb-2 text-xs font-semibold text-indigo-600">مالی / حقوق و دستمزد</p>
                <h1 class="text-xl font-bold text-slate-900">{{ title }}</h1>
                <p v-if="subtitle" class="mt-2 text-sm leading-7 text-slate-500">{{ subtitle }}</p>
            </div>
        </template>
        <main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <nav aria-label="بخش‌های حقوق و دستمزد" class="module-tabs">
                <template v-if="abilities?.payroll_staff">
                    <Link v-for="tab in tabs" :key="tab.key" :href="route('payroll.index', { mode: tab.key })"
                        class="module-tab" :aria-current="active === tab.key ? 'page' : undefined">{{ tab.label }}</Link>
                </template>
                <Link v-if="abilities?.payroll_staff" :href="route('payroll.print.center')" class="module-tab" :aria-current="active === 'print' ? 'page' : undefined">مرکز چاپ فیش</Link>
                <Link v-if="abilities?.payroll_import_users" :href="route('payroll.links')" class="module-tab" :aria-current="active === 'links' ? 'page' : undefined">ورود کارکنان به کاربران</Link>
                <Link :href="route('payroll.mine')" class="module-tab" :aria-current="active === 'mine' ? 'page' : undefined">فیش‌های من</Link>
                <Link v-if="abilities?.payroll_settings" :href="route('payroll.settings')" class="module-tab" :aria-current="active === 'settings' ? 'page' : undefined">تنظیمات مالی</Link>
            </nav>
            <slot />
        </main>
    </AuthenticatedLayout>
</template>
