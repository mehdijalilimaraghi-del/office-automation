<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import { FileUp, Send, RefreshCw } from '@lucide/vue';
type Job = { id: number; subject: string; destination_number: string; destination_extension: string | null; extension_wait_seconds: number; status: string; created_at: string; fax_id: number | null; can_control: boolean; attempt_number: number };
const props = defineProps<{ jobs: { data: Job[]; total: number; prev_page_url: string | null; next_page_url: string | null; current_page: number; last_page: number }; devices: { id: number; name: string }[]; timeZone: string }>();
const form = useForm({ subject: '', destination_number: '', destination_extension: '', extension_wait_seconds: 5, device_id: props.devices.length === 1 ? props.devices[0].id : null as number | null, document: null as File | null });
const preview = ref('');
const previewKind = computed(() => /\.pdf$/i.test(form.document?.name ?? '') ? 'pdf' : /\.(png|jpe?g|bmp)$/i.test(form.document?.name ?? '') ? 'image' : '');
watch(() => form.document, file => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = file ? URL.createObjectURL(file) : ''; });
onBeforeUnmount(() => { if (preview.value) URL.revokeObjectURL(preview.value); });
const date = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { dateStyle: 'short', timeStyle: 'short', timeZone: props.timeZone });
const labels: Record<string, string> = { queued: 'در صف', preparing: 'آماده‌سازی فایل', sending: 'در حال ارسال', succeeded: 'ارسال کامل', failed: 'ناموفق', cancelled: 'لغوشده', needs_review: 'نتیجه نیازمند بررسی', reviewed: 'بررسی پایان یافت؛ نتیجه قطعی موجود نیست' };
function resolve(job: Job): void { if (window.confirm('دریافت مدرک را با مقصد بررسی کرده‌اید؟ این کار درخواست را می‌بندد و هیچ ارسال مجددی انجام نمی‌دهد.')) router.post(route('telephony.faxes.dispatch.resolve', job.id), { reviewed: true }, { preserveScroll: true }); }
function retry(job: Job): void { if (window.confirm('مقصد و وضعیت دریافت را بررسی کرده‌اید؟ یک نوبت تازه با همان فایل و شماره ثبت می‌شود.')) router.post(route('telephony.faxes.dispatch.retry', job.id), { confirmed: true }, { preserveScroll: true }); }
function submit(): void { form.post(route('telephony.faxes.dispatch.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset('subject', 'destination_number', 'document') }); }
</script>
<template>
<Head title="ارسال فکس" />
<AuthenticatedLayout><template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
<main dir="rtl" class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6"><TelephonyNav active="fax" />
    <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-6"><div><h2 class="text-lg font-bold">ارسال فکس دبیرخانه</h2><p class="mt-2 text-sm leading-7 text-slate-600">فایل را انتخاب کنید؛ ارسال پس از آزاد شدن خط انجام می‌شود.</p></div><Link :href="route('telephony.faxes.index')" class="min-h-11 rounded-xl border px-4 py-3 text-sm font-semibold">صندوق فکس‌ها</Link></header>
    <div class="grid items-start gap-6 xl:grid-cols-[23rem_minmax(0,1fr)]">
        <form class="space-y-5 rounded-2xl border bg-white p-6" @submit.prevent="submit">
            <h3 class="flex items-center gap-2 font-bold"><FileUp class="size-5 text-indigo-700" />درخواست ارسال جدید</h3>
            <label class="block text-sm font-semibold">عنوان مدرک<input v-model="form.subject" required maxlength="150" class="mt-2 w-full rounded-xl border-slate-300" /><span v-if="form.errors.subject" class="mt-2 block text-xs text-red-700">{{ form.errors.subject }}</span></label>
            <label class="block text-sm font-semibold">شماره فکس مقصد<input v-model="form.destination_number" required inputmode="tel" dir="ltr" pattern="[0-9]{3,20}" class="mt-2 w-full rounded-xl border-slate-300 text-left" /><span class="mt-2 block text-xs font-normal leading-6 text-slate-500">شماره کامل با کد شهر، بدون پیش‌شمارهٔ تماس داخلی؛ با ارقام انگلیسی.</span><span v-if="form.errors.destination_number" class="block text-xs text-red-700">{{ form.errors.destination_number }}</span></label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-semibold">داخلی فکس مقصد (اختیاری)<input v-model="form.destination_extension" dir="ltr" maxlength="20" pattern="[0-9*#]{1,20}" placeholder="105#" class="mt-2 w-full rounded-xl border-slate-300 text-left" /><span v-if="form.errors.destination_extension" class="block text-xs text-red-700">{{ form.errors.destination_extension }}</span></label>
                <label v-if="form.destination_extension" class="block text-sm font-semibold">انتظار پیش از گرفتن داخلی (ثانیه)<PersianNumberInput v-model="form.extension_wait_seconds" :min="1" :max="60" class="mt-2 w-full rounded-xl border-slate-300" /><span v-if="form.errors.extension_wait_seconds" class="block text-xs text-red-700">{{ form.errors.extension_wait_seconds }}</span></label>
                <p class="text-xs leading-6 text-slate-500 sm:col-span-2">برای مقصد دارای راهنمای صوتی، کلیدهای داخلی و زمان انتظار پس از شماره‌گیری اصلی را وارد کنید؛ در صورت نیاز # را انتهای داخلی بنویسید. انتقال توسط اپراتور انسانی پشتیبانی نمی‌شود.</p>
            </div>
            <label class="block text-sm font-semibold">خط ارسال<select v-model="form.device_id" required class="mt-2 w-full rounded-xl border-slate-300"><option :value="null" disabled>انتخاب کامپیوتر متصل</option><option v-for="device in devices" :key="device.id" :value="device.id">{{ device.name }}</option></select><span v-if="form.errors.device_id" class="mt-2 block text-xs text-red-700">{{ form.errors.device_id }}</span></label>
            <label class="block text-sm font-semibold">فایل مدرک<input type="file" required accept=".pdf,.tif,.tiff,.png,.jpg,.jpeg,.bmp" class="mt-2 block w-full rounded-xl border p-3 text-xs" @change="form.document = ($event.target as HTMLInputElement).files?.[0] ?? null" /><span class="mt-2 block text-xs font-normal leading-6 text-slate-500">PDF یا تصویر، حداکثر ۲۰ مگابایت؛ تا ۱۰۰ صفحه.</span><span v-if="form.errors.document" class="block text-xs text-red-700">{{ form.errors.document }}</span></label>
            <section v-if="preview" class="space-y-3 rounded-xl border bg-slate-50 p-3"><h4 class="text-sm font-semibold">فایل انتخاب‌شده پیش از ارسال</h4><img v-if="previewKind === 'image'" :src="preview" alt="پیش‌نمایش مدرک انتخاب‌شده" class="max-h-64 w-full object-contain" /><iframe v-else-if="previewKind === 'pdf'" :src="preview" sandbox="" title="پیش‌نمایش فایل PDF انتخاب‌شده" class="h-64 w-full border-0" /><p v-else class="text-xs leading-7 text-slate-600">این قالب در مرورگر پیش‌نمایش ندارد؛ پیش از ارسال، فایل اصلی را در نمایشگر تصاویر بررسی کنید.</p><p class="break-all text-xs text-slate-500">{{ form.document?.name }}</p></section>
            <p v-if="!devices.length" class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900">ابتدا یک کامپیوتر مودم را به اتوماسیون متصل کنید.</p>
            <button :disabled="form.processing || !devices.length" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-indigo-700 px-4 text-sm font-semibold text-white disabled:opacity-50"><Send class="size-4" />{{ form.processing ? 'در حال ثبت…' : 'ثبت در صف ارسال' }}</button>
        </form>
        <section class="overflow-hidden rounded-2xl border bg-white"><header class="flex items-center justify-between border-b p-5"><h3 class="font-bold">وضعیت درخواست‌ها</h3><button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm" @click="router.reload({ only: ['jobs'] })"><RefreshCw class="size-4" />به‌روزرسانی</button></header>
            <p class="border-b bg-amber-50 p-4 text-xs leading-7 text-amber-900">اگر نتیجه نامشخص باشد، ارسال تکرار نمی‌شود. پیش از ثبت درخواست مجدد، دریافت مدرک را با مقصد بررسی کنید.</p>
            <p v-if="!jobs.data.length" class="p-12 text-center text-sm text-slate-500">هنوز درخواست ارسالی ثبت نشده است.</p>
            <ul v-else class="max-h-[65vh] divide-y overflow-y-auto"><li v-for="job in jobs.data" :key="job.id" class="space-y-3 p-5"><div class="flex flex-wrap items-center justify-between gap-3"><h4 class="font-semibold">{{ job.subject }}</h4><span class="rounded-full px-3 py-1 text-xs" :class="job.status === 'succeeded' ? 'bg-emerald-50 text-emerald-800' : ['failed', 'needs_review'].includes(job.status) ? 'bg-red-50 text-red-800' : 'bg-slate-100 text-slate-700'">{{ labels[job.status] ?? job.status }}</span></div><div class="flex flex-wrap items-center gap-4 text-xs text-slate-500"><bdi>{{ job.destination_number }}</bdi><span v-if="job.destination_extension">داخلی <bdi>{{ job.destination_extension }}</bdi></span><span>نوبت {{ new Intl.NumberFormat('fa-IR').format(job.attempt_number ?? 1) }} از ۳</span><time>{{ date.format(new Date(job.created_at)) }}</time><Link v-if="job.fax_id" :href="route('telephony.faxes.show', job.fax_id)" class="font-semibold text-indigo-700">گزارش انتقال</Link><button v-if="job.can_control && ['queued', 'preparing'].includes(job.status)" type="button" class="min-h-11 px-2 font-semibold text-red-700" @click="router.post(route('telephony.faxes.dispatch.cancel', job.id), {}, { preserveScroll: true })">لغو پیش از ارسال</button><button v-if="job.can_control && job.status === 'needs_review'" type="button" class="min-h-11 px-2 font-semibold text-red-700" @click="resolve(job)">پایان بررسی درخواست</button><button v-if="job.can_control && ['failed', 'reviewed'].includes(job.status) && job.attempt_number < 3" type="button" class="min-h-11 px-2 font-semibold text-indigo-700" @click="retry(job)">تلاش دوباره با همین فایل</button></div></li></ul>
            <nav v-if="jobs.last_page > 1" aria-label="صفحه‌های درخواست ارسال فکس" class="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm">
                <Link v-if="jobs.prev_page_url" :href="jobs.prev_page_url" preserve-scroll class="min-h-11 rounded-xl border px-4 py-3">صفحهٔ قبل</Link>
                <span>صفحهٔ {{ new Intl.NumberFormat('fa-IR').format(jobs.current_page) }} از {{ new Intl.NumberFormat('fa-IR').format(jobs.last_page) }}</span>
                <Link v-if="jobs.next_page_url" :href="jobs.next_page_url" preserve-scroll class="min-h-11 rounded-xl border px-4 py-3">صفحهٔ بعد</Link>
            </nav>
        </section>
    </div>
</main></AuthenticatedLayout>
</template>
