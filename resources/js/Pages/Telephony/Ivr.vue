<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { onBeforeUnmount, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import { Download, Plus, Trash2, Volume2 } from '@lucide/vue';
type Menu = { enabled: boolean; timeout_seconds: number; retries: number; operator_number: string | null; no_input_action: 'repeat' | 'transfer' | 'legacy'; no_input_number: string | null; choices: { digit: string; number: string }[]; audio_name: string | null };
const props = defineProps<{ menu: Menu; extensions: { number: string; label: string }[]; faxDestination: { number: string; label: string } | null }>();
const form = useForm({ enabled: props.menu.enabled, timeout_seconds: props.menu.timeout_seconds, retries: props.menu.retries, operator_number: props.menu.operator_number, no_input_action: props.menu.no_input_action === 'repeat' ? 'repeat' : 'transfer', no_input_number: props.menu.no_input_number ?? props.menu.operator_number, choices: props.menu.choices.map(choice => ({ ...choice })), audio: null as File | null });
const selectedAudioUrl = ref<string | null>(null);
watch(() => form.audio, file => {
    if (selectedAudioUrl.value) URL.revokeObjectURL(selectedAudioUrl.value);
    selectedAudioUrl.value = file ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => { if (selectedAudioUrl.value) URL.revokeObjectURL(selectedAudioUrl.value); });
function add(): void {
    const digit = Array.from({ length: 10 }, (_, index) => String(index)).find(value => !form.choices.some(choice => choice.digit === value));
    if (digit !== undefined) form.choices.push({ digit, number: '' });
}
function fileChanged(event: Event): void { form.audio = (event.target as HTMLInputElement).files?.[0] ?? null; }
</script>
<template>
<Head title="راهنمای صوتی تلفن" />
<AuthenticatedLayout>
<template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
<main dir="rtl" class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
    <TelephonyNav active="ivr" />
    <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-6"><div class="flex items-center gap-4"><Volume2 class="size-8 text-indigo-700" /><div><h2 class="text-lg font-bold">راهنمای صوتی تماس‌گیرنده</h2><p class="mt-2 text-sm text-slate-600">پیام خوشامدگویی و مقصد کلیدهای تلفن را تنظیم کنید.</p></div></div><a v-if="extensions.length" :href="route('telephony.configuration.download')" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold"><Download class="size-4" />دریافت بسته تنظیمات</a></header>
    <form class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]" @submit.prevent="form.post(route('telephony.ivr.save'), { forceFormData: true, preserveScroll: true })">
        <div class="space-y-6">
            <section class="space-y-5 rounded-2xl border bg-white p-6">
                <div class="flex items-center justify-between gap-4"><h3 class="font-bold">پیام راهنما</h3><label class="flex items-center gap-2 text-sm"><input v-model="form.enabled" type="checkbox" class="rounded border-slate-300" />فعال باشد</label></div>
                <label class="block text-sm font-semibold">فایل صوتی WAV<input type="file" accept=".wav,audio/wav,audio/x-wav" class="mt-3 block w-full rounded-xl border p-3 text-sm" @change="fileChanged" /></label>
                <p class="text-xs leading-6 text-slate-500">{{ form.audio?.name ?? menu.audio_name ?? 'هنوز فایل صوتی انتخاب نشده است.' }} — فایل PCM تا ۲۰ مگابایت؛ در واسط، صدا به قالب تلفنی تبدیل می‌شود.</p>
                <div v-if="selectedAudioUrl || menu.audio_name" class="space-y-2 rounded-xl bg-indigo-50 p-4">
                    <p class="text-sm font-semibold text-indigo-900">{{ selectedAudioUrl ? 'شنیدن فایل انتخاب‌شده پیش از ذخیره' : 'شنیدن پیام ذخیره‌شده' }}</p>
                    <audio :key="selectedAudioUrl ?? menu.audio_name ?? 'saved'" controls preload="none" class="w-full" :src="selectedAudioUrl ?? route('telephony.ivr.audio')" aria-label="پیش‌نمایش پیام راهنمای تلفن">مرورگر شما پخش صدا را پشتیبانی نمی‌کند.</audio>
                </div>
                <p class="rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-600">نمونه متن: «به شرکت خوش آمدید. شماره داخلی را وارد کنید؛ برای دبیرخانه عدد ۱ و برای اپراتور عدد صفر را فشار دهید.» پیام ضبط‌شده باید با کلیدهای زیر هماهنگ باشد.</p>
            </section>
            <section class="space-y-5 rounded-2xl border bg-white p-6">
                <div class="flex items-center justify-between"><h3 class="font-bold">کلیدها و مقصد تماس</h3><button type="button" :disabled="form.choices.length >= 10" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm disabled:opacity-50" @click="add"><Plus class="size-4" />افزودن کلید</button></div>
                <p v-if="!form.choices.length" class="rounded-xl bg-slate-50 p-5 text-sm leading-7 text-slate-500">کلیدی تعریف نشده است. تماس‌گیرنده می‌تواند شماره کامل داخلی را وارد کند.</p>
                <div v-for="(choice, index) in form.choices" :key="index" class="flex flex-wrap items-end gap-3 rounded-xl border bg-slate-50 p-4">
                    <label class="text-sm">کلید<select v-model="choice.digit" class="mt-2 block min-h-11 w-28 rounded-xl border-slate-300 ps-3 pe-10 text-right"><option v-for="digit in 10" :key="digit" :value="String(digit-1)">{{ new Intl.NumberFormat('fa-IR').format(digit-1) }}</option></select></label>
                    <label class="min-w-40 flex-1 text-sm">مقصد<select v-model="choice.number" required class="mt-2 block w-full rounded-xl border-slate-300"><option value="" disabled>انتخاب داخلی</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option><option v-if="faxDestination" :value="faxDestination.number">{{ faxDestination.number }} — {{ faxDestination.label }}</option></select></label>
                    <button type="button" :aria-label="'حذف کلید '+choice.digit" class="min-h-11 rounded-xl border border-red-100 p-3 text-red-700" @click="form.choices.splice(index, 1)"><Trash2 class="size-4" /></button>
                </div>
            </section>
        </div>
        <aside class="space-y-5 rounded-2xl border bg-white p-6">
            <h3 class="font-bold">انتظار و پاسخ‌گویی</h3>
            <label class="block text-sm">فرصت ورود شماره (ثانیه)<PersianNumberInput v-model="form.timeout_seconds" :min="3" :max="30" required class="mt-2 w-full rounded-xl border-slate-300" /></label>
            <fieldset class="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/50 p-4">
                <legend class="px-1 text-sm font-semibold">اگر تماس‌گیرنده کلیدی نزد</legend>
                <label class="flex items-start gap-2 text-sm leading-6"><input v-model="form.no_input_action" type="radio" value="repeat" class="mt-1" />پیام راهنما تکرار شود تا شماره‌ای وارد کند</label>
                <label class="flex items-start gap-2 text-sm leading-6"><input v-model="form.no_input_action" type="radio" value="transfer" class="mt-1" />پس از پایان فرصت ورود شماره، به داخلی وصل شود</label>
                <label v-if="form.no_input_action === 'transfer'" class="block text-sm">داخلی مقصد در صورت سکوت<select v-model="form.no_input_number" :required="form.enabled" class="mt-2 w-full rounded-xl border-slate-300"><option :value="null">انتخاب داخلی</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option></select></label>
                <p class="text-xs leading-6 text-slate-600">{{ form.no_input_action === 'repeat' ? 'سکوت باعث اتصال خودکار به داخلی نمی‌شود. محدودیت کلی مدت تماس همچنان برقرار است.' : 'پیام یک بار پخش می‌شود؛ اگر شماره‌ای وارد نشد، تماس به مقصد بالا می‌رود.' }}</p>
            </fieldset>
            <label class="block text-sm">تعداد تلاش برای شمارهٔ نامعتبر<PersianNumberInput v-model="form.retries" :min="1" :max="3" required class="mt-2 w-full rounded-xl border-slate-300" /></label>
            <label class="block text-sm">داخلی اپراتور<select v-model="form.operator_number" :required="form.enabled" class="mt-2 w-full rounded-xl border-slate-300"><option :value="null">انتخاب داخلی</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option></select></label>
            <p class="text-xs leading-6 text-slate-500">اپراتور مقصد شماره‌های نامعتبر پس از پایان تلاش‌هاست. رفتار سکوت جداگانه در بالا تنظیم می‌شود. تغییرات در زمان بیکاری مرکز تلفن اعمال می‌شوند.</p>
            <ul v-if="Object.keys(form.errors).length" role="alert" class="space-y-2 rounded-xl bg-red-50 p-3 text-sm text-red-700"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            <button :disabled="form.processing" class="min-h-11 w-full rounded-xl bg-indigo-700 px-4 py-3 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره راهنمای صوتی' }}</button>
            <p v-if="form.progress" role="status" class="text-sm text-indigo-700">بارگذاری: {{ form.progress.percentage }}٪</p>
        </aside>
    </form>
</main>
</AuthenticatedLayout>
</template>
