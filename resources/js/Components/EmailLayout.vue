<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
defineProps<{ title: string; description?: string }>();
</script>
<template>
    <Head :title="title" /><AuthenticatedLayout
        ><template #header
            ><div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold text-indigo-600">
                        ارتباطات سازمانی
                    </p>
                    <h1 class="mt-1 text-xl font-bold text-slate-900">
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="mt-2 text-sm leading-6 text-slate-500"
                    >
                        {{ description }}
                    </p>
                </div>
                <nav aria-label="بخش‌های ایمیل" class="module-tabs">
                    <Link
                        :href="route('email.index')"
                        :aria-current="route().current('email.settings') ? undefined : 'page'"
                        class="module-tab"
                        :class="
                            route().current('email.settings')
                                ? 'text-slate-600 hover:bg-slate-100'
                                : 'bg-indigo-50 text-indigo-700'
                        "
                        >صندوق ایمیل</Link
                    ><Link
                        :href="route('email.settings')"
                        :aria-current="route().current('email.settings') ? 'page' : undefined"
                        class="module-tab"
                        :class="
                            route().current('email.settings')
                                ? 'bg-indigo-50 text-indigo-700'
                                : 'text-slate-600 hover:bg-slate-100'
                        "
                        >تنظیمات و دسترسی</Link
                    >
                </nav>
            </div></template
        >
        <main class="mx-auto w-full min-w-0 max-w-7xl space-y-6 p-4 sm:p-6" dir="rtl">
            <slot /></main
    ></AuthenticatedLayout>
</template>
