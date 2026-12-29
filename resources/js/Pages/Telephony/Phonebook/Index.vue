<script setup lang="ts">
import { ref } from 'vue';
import { localizeMixedText } from '@/Utils/persianNumbers';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import AppSelect from '@/Components/AppSelect.vue';
import { BookUser, Plus, Search, Pencil, ShieldCheck } from '@lucide/vue';
type Contact = { id: number; name: string; position: string | null; phone: string | null; mobile: string | null; status: string; organization: { name: string } | null; department: { name: string } | null };
const props = defineProps<{ contacts: { data: Contact[]; total: number; links: { url: string | null; label: string; active: boolean }[] }; filters: { search: string; status: string }; responsibility: { department: { id: number; name: string } | null; canAssign: boolean; user_id: number | null; members: { id: number; name: string }[] }; canManage: boolean }>();
const search = ref(props.filters.search); const status = ref(props.filters.status); const pending = ref(false);
const responsibilityForm = useForm({ user_id: props.responsibility.user_id });
function find(): void { pending.value = true; router.get(route('telephony.phonebook.index'), { search: search.value, status: status.value }, { preserveScroll: true, onFinish: () => { pending.value = false; } }); }
</script>
<template>
<Head title="مدیریت دفتر تلفن" />
<AuthenticatedLayout>
<template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
<main dir="rtl" class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
    <TelephonyNav active="directory" :manage="canManage" />
    <header class="flex flex-wrap items-center justify-between gap-5 rounded-2xl border bg-white p-6">
        <div class="flex items-center gap-4"><span class="rounded-2xl bg-indigo-50 p-3 text-indigo-700"><BookUser class="size-7" /></span><div><h2 class="text-lg font-bold">مدیریت مخاطبان</h2><p class="mt-2 text-sm leading-7 text-slate-600">شماره‌های سازمان‌ها و اشخاص مستقل را در یک دفتر تلفن نگهداری کنید.</p></div></div>
        <Link :href="route('telephony.phonebook.create')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-indigo-700 px-5 py-3 font-semibold text-white"><Plus class="size-4" />ثبت مخاطب</Link>
    </header>
    <details v-if="responsibility.canAssign" class="rounded-2xl border bg-white p-5">
        <summary class="cursor-pointer font-semibold"><ShieldCheck class="me-2 inline size-5 text-indigo-700" />مسئول نگهداری دفتر تلفن<span v-if="responsibility.department" class="ms-2 text-sm font-normal text-slate-500">{{ responsibility.department.name }}</span></summary>
        <form v-if="responsibility.department" class="mt-5 space-y-4 border-t pt-5" @submit.prevent="responsibilityForm.put(route('telephony.phonebook.assign'), { preserveScroll: true })">
            <p class="text-sm leading-7 text-slate-600">مدیر واحد و مسئول انتخاب‌شده می‌توانند مخاطبان را ثبت و ویرایش کنند. سایر اعضا از این طریق مجوز ویرایش نمی‌گیرند.</p>
            <div class="flex flex-wrap items-end gap-3"><label class="min-w-60 flex-1 text-sm font-semibold">مسئول ثبت اطلاعات<AppSelect v-model="responsibilityForm.user_id" class="mt-2 w-full"><option :value="null">هنوز کسی تعیین نشده است</option><option v-for="member in responsibility.members" :key="member.id" :value="member.id">{{ member.name }}</option></AppSelect></label><button :disabled="responsibilityForm.processing" class="min-h-11 rounded-xl bg-indigo-700 px-5 py-2 font-semibold text-white disabled:opacity-50">{{ responsibilityForm.processing ? 'در حال ذخیره…' : 'ذخیره مسئول' }}</button></div>
            <p v-if="responsibilityForm.errors.user_id" role="alert" class="text-sm text-red-700">{{ responsibilityForm.errors.user_id }}</p>
        </form>
        <p v-else class="mt-4 text-sm leading-7 text-slate-600">ابتدا «واحد مسئول دفتر تلفن» را در <Link :href="route('settings.organization.edit')" class="font-semibold text-indigo-700 underline">تنظیمات سازمان</Link> انتخاب کنید.</p>
    </details>
    <section class="overflow-hidden rounded-2xl border bg-white">
        <form class="flex flex-wrap items-end gap-4 border-b p-5" @submit.prevent="find">
            <label class="min-w-52 flex-1 text-sm font-semibold">جست‌وجوی مخاطب<div class="mt-2 flex items-center gap-2 rounded-xl border px-3"><Search class="size-4 text-slate-400" /><input v-model="search" maxlength="80" placeholder="نام، سازمان یا شماره تلفن" class="min-h-11 w-full border-0 px-0 text-sm focus:ring-0" /></div></label>
            <label class="w-40 text-sm font-semibold">وضعیت<AppSelect v-model="status" class="mt-2 w-full"><option value="active">فعال</option><option value="inactive">غیرفعال</option><option value="all">همه مخاطبان</option></AppSelect></label>
            <button :disabled="pending" class="min-h-11 rounded-xl border px-5 font-semibold text-indigo-700 disabled:opacity-50">{{ pending ? 'در حال جست‌وجو…' : 'جست‌وجو' }}</button>
        </form>
        <div class="flex items-center justify-between border-b px-6 py-4"><h3 class="font-bold">مخاطبان ثبت‌شده</h3><span class="text-sm text-slate-500">{{ new Intl.NumberFormat('fa-IR').format(contacts.total) }} مخاطب</span></div>
        <div v-if="!contacts.data.length" class="px-6 py-14 text-center"><BookUser class="mx-auto mb-4 size-10 text-slate-300" /><p class="font-semibold">مخاطبی پیدا نشد</p><p class="mt-2 text-sm leading-7 text-slate-500">جست‌وجو را تغییر دهید یا یک مخاطب جدید ثبت کنید؛ انتخاب سازمان الزامی نیست.</p></div>
        <ul v-else class="divide-y"><li v-for="contact in contacts.data" :key="contact.id" class="flex flex-wrap items-center justify-between gap-4 p-5">
            <div class="min-w-48 flex-1"><div class="flex flex-wrap items-center gap-2"><h4 class="font-semibold">{{ contact.name }}</h4><span v-if="contact.status === 'inactive'" class="rounded-full bg-slate-100 px-2 py-1 text-xs text-slate-500">غیرفعال</span></div><p class="mt-2 text-sm text-slate-500">{{ [contact.organization?.name ?? 'شخص مستقل', contact.department?.name, contact.position].filter(Boolean).join(' — ') }}</p></div>
            <div class="flex flex-col gap-1 text-start font-[Vazirmatn] text-sm"><bdi v-if="contact.phone" data-number-phrase dir="ltr" class="select-all">{{ localizeMixedText(contact.phone) }}</bdi><bdi v-if="contact.mobile" data-number-phrase dir="ltr" class="select-all">{{ localizeMixedText(contact.mobile) }}</bdi></div>
            <Link :href="route('telephony.phonebook.edit', contact.id)" :aria-label="`ویرایش ${contact.name}`" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold"><Pencil class="size-4" />ویرایش</Link>
        </li></ul>
        <nav v-if="contacts.links.length > 3" aria-label="صفحه‌های مخاطبان" class="flex flex-wrap gap-2 border-t p-5"><template v-for="(link, index) in contacts.links" :key="index"><Link v-if="link.url" :href="link.url" class="min-h-10 rounded-lg border px-3 py-2 text-sm" :class="link.active ? 'bg-indigo-700 text-white' : 'text-slate-700'" :aria-current="link.active ? 'page' : undefined"><span v-html="link.label" /></Link><span v-else class="px-3 py-2 text-sm text-slate-400" v-html="link.label" /></template></nav>
    </section>
    <Link :href="route('telephony.directory')" class="inline-block min-h-11 py-3 text-sm font-semibold text-indigo-700">بازگشت به دفتر تلفن</Link>
</main>
</AuthenticatedLayout>
</template>
