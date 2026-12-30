<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Button } from '@/Components/ui/button';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ bot: { enabled: boolean; username: string | null; lastPollAt: string | null; lastError: string | null } }>();
const form = useForm({ bot_token: '', enabled: props.bot.enabled });
const pollTime = computed(() => props.bot.lastPollAt ? new Intl.DateTimeFormat('fa-IR', {
    dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Tehran',
}).format(new Date(props.bot.lastPollAt)) : null);
const save = () => form.put(route('bale.settings.update'), { preserveScroll: true, onFinish: () => form.reset('bot_token') });
</script>

<template>
    <Head title="تنظیمات اتصال بله" />
    <AuthenticatedLayout>
        <div dir="rtl" class="min-h-screen bg-slate-50 px-4 py-8 sm:px-6">
            <section class="mx-auto max-w-3xl space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <header>
                    <p class="text-xs font-semibold text-teal-700">تنظیمات سامانه</p>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">اتصال بله</h1>
                    <p class="mt-2 text-sm leading-7 text-slate-600">ربات اختصاصی سازمان را برای ارسال اعلان، یادآوری و اطلاع‌رسانی تماس‌ها متصل کنید.</p>
                </header>
                <form class="space-y-4" @submit.prevent="save">
                    <label class="block text-sm font-semibold text-slate-700">توکن ربات بله
                        <input v-model="form.bot_token" name="bot_token" type="password" autocomplete="new-password" :spellcheck="false" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus-visible:outline-2 focus-visible:outline-teal-700" />
                    </label>
                    <p class="text-xs leading-6 text-slate-600">توکن را از BotFather بله دریافت کنید. برای حفظ توکن فعلی، فیلد را خالی بگذارید. ربات باید اختصاصی و بدون وب‌هوک فعال باشد.</p>
                    <p v-if="form.errors.bot_token" role="alert" class="text-sm text-red-700">{{ form.errors.bot_token }}</p>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.enabled" type="checkbox" class="accent-teal-700" /> فعال‌سازی اتصال بله</label>
                    <div class="space-y-1 rounded-xl bg-slate-50 p-4 text-sm text-slate-600" role="status" aria-live="polite">
                        <p v-if="bot.username">ربات فعلی <b dir="ltr" translate="no">@{{ bot.username }}</b></p>
                        <p v-if="bot.enabled">آخرین بررسی موفق {{ pollTime ?? 'هنوز انجام نشده است' }}</p>
                        <p v-if="bot.lastError" class="text-amber-700">دریافت پیام ناموفق است. اتصال اینترنت و وضعیت وب‌هوک ربات را بررسی کنید.</p>
                    </div>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره تنظیمات بله' }}</Button>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
