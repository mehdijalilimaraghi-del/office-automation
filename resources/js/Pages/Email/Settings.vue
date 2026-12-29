<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import EmailLayout from '@/Components/EmailLayout.vue';
import EmailDelegates from '@/Components/EmailDelegates.vue';
import Modal from '@/Components/Modal.vue';
type Account = {
    id: number;
    name: string;
    address: string;
    department_id: number;
    department: { name: string };
    imap_host: string;
    imap_port: number;
    imap_encryption: string;
    imap_username: string;
    smtp_host: string;
    smtp_port: number;
    smtp_encryption: string;
    smtp_username: string | null;
    sent_folder: string;
    trash_folder: string;
    signature: string | null;
    is_active: boolean;
    has_smtp_password: boolean;
    has_imap_password: boolean;
};
const props = defineProps<{
    canAdminister: boolean;
    accounts: Account[];
    departments: { id: number; name: string }[];
    units: {
        id: number;
        name: string;
        members: { id: number; name: string }[];
        delegate_ids: number[];
    }[];
}>();
const show = ref(false),
    editing = ref<number | null>(null),
    testing = ref<number | null>(null);
const results = ref<
    Record<
        number,
        {
            ok: boolean;
            message: string;
            folders: { path: string; name: string }[];
        }
    >
