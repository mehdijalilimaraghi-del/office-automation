<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";
import PersianTimeInput from "@/Components/PersianTimeInput.vue";

import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import { AudioLines, GitBranch, Upload } from '@lucide/vue';
type Flow = { ring_seconds: number; unavailable_action: string; operator_number: string | null; voicemail_key: string; operator_key: string; menu_timeout: number; message_seconds: number; incoming_mode: string; incoming_number: string | null; business_enabled: boolean; business_days: number[]; business_start: string; business_end: string; closed_action: string; closed_number: string | null };
const props = defineProps<{ followUp: { owner: number | null; recipients: number[] }; staff: { id: number; name: string }[]; flow: Flow; audioRoles: string[]; businessTimezone: string; callerDisplayTemplate: string; extensions: { number: string; label: string }[]; fax: { enabled: boolean; number: string } }>();
const tab = ref('routing');
const follow = useForm({ owner: props.followUp.owner, recipients: [...props.followUp.recipients] });
const search = ref('');
const matches = computed(() => props.staff.filter(person => person.name.includes(search.value.trim())));
const callerDisplay = useForm({ template: props.callerDisplayTemplate });
const callerFields = [{ key: 'name', label: 'نام', sample: 'صادقی' }, { key: 'department', label: 'واحد', sample: 'مالی' }, { key: 'organization', label: 'سازمان', sample: 'پالایشگاه' }, { key: 'position', label: 'سمت', sample: 'کارشناس' }];
const callerPreview = computed(() => callerFields.reduce((value, field) => value.replaceAll(`{${field.key}}`, field.sample), callerDisplay.template).replace(/\s+/g, ' ').trim());
const form = useForm({ ...props.flow, business_days: [...props.flow.business_days] });
const roles = [
    { key: 'waiting', title: 'انتظار برای پاسخ داخلی', help: 'هنگام زنگ‌خوردن داخلی؛ در صورت انتخاب‌نکردن، بوق انتظار پخش می‌شود.' },
    { key: 'no_answer', title: 'پیشنهاد پیام‌گیر', help: 'مثال: همکار ما پاسخ‌گو نیست. برای گذاشتن پیام کلید یک و برای اپراتور کلید صفر را فشار دهید.' },
    { key: 'busy', title: 'داخلی اشغال است', help: 'پیام مناسب برای وقتی داخلی مشغول مکالمه است.' },
    { key: 'closed', title: 'خارج از ساعت کاری', help: 'اطلاع‌رسانی ساعت کاری و راه ارتباطی جایگزین.' },
    { key: 'recording', title: 'راهنمای ضبط پیام', help: 'مثال: پس از شنیدن بوق پیام خود را بگذارید. برای پایان، کلید مربع را فشار دهید.' },
    { key: 'farewell', title: 'پایان تماس', help: 'پس از قطع مکالمه توسط داخلی یا پایان ضبط پیام پخش می‌شود؛ اگر تماس‌گیرندهٔ بیرونی قطع کند، دیگر امکان پخش وجود ندارد.' },
    { key: 'fax_ready', title: 'راهنمای شروع دریافت فکس', help: 'مثال: پس از شنیدن صدای فکس، دکمهٔ شروع دستگاه را فشار دهید. فقط پیش از دریافت دستی پخش می‌شود؛ تشخیص خودکار فکس پیام را رد می‌کند.' },
    { key: 'callback_number', title: 'درخواست شماره برای تماس مجدد', help: 'اختیاری. برای تماس ورودی با شمارهٔ نامشخص، پس از بی‌پاسخ‌ماندن داخلی یا خارج از ساعت کاری پخش می‌شود. در فایل صوتی بخواهید شمارهٔ ۱۱ رقمی با صفر آغازین را وارد کنند و سپس ستاره را بزنند. پس از تأیید، پیام «پایان تماس» پخش می‌شود.' },
];
const uploads = Object.fromEntries(roles.map(role => [role.key, useForm({ audio: null as File | null })]));
const previews = reactive<Record<string, string>>({});
const inputVersions = reactive<Record<string, number>>({});
const removals = Object.fromEntries(roles.map(role => [role.key, useForm({ audio: '' })]));
function clearSelection(role: string): void {
    uploads[role].reset('audio');
    uploads[role].clearErrors();
    if (previews[role]) URL.revokeObjectURL(previews[role]);
    delete previews[role];
    inputVersions[role] = (inputVersions[role] ?? 0) + 1;
}
function saveAudio(role: string): void {
    removals[role].clearErrors();
    uploads[role].post(route('telephony.scenarios.audio.save', role), {
        forceFormData: true, preserveScroll: true, onSuccess: () => clearSelection(role),
    });
}
function removeAudio(role: string): void {
    if (!window.confirm('صدای ذخیره‌شده از این مرحله حذف شود؟ تغییر پس از پایان تماس‌ها اعمال می‌شود.')) return;
    removals[role].delete(route('telephony.scenarios.audio.remove', role), {
        preserveScroll: true, onSuccess: () => clearSelection(role),
    });
}
function choose(role: string, event: Event): void {
    uploads[role].clearErrors();
    removals[role].clearErrors();
    if (previews[role]) URL.revokeObjectURL(previews[role]);
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    uploads[role].audio = file;
    if (file) previews[role] = URL.createObjectURL(file); else delete previews[role];
}
onBeforeUnmount(() => Object.values(previews).forEach(url => URL.revokeObjectURL(url)));
</script>
<template>
    <Head title="سناریوها و صداهای تلفن" />
    <AuthenticatedLayout><template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
        <main dir="rtl" class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6"><TelephonyNav active="scenarios" />
            <header class="flex items-center gap-4 rounded-2xl border bg-white p-6"><span class="rounded-2xl bg-indigo-50 p-3 text-indigo-700"><GitBranch class="size-7" /></span><div><h2 class="text-lg font-bold">پاسخ‌گویی و پیام‌گیر</h2><p class="mt-2 text-sm leading-7 text-slate-600">رفتار تماس پس از زنگ‌خوردن داخلی و صداهای هر مرحله را تنظیم کنید.</p></div></header>
            <nav aria-label="تنظیمات پاسخ‌گویی" class="flex flex-wrap gap-2"><button v-for="item in [{ key: 'routing', label: 'مسیر عدم پاسخ' }, { key: 'audio', label: 'فایل‌های صوتی' }, { key: 'hours', label: 'ساعت کاری' }, { key: 'follow', label: 'تماس‌های بدون داخلی' }, { key: 'caller', label: 'نام تماس‌گیرنده' }]" :key="item.key" type="button" :aria-pressed="tab === item.key" class="min-h-12 rounded-xl border px-5 text-sm font-semibold" :class="tab === item.key ? 'bg-indigo-700 text-white' : 'bg-white text-slate-600'" @click="tab = item.key">{{ item.label }}</button></nav>
            <form v-show="tab === 'follow'" class="space-y-5 rounded-2xl border bg-white p-6" @submit.prevent="follow.post(route('telephony.follow-up.save'), { preserveScroll: true })">
                <h2 class="font-bold">پیگیری تماس‌های بدون داخلی</h2>
                <p class="text-sm leading-7 text-slate-600">برای تماس‌های ورودی جدید که به هیچ داخلی نرسیده‌اند، حتی خارج از ساعت کاری. مسئول و گیرندگان فقط به سوابق همین تماس‌ها دسترسی می‌گیرند. برای ارسال اعلان به مسئول، نام او را هم در فهرست گیرندگان انتخاب کنید.</p>
                <label class="block text-sm font-semibold">مسئول پیگیری
                    <select v-model="follow.owner" class="mt-2 block min-h-12 w-full max-w-md rounded-xl border-slate-300">
                        <option :value="null">بدون مسئول</option>
                        <option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option>
                    </select>
                </label>
                <fieldset class="space-y-3">
                    <legend class="text-sm font-semibold">گیرندگان اعلان ({{ follow.recipients.length.toLocaleString('fa-IR') }})</legend>
                    <input v-model="search" type="search" aria-label="جست‌وجوی گیرنده" placeholder="جست‌وجوی نام…" class="min-h-11 w-full max-w-md rounded-xl border-slate-300" />
                    <div class="grid max-h-64 gap-2 overflow-y-auto rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label v-for="person in matches" :key="person.id" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm hover:bg-slate-50">
                            <input v-model="follow.recipients" type="checkbox" :value="person.id" />{{ person.name }}
                        </label>
                        <p v-if="!matches.length">کاربری پیدا نشد.</p>
                    </div>
                </fieldset>
                <p v-if="follow.hasErrors" role="alert" class="text-sm text-red-700">{{ Object.values(follow.errors)[0] }}</p>
                <button :disabled="follow.processing" class="min-h-12 rounded-xl bg-indigo-700 px-6 font-semibold text-white disabled:opacity-50">{{ follow.processing ? 'در حال ذخیره…' : 'ذخیره تنظیمات پیگیری' }}</button>
                <span v-if="follow.recentlySuccessful" role="status" class="mx-3 text-sm text-green-700">ذخیره شد</span>
            </form>
            <form v-show="tab === 'caller'" class="space-y-6 rounded-2xl border bg-white p-6" @submit.prevent="callerDisplay.post(route('telephony.caller-display.save'), { preserveScroll: true })">
                <header><h3 class="font-bold">قالب نام نمایشی تماس‌گیرنده</h3><p class="mt-2 text-sm leading-7 text-slate-600">نام مخاطب از دفتر تلفن و با این قالب ساخته و همراه شماره به داخلی ارسال می‌شود. اگر شماره در دفتر تلفن نباشد، «ثبت نشده» نمایش داده می‌شود. انتخاب‌های این تب با جابه‌جایی بین تب‌ها حفظ می‌شوند.</p></header>
                <label class="block text-sm font-semibold">نام نمایشی<input v-model="callerDisplay.template" maxlength="180" required class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label>
                <div class="flex flex-wrap gap-2"><button v-for="field in callerFields" :key="field.key" type="button" class="min-h-11 rounded-xl border px-4 text-sm text-indigo-700" @click="callerDisplay.template += ` {${field.key}}`">افزودن {{ field.label }}</button></div>
                <div class="rounded-xl bg-indigo-50 p-5"><p class="text-sm font-semibold text-indigo-900">پیش‌نمایش با اطلاعات نمونه</p><p class="mt-3 leading-7">{{ callerPreview }} <bdi class="ms-3 text-slate-600">02112345678</bdi></p></div>
                <p v-if="callerDisplay.errors.template" role="alert" class="text-sm text-red-700">{{ callerDisplay.errors.template }}</p>
                <button :disabled="callerDisplay.processing" class="min-h-12 rounded-xl bg-indigo-700 px-6 font-semibold text-white disabled:opacity-50">{{ callerDisplay.processing ? 'در حال ذخیره…' : 'ذخیره نام نمایشی' }}</button>
            </form>
            <form v-show="tab === 'hours'" class="space-y-6 rounded-2xl border bg-white p-6" @submit.prevent="form.post(route('telephony.scenarios.save'), { preserveScroll: true })">
                <header><h3 class="font-bold">پاسخ‌گویی در ساعت کاری</h3><p class="mt-2 text-sm text-slate-600">مبنای روزها و ساعت‌ها: <bdi>{{ businessTimezone === 'Asia/Tehran' ? 'ساعت ایران (Asia/Tehran)' : businessTimezone }}</bdi></p><p class="mt-2 text-sm leading-7 text-slate-600">خارج از روزها و بازهٔ انتخاب‌شده، پیام مخصوص پخش می‌شود. زمان‌بندی فقط تماس ورودی را کنترل می‌کند؛ تماس داخلی و ارسال فکس متوقف نمی‌شوند.</p></header>
                <label class="flex min-h-11 items-center gap-3 text-sm font-semibold"><input v-model="form.business_enabled" type="checkbox" class="rounded border-slate-300" />زمان‌بندی فعال باشد</label>
                <fieldset v-if="form.business_enabled" class="space-y-5"><legend class="mb-3 text-sm font-semibold">روزهای پاسخ‌گویی</legend><div class="flex flex-wrap gap-3"><label v-for="day in [{ value: 7, label: 'شنبه' }, { value: 1, label: 'یکشنبه' }, { value: 2, label: 'دوشنبه' }, { value: 3, label: 'سه‌شنبه' }, { value: 4, label: 'چهارشنبه' }, { value: 5, label: 'پنجشنبه' }, { value: 6, label: 'جمعه' }]" :key="day.value" class="flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm"><input v-model="form.business_days" type="checkbox" :value="day.value" class="rounded border-slate-300" />{{ day.label }}</label></div><div class="grid gap-5 sm:grid-cols-2"><label class="text-sm font-semibold">شروع پاسخ‌گویی<PersianTimeInput v-model="form.business_start" required class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="text-sm font-semibold">پایان پاسخ‌گویی<PersianTimeInput v-model="form.business_end" required class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="text-sm font-semibold">پس از پیام خارج از ساعت کاری<select v-model="form.closed_action" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option value="hangup">پایان تماس</option><option value="operator">انتقال به داخلی پاسخ‌گو</option></select></label><label v-if="form.closed_action === 'operator'" class="text-sm font-semibold">داخلی پاسخ‌گو<select v-model="form.closed_number" required class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option :value="null">انتخاب داخلی</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option></select></label></div><div class="space-y-3">
                    <p v-if="audioRoles.includes('closed')" role="status" class="rounded-xl bg-emerald-50 p-4 text-sm leading-7 text-emerald-900">صدای «خارج از ساعت کاری» ذخیره شده است. برای ثبت روزها و ساعت‌های انتخاب‌شده، دکمهٔ «ذخیره زمان‌بندی» را بزنید.</p>
                    <div v-else class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900"><p>صدای «خارج از ساعت کاری» هنوز ذخیره نشده است. ابتدا آن را در تب «فایل‌های صوتی» بارگذاری و ذخیره کنید.</p><button type="button" class="mt-2 min-h-11 rounded-lg border border-amber-300 px-4 font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" @click="tab = 'audio'">رفتن به فایل‌های صوتی</button></div>
                    <p class="text-sm leading-7 text-slate-500">پیش‌نویس انتخاب‌های شما هنگام جابه‌جایی تب‌ها حفظ می‌شود.</p>
                </div></fieldset>
                <div v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl bg-red-50 p-4 text-sm leading-7 text-red-800"><p v-for="(error, key) in form.errors" :key="key">{{ error }}</p></div><button :disabled="form.processing" class="min-h-12 rounded-xl bg-indigo-700 px-6 text-sm font-semibold text-white disabled:opacity-50">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره زمان‌بندی' }}</button>
            </form>
            <form v-show="tab === 'routing'" class="space-y-6 rounded-2xl border bg-white p-6" @submit.prevent="form.post(route('telephony.scenarios.save'), { preserveScroll: true })">
                <section class="space-y-4 border-b pb-6"><h3 class="font-bold">شروع تماس ورودی</h3><div class="grid gap-5 sm:grid-cols-2"><label class="text-sm font-semibold">تماس ابتدا به کجا برود؟<select v-model="form.incoming_mode" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option value="keep">حفظ مسیر فعلی کامپیوتر مرکز تلفن</option><option value="ivr">پخش پیام راهنما و دریافت کلید</option><option value="extension">اتصال مستقیم به داخلی یا فکس</option></select></label><label v-if="form.incoming_mode === 'extension'" class="text-sm font-semibold">مقصد اولیه<select v-model="form.incoming_number" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option :value="null">انتخاب مقصد</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option><option v-if="fax.enabled" :value="fax.number">{{ fax.number }} — دریافت فکس</option></select></label></div></section>
                <div class="grid gap-6 sm:grid-cols-2"><label class="block text-sm font-semibold">مدت زنگ‌خوردن داخلی (ثانیه)<PersianNumberInput v-model="form.ring_seconds" :min="5" :max="90" class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="block text-sm font-semibold">اگر داخلی پاسخ نداد یا اشغال بود<select v-model="form.unavailable_action" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option value="hangup">پایان تماس</option><option value="operator">انتقال به اپراتور</option><option value="voicemail">پیشنهاد پیام‌گیر یا اپراتور به تماس‌گیرنده</option></select></label><label v-if="form.unavailable_action !== 'hangup'" class="block text-sm font-semibold">داخلی اپراتور<select v-model="form.operator_number" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option :value="null">انتخاب داخلی</option><option v-for="extension in extensions" :key="extension.number" :value="extension.number">{{ extension.number }} — {{ extension.label }}</option></select></label></div>
                <section v-if="form.unavailable_action === 'voicemail'" class="space-y-5 rounded-xl bg-slate-50 p-5"><h3 class="font-bold">انتخاب با تماس‌گیرنده است</h3><p class="text-sm leading-7 text-slate-600">قبل از انتخاب کلید پیام‌گیر، هیچ صدایی ضبط نمی‌شود. متن صدای پیشنهاد باید با کلیدهای زیر هماهنگ باشد. پایان ضبط با کلید # است.</p><div class="grid gap-5 sm:grid-cols-2"><label class="text-sm font-semibold">کلید پیام‌گیر<input v-model="form.voicemail_key" inputmode="numeric" maxlength="1" class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="text-sm font-semibold">کلید اپراتور<input v-model="form.operator_key" inputmode="numeric" maxlength="1" class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="text-sm font-semibold">زمان انتظار برای انتخاب (ثانیه)<PersianNumberInput v-model="form.menu_timeout" :min="3" :max="30" class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label><label class="text-sm font-semibold">حداکثر طول پیام (ثانیه)<PersianNumberInput v-model="form.message_seconds" :min="10" :max="120" class="mt-3 min-h-12 w-full rounded-xl border-slate-300" /></label></div></section>
                <ul v-if="Object.keys(form.errors).length" role="alert" class="space-y-2 rounded-xl bg-red-50 p-4 text-sm text-red-700"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul><button :disabled="form.processing" class="min-h-12 rounded-xl bg-indigo-700 px-6 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره سناریو' }}</button>
            </form>
            <section v-show="tab === 'audio'" class="space-y-5"><p class="rounded-xl border bg-white p-5 text-sm leading-7 text-slate-600">فایل WAV خود را انتخاب و پیش از ذخیره گوش کنید. هر صدا جداگانه ذخیره می‌شود و تغییر تب، انتخاب شما را پاک نمی‌کند.</p><div class="grid items-start gap-5 lg:grid-cols-2"><form v-for="role in roles" :key="role.key" class="space-y-4 rounded-2xl border bg-white p-6" @submit.prevent="saveAudio(role.key)"><h3 class="flex items-center gap-3 font-bold"><AudioLines class="size-5 text-indigo-700" />{{ role.title }}</h3><p class="min-h-14 text-sm leading-7 text-slate-500">{{ role.help }}</p><label class="block text-sm font-semibold">فایل WAV<input :key="inputVersions[role.key] ?? 0" type="file" accept=".wav,audio/wav,audio/x-wav" class="mt-3 block w-full rounded-xl border p-3 text-sm" @change="choose(role.key, $event)" /></label><audio v-if="previews[role.key] || audioRoles.includes(role.key)" :key="previews[role.key] ?? role.key" controls preload="none" class="w-full" :aria-label="`پیش‌نمایش ${role.title}`" :src="previews[role.key] ?? route('telephony.scenarios.audio', role.key)" /><p v-if="uploads[role.key].errors.audio || removals[role.key].errors.audio" role="alert" class="text-sm text-red-700">{{ uploads[role.key].errors.audio || removals[role.key].errors.audio }}</p><button :disabled="uploads[role.key].processing || removals[role.key].processing || !uploads[role.key].audio" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold text-indigo-700 disabled:opacity-50"><Upload class="size-4" />{{ uploads[role.key].processing ? 'در حال ذخیره…' : 'ذخیره فایل صوتی' }}</button><button v-if="uploads[role.key].audio" type="button" :disabled="uploads[role.key].processing || removals[role.key].processing" class="min-h-11 rounded-xl border px-4 text-sm" @click="clearSelection(role.key)">لغو انتخاب فایل جدید</button><button v-if="audioRoles.includes(role.key)" type="button" :disabled="uploads[role.key].processing || removals[role.key].processing" class="min-h-11 rounded-xl border border-red-200 px-4 text-sm text-red-700" @click="removeAudio(role.key)">{{ removals[role.key].processing ? 'در حال حذف…' : 'حذف صدای ذخیره‌شده' }}</button></form></div></section>
        </main>
    </AuthenticatedLayout>
</template>
