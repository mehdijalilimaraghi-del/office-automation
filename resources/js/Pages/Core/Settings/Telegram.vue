<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Button } from '@/Components/ui/button';
import Modal from '@/Components/Modal.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { ref, watch } from 'vue';

const props = defineProps<{ bot: { enabled: boolean; has_token: boolean; username: string | null; api_id: number | null; has_api_hash: boolean;
    mozilla_ready: boolean; mozilla_linked: boolean; mozilla_feedback: string | null;
    proxy_type: 'mtproto' | 'firefox' | 'mozilla'; local_port: number; use_proxy: boolean; proxy_host: string; proxy_port: number; has_proxy_secret: boolean; lastPollAt: string | null; lastError: string | null;
    missingExtensions: string[] } }>();
const form = useForm({ bot_token: '', enabled: props.bot.enabled, api_id: props.bot.api_id ?? '', api_hash: '',
    proxy_type: props.bot.mozilla_feedback ? 'mozilla' : props.bot.proxy_type, local_port: props.bot.local_port, use_proxy: !!props.bot.mozilla_feedback || props.bot.use_proxy, proxy_host: props.bot.proxy_host, proxy_port: props.bot.proxy_port, proxy_secret: '' });
const testingProxy = ref(false);
const proxyFeedback = ref('');
const proxyValid = ref(false);
let draftRevision = 0;
watch(() => [form.bot_token, form.use_proxy, form.proxy_type, form.local_port, form.api_id, form.api_hash, form.proxy_host, form.proxy_port, form.proxy_secret], () => {
    draftRevision++;
    proxyFeedback.value = '';
});
const testProxy = async () => {
    if (testingProxy.value) return;
    const revision = draftRevision;
    testingProxy.value = true;
    proxyFeedback.value = '';
    try {
        const { data } = await axios.post<{ ok: boolean; message: string; reference?: string }>(route('telegram.settings.test-proxy'), form.data());
        if (revision === draftRevision) {
            proxyValid.value = data.ok;
            proxyFeedback.value = data.message + (data.reference ? ` (${data.reference})` : '');
        }
    } catch (error) {
        if (revision === draftRevision) {
            proxyValid.value = false;
            const errors = axios.isAxiosError<{ errors?: Record<string, string[]> }>(error) ? error.response?.data?.errors : undefined;
            proxyFeedback.value = errors ? Object.values(errors).flat().join(' ') : 'آزمون پروکسی ممکن نشد. دوباره تلاش کنید.';
        }
    } finally { testingProxy.value = false; }
};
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
            Object.assign(form, { bot_token: '', enabled: false, proxy_type: 'mtproto', local_port: 1080, api_id: '', api_hash: '', use_proxy: false, proxy_host: '', proxy_port: 443, proxy_secret: '' });
            form.clearErrors();
            confirmDelete.value = false;
        },
        onError: (errors) => { deleteError.value = errors.delete_bot ?? 'حذف تنظیمات ممکن نشد. دوباره تلاش کنید.'; },
        onFinish: () => { deleting.value = false; },
    });
};
const fieldLabels: Record<string, string> = { bot_token: 'توکن ربات', api_id: 'شناسه API', api_hash: 'API Hash',
    proxy_type: 'نوع اتصال', local_port: 'پورت محلی', proxy_host: 'سرور پروکسی', proxy_port: 'پورت پروکسی', proxy_secret: 'Secret پروکسی' };
</script>

