<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AppSelect from '@/Components/AppSelect.vue';
import InputError from '@/Components/InputError.vue';
import CustomFieldsForm from '@/Components/CustomFieldsForm.vue';
import { UserRound, Phone, Building2 } from '@lucide/vue';
type CustomValue = string | number | boolean | null;
type Contact = { id: number; name: string; position: string | null; phone: string | null; mobile: string | null; extension: string | null; email: string | null; external_organization_id: number | null; external_department_id: number | null; status: string; custom_fields: Record<string, CustomValue> };
type CustomField = { id: number; key: string; label: string; type: 'text' | 'textarea' | 'number' | 'date' | 'boolean' | 'select'; is_required: boolean; options: string[] | null };
const props = defineProps<{ contact: Contact | null; organizations: { id: number; name: string; status: string }[]; departments: { id: number; name: string; external_organization_id: number; status: string }[]; customFields: CustomField[] }>();
const form = useForm({ name: props.contact?.name ?? '', position: props.contact?.position ?? '', phone: props.contact?.phone ?? '', mobile: props.contact?.mobile ?? '', extension: props.contact?.extension ?? '', email: props.contact?.email ?? '', external_organization_id: props.contact?.external_organization_id ?? null as number | null, external_department_id: props.contact?.external_department_id ?? null as number | null, status: props.contact?.status ?? 'active', custom_fields: { ...props.contact?.custom_fields } as Record<string, CustomValue> });
const departments = computed(() => props.departments.filter(item => item.external_organization_id === Number(form.external_organization_id)));
function save(): void { if (props.contact) form.put(route('telephony.phonebook.update', props.contact.id)); else form.post(route('telephony.phonebook.store')); }
</script>
<template>
<Head :title="contact ? 'ویرایش مخاطب' : 'ثبت مخاطب'" />
<AuthenticatedLayout>
<template #header><h1 class="text-xl font-bold">دفتر تلفن سازمانی</h1></template>
<main dir="rtl" class="mx-auto max-w-4xl space-y-6 p-4 sm:p-6">
    <header><Link :href="route('telephony.phonebook.index')" class="inline-block min-h-11 py-3 text-sm font-semibold text-indigo-700">بازگشت به مخاطبان</Link><h2 class="text-2xl font-bold">{{ contact ? 'ویرایش اطلاعات مخاطب' : 'ثبت مخاطب جدید' }}</h2><p class="mt-3 text-sm leading-7 text-slate-600">برای اشخاص مستقل، سازمان را خالی بگذارید. حداقل یک شماره تماس لازم است.</p></header>
    <form class="space-y-6" @submit.prevent="save">
        <section class="space-y-5 rounded-2xl border bg-white p-6"><h3 class="flex items-center gap-2 font-bold"><UserRound class="size-5 text-indigo-700" />مشخصات مخاطب</h3><div class="grid gap-5 sm:grid-cols-2">
            <label class="text-sm font-semibold">نام مخاطب <span class="text-red-600">*</span><input v-model="form.name" required maxlength="190" autocomplete="name" class="mt-2 min-h-11 w-full rounded-xl border-slate-300" /><InputError :message="form.errors.name" class="mt-2" /></label>
            <label class="text-sm font-semibold">سمت یا توضیح کوتاه<input v-model="form.position" maxlength="190" placeholder="مثلاً مسئول خرید" class="mt-2 min-h-11 w-full rounded-xl border-slate-300" /><InputError :message="form.errors.position" class="mt-2" /></label>
        </div></section>
        <section class="space-y-5 rounded-2xl border bg-white p-6"><h3 class="flex items-center gap-2 font-bold"><Phone class="size-5 text-indigo-700" />راه‌های تماس</h3><div class="grid gap-5 sm:grid-cols-2">
            <label class="text-sm font-semibold">تلفن ثابت<input v-model="form.phone" dir="ltr" type="tel" maxlength="50" autocomplete="tel" placeholder="02112345678" class="mt-2 min-h-11 w-full rounded-xl border-slate-300 font-[Vazirmatn]" /><InputError :message="form.errors.phone" class="mt-2" /></label>
            <label class="text-sm font-semibold">تلفن همراه<input v-model="form.mobile" dir="ltr" type="tel" maxlength="50" placeholder="09123456789" class="mt-2 min-h-11 w-full rounded-xl border-slate-300 font-[Vazirmatn]" /><InputError :message="form.errors.mobile" class="mt-2" /></label>
            <label class="text-sm font-semibold">داخلی مخاطب<input v-model="form.extension" dir="ltr" inputmode="numeric" maxlength="10" class="mt-2 min-h-11 w-full rounded-xl border-slate-300" /><InputError :message="form.errors.extension" class="mt-2" /></label>
            <label class="text-sm font-semibold">ایمیل<input v-model="form.email" dir="ltr" type="email" maxlength="190" autocomplete="email" class="mt-2 min-h-11 w-full rounded-xl border-slate-300" /><InputError :message="form.errors.email" class="mt-2" /></label>
        </div></section>
        <section class="space-y-5 rounded-2xl border bg-white p-6"><div><h3 class="flex items-center gap-2 font-bold"><Building2 class="size-5 text-indigo-700" />وابستگی سازمانی <span class="text-xs font-normal text-slate-500">اختیاری</span></h3><p class="mt-2 text-sm leading-7 text-slate-500">فقط اگر مخاطب متعلق به یک سازمان است، سازمان و در صورت نیاز واحد او را انتخاب کنید.</p></div><div class="grid gap-5 sm:grid-cols-2">
            <label class="text-sm font-semibold">سازمان<AppSelect v-model="form.external_organization_id" class="mt-2 w-full" @change="form.external_department_id = null"><option :value="null">شخص مستقل — بدون سازمان</option><option v-for="organization in organizations" :key="organization.id" :value="organization.id">{{ organization.name }}{{ organization.status === 'inactive' ? ' (غیرفعال)' : '' }}</option></AppSelect><InputError :message="form.errors.external_organization_id" class="mt-2" /></label>
            <label class="text-sm font-semibold">واحد سازمان<AppSelect v-model="form.external_department_id" :disabled="!form.external_organization_id" class="mt-2 w-full"><option :value="null">بدون واحد مشخص</option><option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}{{ department.status === 'inactive' ? ' (غیرفعال)' : '' }}</option></AppSelect><InputError :message="form.errors.external_department_id" class="mt-2" /></label>
        </div></section>
        <CustomFieldsForm v-if="customFields.length" v-model="form.custom_fields" :fields="customFields" :errors="form.errors" />
        <section class="flex flex-wrap items-center justify-between gap-5 rounded-2xl border bg-white p-6"><div><label class="flex items-center gap-3 text-sm font-semibold"><input :checked="form.status === 'active'" type="checkbox" class="rounded border-slate-300" @change="form.status = ($event.target as HTMLInputElement).checked ? 'active' : 'inactive'" />مخاطب فعال باشد</label><p class="mt-2 text-xs leading-6 text-slate-500">مخاطب غیرفعال در جست‌وجوی عادی و شناسایی تماس‌گیرنده نمایش داده نمی‌شود.</p></div><InputError :message="form.errors.status" /></section>
        <div v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl bg-red-50 p-4 text-sm leading-7 text-red-700"><p class="font-semibold">اطلاعات ذخیره نشد؛ موارد زیر را بررسی کنید.</p><ul class="mt-2 list-inside list-disc"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul></div>
        <footer class="flex flex-wrap justify-end gap-3"><Link :href="route('telephony.phonebook.index')" class="min-h-12 rounded-xl border bg-white px-6 py-3 font-semibold">انصراف</Link><button :disabled="form.processing" class="min-h-12 rounded-xl bg-indigo-700 px-7 py-3 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره مخاطب' }}</button></footer>
    </form>
</main>
</AuthenticatedLayout>
</template>