>({});
const form = useForm({
    department_id: 0,
    name: '',
    address: '',
    imap_host: '',
    imap_port: 993,
    imap_encryption: 'ssl',
    imap_username: '',
    imap_password: '',
    smtp_host: '',
    smtp_port: 587,
    smtp_encryption: 'tls',
    smtp_username: '',
    smtp_password: '',
    use_imap_credentials: true,
    sent_folder: 'Sent',
    trash_folder: 'Trash',
    signature: '',
    is_active: true,
});
function open(account?: Account): void {
    form.reset();
    form.clearErrors();
    editing.value = account?.id ?? null;
    if (account) {
        Object.assign(form, {
            department_id: account.department_id,
            name: account.name,
            address: account.address,
            imap_host: account.imap_host,
            imap_port: account.imap_port,
            imap_encryption: account.imap_encryption,
            imap_username: account.imap_username,
            smtp_host: account.smtp_host,
            smtp_port: account.smtp_port,
            smtp_encryption: account.smtp_encryption,
            smtp_username: account.smtp_username ?? '',
            use_imap_credentials:
                !account.has_smtp_password && !account.smtp_username,
            sent_folder: account.sent_folder,
            trash_folder: account.trash_folder,
            signature: account.signature ?? '',
            is_active: account.is_active,
        });
    }
    show.value = true;
}
function close(): void {
    if (form.processing) return;
    show.value = false;
    form.imap_password = '';
    form.smtp_password = '';
}
function save(): void {
    const options = { preserveScroll: true, onSuccess: () => close() };
    if (editing.value)
        form.put(route('email.accounts.update', editing.value), options);
    else form.post(route('email.accounts.store'), options);
}
async function test(account: Account): Promise<void> {
    testing.value = account.id;
    try {
        const { data } = await axios.post(
            route('email.accounts.test', account.id),
        );
        results.value[account.id] = {
            ok: true,
            message: data.message,
            folders: data.folders,
        };
    } catch {
        results.value[account.id] = {
            ok: false,
            message:
                'اتصال تأیید نشد. میزبان، درگاه، نام کاربری، رمز و گواهی سرور را بررسی کنید؛ ایمیلی ارسال نشده است.',
            folders: [],
        };
    } finally {
        testing.value = null;
    }
}
</script>
<template>
    <EmailLayout
        title="تنظیمات ایمیل واحدها"
        description="حساب‌های واحد و افرادی که اجازهٔ کار با صندوق را دارند، جداگانه مدیریت می‌شوند."
    >
        <section v-if="canAdminister" class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold">حساب‌های ایمیل</h2>
                <button
                    class="min-h-11 rounded-xl bg-indigo-700 px-5 text-sm font-semibold text-white"
                    @click="open()"
                >
                    افزودن حساب واحد
                </button>
            </div>
            <p
                class="rounded-xl bg-indigo-50 p-4 text-sm leading-7 text-indigo-900"
            >
                مدیریت تنظیمات حساب به‌تنهایی دسترسی به محتوای صندوق نمی‌دهد؛
                محتوا برای مدیر همان واحد و مسئولان تعیین‌شده است.
            </p>
            <div v-if="accounts.length" class="grid gap-4 lg:grid-cols-2">
                <article
                    v-for="account in accounts"
                    :key="account.id"
                    class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <div class="flex justify-between gap-3">
                        <div>
                            <h3 class="font-bold">{{ account.name }}</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ account.department.name }}
                            </p>
                        </div>
                        <span
                            class="h-fit rounded-full px-3 py-1 text-xs"
                            :class="
                                account.is_active
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-slate-100 text-slate-500'
                            "
                            >{{ account.is_active ? 'فعال' : 'غیرفعال' }}</span
                        >
                    </div>
                    <p
                        dir="ltr"
                        class="break-all text-right text-sm font-semibold text-indigo-700"
                    >
                        {{ account.address }}
                    </p>
                    <div class="flex gap-3">
                        <button
                            class="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold"
                            @click="open(account)"
                        >
                            ویرایش تنظیمات</button
                        ><button
                            :disabled="testing !== null"
                            class="min-h-11 rounded-xl border border-indigo-200 px-4 text-sm font-semibold text-indigo-700 disabled:opacity-50"
                            @click="test(account)"
                        >
                            {{
                                testing === account.id
                                    ? 'در حال بررسی…'
                                    : 'آزمون ارتباط'
                            }}
                        </button>
                    </div>
                    <div
                        v-if="results[account.id]"
                        role="status"
                        class="rounded-xl p-3 text-sm leading-7"
                        :class="
                            results[account.id].ok
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-rose-50 text-rose-800'
                        "
                    >
                        {{ results[account.id].message }}
                        <p
                            v-if="results[account.id].folders.length"
                            class="mt-2 break-all"
                            dir="ltr"
                        >
                            {{
                                results[account.id].folders
                                    .map((folder) => folder.path)
                                    .join(' · ')
                            }}
                        </p>
                    </div>
                </article>
            </div>
            <p
                v-else
                class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500"
            >
                هنوز حسابی ثبت نشده است؛ ابتدا حساب ایمیل یکی از واحدها را اضافه
                کنید.
            </p>
        </section>
        <section v-if="units.length" class="space-y-4">
            <h2 class="text-lg font-bold">دسترسی واحدهای من</h2>
            <EmailDelegates v-for="unit in units" :key="unit.id" :unit="unit" />
        </section>
        <p
            v-else-if="!canAdminister"
            class="rounded-xl bg-slate-50 p-5 text-sm text-slate-600"
        >
            تنظیم حساب را مدیر سامانه و تعیین مسئولان را مدیر واحد انجام می‌دهد.
        </p>
        <Modal :show="show" @close="close"
            ><form
                class="max-h-[85vh] overflow-y-auto p-5 sm:p-7"
                @submit.prevent="save"
            >
                <div class="mb-6 flex items-center justify-between">
                    <h2 class="text-lg font-bold">
                        {{ editing ? 'ویرایش حساب ایمیل' : 'حساب ایمیل جدید' }}
                    </h2>
                    <button
                        type="button"
                        class="min-h-10 rounded-lg px-3 text-sm text-slate-600"
                        @click="close"
                    >
                        بستن
                    </button>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold"
                        >واحد<select
                            v-model.number="form.department_id"
                            required
                            :disabled="!!editing"
                            class="mt-2 w-full rounded-xl border-slate-300"
                        >
                            <option :value="0" disabled>انتخاب واحد</option>
                            <option
                                v-for="unit in departments"
                                :key="unit.id"
                                :value="unit.id"
                            >
                                {{ unit.name }}
                            </option>
                        </select></label
                    ><label class="text-sm font-semibold"
                        >نام نمایشی<input
                            v-model="form.name"
                            required
                            maxlength="150"
                            class="mt-2 w-full rounded-xl border-slate-300" /></label
                    ><label class="text-sm font-semibold sm:col-span-2"
                        >نشانی ایمیل<input
                            v-model="form.address"
                            required
                            type="email"
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left"
                    /></label>
                </div>
                <fieldset
                    class="mt-6 grid gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2"
                >
                    <legend class="px-2 font-bold text-slate-800">
                        دریافت؛ IMAP
                    </legend>
                    <label class="text-sm"
                        >میزبان<input
                            v-model="form.imap_host"
                            required
                            dir="ltr"
                            placeholder="mail.example.com"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ><label class="text-sm"
                        >درگاه<PersianNumberInput
                            v-model="form.imap_port"
                            required
                            :min="1"
                            :max="65535"
                            class="mt-2 w-full rounded-xl border-slate-300" /></label
                    ><label class="text-sm"
                        >ارتباط امن<select
                            v-model="form.imap_encryption"
                            class="mt-2 w-full rounded-xl border-slate-300"
                        >
                            <option value="ssl">SSL/TLS</option>
                            <option value="tls">STARTTLS</option>
                        </select></label
                    ><label class="text-sm"
                        >نام کاربری<input
                            v-model="form.imap_username"
                            required
                            dir="ltr"
                            autocomplete="off"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ><label class="text-sm sm:col-span-2"
                        >رمز ورود<input
                            v-model="form.imap_password"
                            type="password"
                            :required="!editing"
                            autocomplete="new-password"
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left"
                        /><span
                            v-if="editing"
                            class="mt-1 block text-xs text-slate-500"
                            >خالی بماند، رمز قبلی حفظ می‌شود.</span
                        ></label
                    >
                </fieldset>
                <fieldset
                    class="mt-5 grid gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2"
                >
                    <legend class="px-2 font-bold text-slate-800">
                        ارسال؛ SMTP
                    </legend>
                    <label class="text-sm"
                        >میزبان<input
                            v-model="form.smtp_host"
                            required
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ><label class="text-sm"
                        >درگاه<PersianNumberInput
                            v-model="form.smtp_port"
                            required
                            :min="1"
                            :max="65535"
                            class="mt-2 w-full rounded-xl border-slate-300" /></label
                    ><label class="text-sm"
                        >ارتباط امن<select
                            v-model="form.smtp_encryption"
                            class="mt-2 w-full rounded-xl border-slate-300"
                        >
                            <option value="tls">STARTTLS</option>
                            <option value="ssl">SSL/TLS</option>
                        </select></label
                    ><label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="form.use_imap_credentials"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />اطلاعات ورود مانند IMAP است</label
                    ><template v-if="!form.use_imap_credentials"
                        ><label class="text-sm"
                            >نام کاربری SMTP<input
                                v-model="form.smtp_username"
                                dir="ltr"
                                autocomplete="off"
                                class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                        ><label class="text-sm"
                            >رمز SMTP<input
                                v-model="form.smtp_password"
                                type="password"
                                dir="ltr"
                                autocomplete="new-password"
                                class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ></template>
                </fieldset>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="text-sm"
                        >پوشهٔ ارسالی روی سرور<input
                            v-model="form.sent_folder"
                            required
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ><label class="text-sm"
                        >پوشهٔ حذف‌شده‌ها روی سرور<input
                            v-model="form.trash_folder"
                            required
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left" /></label
                    ><label class="text-sm sm:col-span-2"
                        >امضای پیام‌ها<textarea
                            v-model="form.signature"
                            rows="3"
                            maxlength="3000"
                            class="mt-2 w-full rounded-xl border-slate-300"
                        /></label
                    ><label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="form.is_active"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />حساب فعال باشد</label
                    >
                </div>
                <p class="mt-4 text-xs leading-6 text-slate-500">
                    نام پوشه‌ها باید مطابق سرور باشد؛ پس از ذخیره، با «آزمون
                    ارتباط» فهرست پوشه‌ها را ببینید. گواهی معتبر سرور الزامی
                    است.
                </p>
                <ul
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="mt-4 space-y-2 rounded-xl bg-rose-50 p-4 text-sm text-rose-800"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        class="min-h-11 rounded-xl border border-slate-200 px-5"
                        @click="close"
                    >
                        انصراف</button
                    ><button
                        :disabled="form.processing"
                        class="min-h-11 rounded-xl bg-indigo-700 px-6 font-semibold text-white disabled:opacity-50"
                    >
                        {{ form.processing ? 'در حال ذخیره…' : 'ذخیره حساب' }}
                    </button>
                </div>
            </form></Modal
        >
    </EmailLayout>
</template>