<template>
    <Head title="تنظیمات اتصال تلگرام" />
    <AuthenticatedLayout>
        <div dir="rtl" class="min-h-screen bg-slate-50 px-4 py-8 sm:px-6">
            <section class="mx-auto max-w-3xl space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <header>
                    <p class="text-xs font-semibold text-teal-700">تنظیمات سامانه</p>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">اتصال تلگرام</h1>
                    <p class="mt-2 text-sm leading-7 text-slate-600">ابتدا توکن ربات را ثبت کنید. در صورت نیاز، مسیر پروکسی را جداگانه آزمایش و فعال کنید.</p>
                </header>
                <form class="space-y-5" @submit.prevent="save">
                    <div class="grid gap-4">
                        <label class="text-sm font-semibold">توکن ربات
                            <input v-model="form.bot_token" type="password" autocomplete="new-password" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                        <Button v-if="form.bot_token" type="button" variant="outline" class="justify-self-start" @click="form.bot_token = ''">پاک کردن توکن واردشده</Button>
                    </div>
                    <p class="text-xs leading-6 text-slate-600">توکن را از BotFather دریافت کنید. {{ bot.has_token ? 'توکن ذخیره شده است؛ برای حفظ آن، فیلد را خالی بگذارید.' : 'هنوز توکنی ذخیره نشده است.' }} اتصال مستقیم از HTTPS استفاده می‌کند و به fileinfo نیاز ندارد.</p>
                    <fieldset class="space-y-3 rounded-2xl border border-slate-200 p-4">
                        <legend class="px-2 text-sm font-bold">مسیر اتصال تلگرام</legend>
                        <label class="flex items-center gap-2 text-sm font-semibold"><input v-model="form.use_proxy" type="checkbox" class="accent-teal-700" /> استفاده از پروکسی</label>
                        <p v-if="!form.use_proxy" class="text-xs leading-6 text-slate-600">مسیر فعلی فرم اتصال مستقیم است. برای اعمال آن، تنظیمات را ذخیره کنید.</p>
                        <template v-if="form.use_proxy">
                        <fieldset class="flex flex-wrap gap-4 text-sm">
                            <legend class="mb-3 font-semibold">نوع اتصال</legend>
                            <label><input type="radio" v-model="form.proxy_type" value="mtproto" /> پروکسی تلگرام (MTProto)</label>
                            <label><input type="radio" v-model="form.proxy_type" value="firefox" /> SOCKS5 محلی</label>
                            <label><input type="radio" v-model="form.proxy_type" value="mozilla" /> فایرفاکس داخلی (PHP)</label>
                        </fieldset>
                        <div v-if="form.proxy_type === 'mozilla'" class="space-y-3 rounded-xl bg-slate-50 p-4 text-sm leading-7">
                            <p>فقط ارتباط ربات تلگرام از این مسیر انجام می‌شود. پس از تأیید اولیه نیازی به باز بودن مرورگر نیست.</p>
                            <p v-if="bot.mozilla_feedback" role="status">{{ bot.mozilla_feedback }}</p>
                            <p v-if="!bot.mozilla_ready" class="text-amber-900">اتصال آماده نیست. شناسه و کلید برنامهٔ دارای مجوز VPN موزیلا و آدرس بازگشت باید روی سرور تنظیم شوند. حساب عادی فایرفاکس به‌تنهایی کافی نیست.</p>
                            <template v-else>
                                <p>{{ bot.mozilla_linked ? 'مجوز تمدید ذخیره شده است.' : 'مجوزی ذخیره نشده است.' }} ورود به موزیلا شما را از این صفحه خارج می‌کند و تغییرات ذخیره‌نشده از بین می‌روند.</p>
                                <Button type="button" variant="outline" @click="router.post(route('telegram.mozilla.start'))">{{ bot.mozilla_linked ? 'تمدید اتصال موزیلا' : 'ورود به موزیلا' }}</Button>
                            </template>
                            <Button v-if="bot.mozilla_linked" type="button" variant="outline" @click="router.delete(route('telegram.mozilla.forget'))">حذف مجوز از سامانه</Button>
                        </div>
                        <div v-else-if="form.proxy_type === 'firefox'" class="space-y-3 rounded-xl bg-slate-50 p-4 text-sm leading-7">
                            <p>روی کامپیوتر اجرای اتوماسیون، ابزار غیررسمی ffvpn یا یک پروکسی SOCKS5 را روی <bdi dir="ltr">127.0.0.1</bdi> اجرا کنید. اطلاعات حساب فایرفاکس را در اتوماسیون وارد نکنید. با توقف پروکسی، ارتباط تلگرام متوقف می‌شود.</p>
                            <label class="block font-semibold">پورت محلی<input v-model="form.local_port" type="number" required min="1024" max="65535" dir="ltr" class="mt-2 block w-full max-w-48 rounded-xl border-slate-300" /></label>
                        </div>
                        <template v-else>
                        <p v-if="bot.missingExtensions.length" role="alert" class="rounded-xl bg-amber-50 p-3 text-sm leading-6 text-amber-900">افزونه‌های PHP موردنیاز پروکسی فعال نیستند. <span dir="ltr">{{ bot.missingExtensions.join(', ') }}</span> آن‌ها را در فایل php.ini مورد استفاده وب فعال کنید و استخر برنامه IIS یا پردازش PHP را بازراه‌اندازی کنید.</p>
                        <div class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-semibold">شناسه API
                            <input v-model="form.api_id" inputmode="numeric" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                        <label class="text-sm font-semibold">API Hash
                            <input v-model="form.api_hash" type="password" autocomplete="new-password" dir="ltr" class="mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2" />
                        </label>
                        </div>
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
                        <p class="text-xs leading-6 text-slate-600">مشخصات API را از my.telegram.org دریافت کنید. با خالی گذاشتن فیلدهای محرمانه، مقدار ذخیره‌شده حفظ می‌شود. آزمون، اتصال ربات از مسیر پروکسی را بررسی می‌کند و تنظیمات را ذخیره نمی‌کند.</p>
                        </template>
                        <Button type="button" variant="outline" :disabled="testingProxy || form.processing" @click="testProxy">{{ testingProxy ? 'در حال آزمون…' : 'تست پروکسی' }}</Button>
                        <p v-if="proxyFeedback" role="status" class="text-sm" :class="proxyValid ? 'text-emerald-700' : 'text-red-700'">{{ proxyFeedback }}</p>
                        </template>
                    </fieldset>
                    <p v-for="(error, field) in form.errors" :key="field" role="alert" class="text-sm text-red-700">{{ fieldLabels[String(field)] ?? field }} · {{ error }}</p>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.enabled" type="checkbox" class="accent-teal-700" /> فعال‌سازی اتصال تلگرام</label>
                    <p v-if="bot.username" class="text-sm text-slate-600">ربات فعلی <b dir="ltr">@{{ bot.username }}</b></p>
                    <p v-if="bot.lastError" role="status" class="text-sm text-amber-700">آخرین بررسی اتصال ناموفق بود. مسیر اتصال انتخاب‌شده و دسترسی شبکه سرور را بررسی کنید.</p>
                    <div class="flex flex-wrap gap-3">
                        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره تنظیمات تلگرام' }}</Button>
                        <Button type="button" variant="destructive" :disabled="form.processing || !bot.has_token" @click="deleteError = ''; confirmDelete = true">حذف توکن ذخیره‌شده</Button>
                    </div>
                </form>
            </section>
            <Modal :show="confirmDelete" max-width="lg" :closeable="!deleting" @close="confirmDelete = false">
                <div class="space-y-4 p-6" dir="rtl">
                    <h2 class="text-lg font-bold text-slate-900">حذف توکن ربات تلگرام</h2>
                    <p class="text-sm leading-7 text-slate-600">توکن، تنظیمات اتصال و پیوند حساب کاربران حذف می‌شوند. برای دریافت پیام، کاربران باید پس از ثبت ربات دوباره متصل شوند. سابقه اعلان‌ها حفظ می‌شود.</p>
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
