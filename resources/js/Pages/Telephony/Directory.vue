<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import ExtensionPresenceBadge from '@/Components/ExtensionPresenceBadge.vue';
import { useExtensionPresence } from '@/lib/useExtensionPresence';
const presence = useExtensionPresence();
import { BookUser, Building2, Phone, Search, User } from '@lucide/vue';
type Contact = { kind: string; id: number; name: string; organization: string | null; phone: string; normalized: string; extension: string | null };
const props = defineProps<{ search: string; extensions: { number: string; label: string; owner_type: string }[]; contacts: Contact[]; canViewExternal: boolean; canEditPhonebook: boolean; canManage: boolean; canAssign: boolean }>();
const search = ref(props.search);
const pending = ref(false);
const error = ref('');
function find(): void {
    pending.value = true; error.value = '';
    router.get(route('telephony.directory'), { search: search.value }, { preserveScroll: true, preserveState: true, onError: errors => { error.value = Object.values(errors)[0] ?? 'دریافت دفتر تلفن ممکن نشد.'; }, onFinish: () => { pending.value = false; } });
}
</script>
<template>
    <Head title="دفتر تلفن سازمانی" />
    <AuthenticatedLayout><template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
        <main dir="rtl" class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <TelephonyNav active="directory" :manage="canManage" :assign="canAssign" />
            <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-6"><div class="flex items-center gap-4"><span class="rounded-2xl bg-indigo-50 p-3 text-indigo-700"><BookUser class="size-7" /></span><div><h2 class="text-lg font-bold">دفتر تلفن سازمانی</h2><p class="mt-2 text-sm leading-7 text-slate-600">داخلی همکاران و واحدها{{ canViewExternal ? ' و شماره‌های ثبت‌شدهٔ سازمان‌ها و مخاطبان بیرونی' : '' }}</p></div></div><Link v-if="canEditPhonebook" :href="route('telephony.phonebook.index')" class="rounded-xl bg-indigo-700 px-4 py-3 text-sm font-semibold text-white">مدیریت مخاطبان</Link><Link v-if="canViewExternal && !canEditPhonebook" :href="route('external-parties.index')" class="rounded-xl border px-4 py-3 text-sm font-semibold text-indigo-700">سازمان‌ها و مخاطبان بیرونی</Link></header>
            <form class="flex flex-wrap items-end gap-3 rounded-2xl border bg-white p-5" @submit.prevent="find"><label class="min-w-52 flex-1 text-sm font-semibold">نام، تلفن یا شمارهٔ داخلی<div class="mt-2 flex items-center gap-2 rounded-xl border px-3"><Search class="size-4 text-slate-400" /><input v-model="search" maxlength="80" class="min-h-12 w-full border-0 px-0 text-sm focus:ring-0" placeholder="جست‌وجو در دفتر تلفن" /></div></label><button :disabled="pending" class="min-h-12 rounded-xl bg-indigo-700 px-6 font-semibold text-white disabled:opacity-50">{{ pending ? 'در حال جست‌وجو…' : 'جست‌وجو' }}</button></form>
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ error }}</p>
            <section class="overflow-hidden rounded-2xl border bg-white"><header class="border-b px-6 py-4"><h3 class="font-bold">داخلی‌های سازمان</h3></header><div v-if="!extensions.length" class="p-10 text-center text-sm text-slate-500">داخلی فعالی مطابق جست‌وجو پیدا نشد.</div><div v-else class="grid gap-px bg-slate-100 sm:grid-cols-2 lg:grid-cols-3"><article v-for="extension in extensions" :key="extension.number" class="flex items-center gap-4 bg-white p-5"><span class="rounded-xl bg-slate-50 p-3 text-indigo-700"><Building2 v-if="extension.owner_type === 'department'" class="size-5" /><User v-else class="size-5" /></span><div class="min-w-0 flex-1"><h4 class="font-semibold">{{ extension.label }}</h4><div class="mt-2"><ExtensionPresenceBadge :presence="presence[extension.number]" /></div><p class="mt-2 text-xs text-slate-500">{{ extension.owner_type === 'department' ? 'داخلی واحد' : 'داخلی شخصی' }}</p></div><bdi class="select-all rounded-xl bg-indigo-50 px-4 py-2 font-bold text-indigo-800">{{ extension.number }}</bdi></article></div></section>
            <section v-if="canViewExternal" class="overflow-hidden rounded-2xl border bg-white"><header class="border-b px-6 py-4"><h3 class="font-bold">شماره‌های بیرونی</h3><p class="mt-2 text-xs leading-6 text-slate-500">شماره‌ها از اطلاعات سازمان‌ها و مخاطبان خوانده می‌شوند؛ نیازی به ثبت دوباره نیست.</p></header><div v-if="!contacts.length" class="p-10 text-center text-sm text-slate-500">شمارهٔ فعالی مطابق جست‌وجو پیدا نشد.</div><div v-else class="divide-y"><article v-for="contact in contacts" :key="`${contact.kind}-${contact.id}-${contact.normalized}`" class="flex flex-wrap items-center gap-4 p-5"><Phone class="size-5 shrink-0 text-slate-400" /><div class="min-w-0 flex-1"><h4 class="font-semibold">{{ contact.name }}</h4><p v-if="contact.organization" class="mt-2 text-xs text-slate-500">{{ contact.organization }}</p></div><bdi class="select-all rounded-xl bg-slate-50 px-4 py-2 font-semibold">{{ contact.phone }}</bdi><span v-if="contact.extension" class="text-xs text-slate-500">داخلی <bdi>{{ contact.extension }}</bdi></span></article></div></section>
            <p class="text-xs leading-6 text-slate-500">در هر بخش حداکثر ۵۰ نتیجه نمایش داده می‌شود؛ برای یافتن شمارهٔ موردنظر، جست‌وجو را دقیق‌تر کنید.</p>
        </main>
    </AuthenticatedLayout>
</template>
