<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Button } from '@/Components/ui/button';
import Modal from '@/Components/Modal.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ bot: { enabled: boolean; username: string | null; api_id: number | null; has_api_hash: boolean;
    proxy_host: string; proxy_port: number; has_proxy_secret: boolean; lastPollAt: string | null; lastError: string | null;
    missingExtensions: string[] } }>();
const form = useForm({ bot_token: '', enabled: props.bot.enabled, api_id: props.bot.api_id ?? '', api_hash: '',
    proxy_host: props.bot.proxy_host, proxy_port: props.bot.proxy_port, proxy_secret: '' });
const save = () => form.put(route('telegram.settings.update'), { preserveScroll: true, preserveState: true,
    onSuccess: () => form.reset('bot_token', 'api_hash', 'proxy_secret') });
const confirmDelete = ref(false);
const deleting = ref(false);
const deleteError = ref('');
const deleteBot = () => {
    if (deleting.value) return;
    deleting.value = true;
    deleteError.value = '';
    router.delete(route('telegram.settings.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(form, { bot_token: '', enabled: false, api_id: '', api_hash: '', proxy_host: '', proxy_port: 443, proxy_secret: '' });
            form.clearErrors();
            confirmDelete.value = false;
        },
        onError: (errors) => { deleteError.value = errors.delete_bot ?? 'حذف تنظیمات ممکن نشد. دوباره تلاش کنید.'; },
        onFinish: () => { deleting.value = false; },
    });
};
const fieldLabels: Record<string, string> = { bot_token: 'توکن ربات', api_id: 'شناسه API', api_hash: 'API Hash',
    proxy_host: 'سرور پروکسی', proxy_port: 'پورت پروکسی', proxy_secret: 'Secret پروکسی' };
</script>

<template>
    <Head title="تنظیمات اتصال تلگرام" />
    <AuthenticatedLayout>
        <div dir="rtl" class="min-h-screen bg-slate-50 px-4 py-8 sm:px-6">
            <section class="mx-auto max-w-3xl space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <header>
                    <p class="text-xs font-semibold text-teal-700">تنظیمات سامانه</p>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">اتصال تلگرام</h1>
                    <p class="mt-2 text-sm leading-7 text-slate-600">ربات سازمان و اتصال MTProto را برای ارسال اعلان‌ها تنظیم کنید.</p>
                    <p class="mt-1 text-xs text-slate-500">نسخه عیب‌یابی اتصال <span dir="ltr">TG2</span></p>
                </header>
                <form class="space-y-5" @submit.prevent="save">
                    <p v-if="bot.missingExtensions.length" role="alert" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">افزونه‌های PHP موردنیاز روی این محیط فعال نیستند. <span dir="ltr">{{ bot.missingExtensions.join(', ') }}</span></p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-semibold">توکن ربات
                            <input v-model="form.bot_token" type="password" autocomplete="new-password" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                        <label class="text-sm font-semibold">شناسه API
                            <input v-model="form.api_id" inputmode="numeric" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                        <label class="text-sm font-semibold">API Hash
                            <input v-model="form.api_hash" type="password" autocomplete="new-password" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                    </div>
                    <p class="text-xs leading-6 text-slate-600">توکن را از BotFather و مشخصات API را از my.telegram.org دریافت کنید. برای حفظ اطلاعات محرمانه فعلی، فیلدهای آن‌ها را خالی بگذارید.</p>
                    <fieldset class="space-y-3 rounded-2xl border border-slate-200 p-4">
                        <legend class="px-2 text-sm font-bold">پروکسی MTProto</legend>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="text-sm">آدرس سرور پروکسی
                                <input v-model="form.proxy_host" dir="ltr" autocomplete="off" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                            </label>
                            <label class="text-sm">پورت
                                <input v-model="form.proxy_port" type="number" min="1" max="65535" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                            </label>
                            <label class="text-sm">Secret پروکسی
                                <input v-model="form.proxy_secret" type="password" autocomplete="new-password" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                            </label>
                        </div>
                        <p class="text-xs leading-6 text-slate-600">در لینک پروکسی تلگرام، مقدار بعد از <b dir="ltr">secret=</b> را بدون تغییر حروف وارد کنید. قالب Base64 و هگزادسیمال پذیرفته می‌شود.</p>
                        <p class="text-xs leading-6 text-slate-600">برای اتصال مستقیم، آدرس پروکسی را خالی کنید. با خالی گذاشتن Secret، مقدار قبلی حفظ می‌شود.</p>
                    </fieldset>
                    <p v-for="(error, field) in form.errors" :key="field" role="alert" class="text-sm text-red-700">{{ fieldLabels[String(field)] ?? field }} · {{ error }}</p>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.enabled" type="checkbox" class="accent-teal-700" /> فعال‌سازی اتصال تلگرام</label>
                    <p v-if="bot.username" class="text-sm text-slate-600">ربات فعلی <b dir="ltr">@{{ bot.username }}</b></p>
                    <p v-if="bot.lastError" role="status" class="text-sm text-amber-700">آخرین بررسی اتصال ناموفق بود. مشخصات پروکسی و دسترسی شبکه سرور را بررسی کنید.</p>
                    <div class="flex flex-wrap gap-3">
                        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره تنظیمات تلگرام' }}</Button>
                        <Button v-if="bot.username" type="button" variant="destructive" :disabled="form.processing" @click="deleteError = ''; confirmDelete = true">حذف تنظیمات ربات</Button>
                    </div>
                </form>
            </section>
            <Modal :show="confirmDelete" max-width="lg" :closeable="!deleting" @close="confirmDelete = false">
                <div class="space-y-4 p-6" dir="rtl">
                    <h2 class="text-lg font-bold text-slate-900">حذف تنظیمات ربات تلگرام</h2>
                    <p class="text-sm leading-7 text-slate-600">توکن، مشخصات اتصال و پیوند حساب کاربران حذف می‌شوند. برای دریافت پیام، کاربران باید پس از ثبت ربات دوباره متصل شوند. سابقه اعلان‌ها حفظ می‌شود.</p>
                    <p v-if="deleteError" role="alert" class="text-sm text-red-700">{{ deleteError }}</p>
                    <div class="flex gap-3">
                        <Button type="button" variant="destructive" :disabled="deleting" @click="deleteBot">{{ deleting ? 'در حال حذف…' : 'تأیید حذف' }}</Button>
                        <Button type="button" variant="outline" :disabled="deleting" @click="confirmDelete = false">انصراف</Button>
                    </div>
                </div>
            </Modal>
        </div>
    </AuthenticatedLayout>
</template>
