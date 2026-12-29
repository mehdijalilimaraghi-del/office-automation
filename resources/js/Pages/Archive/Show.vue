<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";
import ArchiveVisibilityFields from '@/Components/ArchiveVisibilityFields.vue';
import JalaliDatePicker from '@/Components/JalaliDatePicker.vue';
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

type Action = 'move' | 'request' | 'approve' | 'reject' | 'checkout' | 'return';
interface CustodyEvent {
    id: number; action: Action; location: string | null; recipient: string | null;
    approval_required: boolean; due_on: string | null; note: string | null; created_at: string; actor: { name: string } | null;
}
const actions: Record<Action, string> = {
    move: 'جابه‌جایی داخلی', request: 'درخواست خروج', approve: 'تأیید خروج',
    reject: 'رد یا لغو خروج', checkout: 'تحویل اصل مدرک', return: 'بازگشت اصل مدرک',
};
const props = defineProps<{
    record: { id: number; title: string; description: string | null; document_type: string; archive_kind: string; archive_location: string | null; archive_visibility: string; central: boolean };
    versions: { version_number: number; original_name: string; created_at: string }[];
    canUpdate: boolean;
    custodyUsers: { id: number; name: string }[];
    correspondenceFiles: { id: number; purpose: string; original_name: string; size: number }[];
    visibilityManagement: { departments: { id: number; name: string }[]; roles: { id: number; name: string }[]; selectedDepartments: (number | string)[]; selectedRoles: (number | string)[] } | null;
    accessManagement: {
        grants: { id: number; user_id: number; access_level: 'view' | 'edit'; user: { name: string } | null }[];
        users: { id: number; name: string }[];
    } | null;
    locations: string[];
    references: { type: 'correspondence' | 'task' | 'workflow'; id: number; title: string | null; url: string | null }[];
    custody: { data: CustodyEvent[]; prev_page_url: string | null; next_page_url: string | null } | null;
    custodyCurrent: Pick<CustodyEvent, 'action' | 'recipient' | 'due_on' | 'approval_required'> | null;
}>();

const availableActions = computed<Action[]>(() => {
    switch (props.custodyCurrent?.action) {
        case 'request': return props.custodyCurrent.approval_required ? ['approve', 'reject'] : ['checkout', 'reject'];
        case 'approve': return ['checkout', 'reject'];
        case 'checkout': return ['return'];
        default: return ['move', 'request'];
    }
});
const recipientKind = ref('internal');
const custodyForm = useForm({ recipient_user_id: '' as string | number, action: '' as Action | '', location: '', recipient: '', due_on: null as string | null, note: '' });
function saveCustody(): void {
    if (recipientKind.value === 'internal') custodyForm.recipient = '';
    else custodyForm.recipient_user_id = '';
    custodyForm.post(route('archive.custody.store', props.record.id), {
        preserveScroll: true,
        onSuccess: () => custodyForm.reset(),
    });
}
const dateFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });
function formatDate(value: string): string {
    return dateFormatter.format(new Date(value));
}

const referenceTypes = { correspondence: 'مکاتبه', task: 'دستورکار', workflow: 'گردش کار' };
const referenceForm = useForm({ target_type: 'correspondence', target_id: '' as string | number });
function saveReference(): void {
    referenceForm.post(route('archive.references.store', props.record.id), {
        preserveScroll: true,
        onSuccess: () => referenceForm.reset('target_id'),
    });
}

const scopeLabels: Record<string, string> = {
    department: 'واحد مرتبط با سند', organization: 'کل سازمان',
    selected: 'واحدها یا نقش‌های منتخب', restricted: 'افراد مشخص',
};
const visibilityForm = useForm({
    archive_visibility: props.record.archive_visibility,
    audience_departments: props.visibilityManagement?.selectedDepartments.map(Number) ?? [],
    audience_roles: props.visibilityManagement?.selectedRoles.map(Number) ?? [],
});
function saveVisibility(): void {
    visibilityForm.put(route('archive.visibility.update', props.record.id), { preserveScroll: true });
}

const accessForm = useForm({ user_id: '' as string | number, access_level: 'view' });
const revokeForm = useForm({});
function saveAccess(): void {
    accessForm.put(route('archive.access.update', props.record.id), {
        preserveScroll: true,
        onSuccess: () => accessForm.reset(),
    });
}
function revokeAccess(userId: number): void {
    revokeForm.delete(route('archive.access.destroy', { document: props.record.id, user: userId }), { preserveScroll: true });
}

const form = useForm({ file: null as File | null });
function save(event: Event): void {
    const element = event.currentTarget as HTMLFormElement;
    form.post(route('archive.versions.store', props.record.id), {
        preserveScroll: true,
        onSuccess: () => { form.reset(); element.reset(); },
    });
}
</script>

<template>
    <Head :title="record.title" />
    <AuthenticatedLayout>
        <template #header><h1 class="text-xl font-semibold">{{ record.title }}</h1></template>
        <div dir="rtl" class="mx-auto grid max-w-4xl gap-4 p-4 sm:p-6">
            <Link :href="route('archive.index')" class="text-indigo-700 hover:underline">بازگشت به آرشیو</Link>
            <section class="space-y-2 rounded-xl border bg-white p-4">
                <div class="flex flex-wrap gap-2 text-xs"><span class="rounded-md bg-indigo-50 px-2 py-1 text-indigo-700">{{ record.central ? 'بایگانی مرکزی سازمان' : 'بایگانی واحد' }}</span><span class="rounded-md bg-slate-100 px-2 py-1 text-slate-600">مشاهده: {{ scopeLabels[record.archive_visibility] }}</span></div>
                <p>{{ record.document_type }} · {{ record.archive_kind === 'physical' ? 'مدرک فیزیکی' : 'مدرک دیجیتال' }}</p>
                <p v-if="record.archive_location">محل نگهداری اصل: {{ record.archive_location }}</p>
                <p v-if="record.description" class="whitespace-pre-wrap">{{ record.description }}</p>
            </section>
            <section class="space-y-3 rounded-xl border bg-white p-4">
                <h2 class="font-semibold">نسخه‌های مدرک</h2>
                <ul class="divide-y">
                    <li v-for="version in versions" :key="version.version_number" class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <span>نسخه {{ version.version_number }} · <bdi>{{ version.original_name }}</bdi></span>
                        <a :href="route('documents.download', { document: record.id, version: version.version_number })" class="text-indigo-700 hover:underline">دریافت نسخه {{ version.version_number }}</a>
                    </li>
                </ul>
                <form v-if="canUpdate" class="flex flex-wrap items-end gap-3 border-t pt-3" @submit.prevent="save">
                    <label class="grid gap-1">فایل نسخه جدید
                        <span class="flex max-w-full items-center gap-3 rounded-lg border border-slate-300 p-2 focus-within:ring-2 focus-within:ring-indigo-500">
                            <span class="shrink-0 rounded-md bg-slate-100 px-3 py-2 text-sm font-semibold text-slate-700">انتخاب فایل</span>
                            <bdi class="min-w-0 truncate text-sm text-slate-500">{{ form.file?.name ?? 'فایلی انتخاب نشده است' }}</bdi>
                            <input type="file" required class="sr-only" @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null" />
                        </span>
                    </label>
                    <button type="submit" :disabled="form.processing" class="rounded-md bg-indigo-700 px-4 py-2 text-white disabled:opacity-60">
                        {{ form.processing ? 'در حال ذخیره…' : 'ذخیره نسخه جدید' }}
                    </button>
                    <p v-if="form.errors.file" role="alert" class="w-full text-sm text-red-700">{{ form.errors.file }}</p>
                </form>
            </section>
            <section class="space-y-3 rounded-xl border bg-white p-4">
                <h2 class="font-semibold">سوابق مرتبط</h2>
                <ul v-if="references.length" class="divide-y">
                    <li v-for="reference in references" :key="reference.type + '-' + reference.id" class="py-2">
                        <Link v-if="reference.url" :href="reference.url" class="text-indigo-700 hover:underline">
                            {{ referenceTypes[reference.type] }} {{ reference.id }} · {{ reference.title }}
                        </Link>
                        <span v-else>{{ referenceTypes[reference.type] }} {{ reference.id }} · {{ reference.title }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-600">سابقه مرتبطی برای نمایش وجود ندارد.</p>
                <form v-if="canUpdate" class="flex flex-wrap items-end gap-3 border-t pt-3" @submit.prevent="saveReference">
                    <label class="grid gap-1">نوع سابقه
                        <select v-model="referenceForm.target_type" class="rounded-md border p-2">
                            <option v-for="(label, type) in referenceTypes" :key="type" :value="type">{{ label }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1">شناسه سابقه
                        <PersianNumberInput v-model="referenceForm.target_id" :min="1" required class="w-36 rounded-md border p-2" />
                    </label>
                    <button type="submit" :disabled="referenceForm.processing" class="rounded-md bg-indigo-700 px-4 py-2 text-white disabled:opacity-60">ثبت پیوند</button>
                    <ul v-if="referenceForm.hasErrors" role="alert" class="w-full text-sm text-red-700">
                        <li v-for="(error, field) in referenceForm.errors" :key="field">{{ error }}</li>
                    </ul>
                </form>
            </section>
            <section v-if="correspondenceFiles.length" class="space-y-3 rounded-xl border bg-white p-4">
                <h2 class="font-semibold">فایل‌های نامه مبدأ</h2>
                <ul class="divide-y">
                    <li v-for="file in correspondenceFiles" :key="file.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0"><bdi class="break-all text-sm font-medium">{{ file.original_name }}</bdi><p class="mt-1 text-xs text-slate-500">{{ file.purpose === 'correspondence_original' ? 'اصل نامه' : 'پیوست نامه' }}</p></div>
                        <a :href="route('archive.correspondence-files.download', { document: record.id, file: file.id })" class="text-sm font-semibold text-indigo-700 hover:underline">دریافت فایل</a>
                    </li>
                </ul>
            </section>
            <section v-if="accessManagement" class="space-y-3 rounded-xl border bg-white p-4">
                <h2 class="font-semibold">دسترسی به این مدرک</h2>
                <form v-if="visibilityManagement" class="space-y-4 rounded-xl border p-4" @submit.prevent="saveVisibility">
                    <ArchiveVisibilityFields v-model:scope="visibilityForm.archive_visibility" v-model:department-ids="visibilityForm.audience_departments" v-model:role-ids="visibilityForm.audience_roles"
                        :departments="visibilityManagement.departments" :roles="visibilityManagement.roles" />
                    <ul v-if="visibilityForm.hasErrors" role="alert" class="text-sm text-red-700"><li v-for="(error, key) in visibilityForm.errors" :key="key">{{ error }}</li></ul>
                    <button type="submit" :disabled="visibilityForm.processing" class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">{{ visibilityForm.processing ? 'در حال ذخیره…' : 'ذخیره دامنه مشاهده' }}</button>
                </form>
                <h3 class="pt-3 text-sm font-semibold">دسترسی مستقیم افراد</h3>
                <p class="text-sm text-slate-600">اسناد عادی برای اعضای واحد مرتبط قابل مشاهده‌اند. برای سند محدود، مشاهده را به افراد مشخص واگذار کنید. واگذاری ویرایش به مجوز ویرایش اسناد در نقش کاربر نیاز دارد.</p>
                <ul v-if="accessManagement.grants.length" class="divide-y">
                    <li v-for="grant in accessManagement.grants" :key="grant.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ grant.user?.name }} · {{ grant.access_level === 'edit' ? 'ویرایش' : 'مشاهده' }}</span>
                        <button type="button" :disabled="revokeForm.processing" class="text-red-700 hover:underline disabled:opacity-60"
                            :aria-label="'لغو دسترسی ' + (grant.user?.name ?? '')" @click="revokeAccess(grant.user_id)">لغو دسترسی</button>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-600">هنوز دسترسی مستقیمی واگذار نشده است.</p>
                <form class="flex flex-wrap items-end gap-3 border-t pt-3" @submit.prevent="saveAccess">
                    <label class="grid gap-1">کاربر
                        <select v-model="accessForm.user_id" required class="rounded-md border p-2">
                            <option value="">انتخاب کاربر</option>
                            <option v-for="user in accessManagement.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1">سطح دسترسی
                        <select v-model="accessForm.access_level" class="rounded-md border p-2">
                            <option value="view">مشاهده</option><option value="edit">ویرایش</option>
                        </select>
                    </label>
                    <button type="submit" :disabled="accessForm.processing" class="rounded-md bg-indigo-700 px-4 py-2 text-white disabled:opacity-60">ذخیره دسترسی</button>
                    <ul v-if="accessForm.hasErrors" role="alert" class="w-full text-sm text-red-700">
                        <li v-for="(error, field) in accessForm.errors" :key="field">{{ error }}</li>
                    </ul>
                </form>
            </section>
            <section v-if="custody" class="space-y-3 rounded-xl border bg-white p-4">
                <h2 class="font-semibold">گردش اصل مدرک</h2>
                <p v-if="custodyCurrent?.action === 'checkout'" class="text-amber-800">
                    اصل مدرک نزد {{ custodyCurrent.recipient }} است.
                    <template v-if="custodyCurrent.due_on"> موعد بازگشت {{ formatDate(custodyCurrent.due_on) }}</template>
                </p>
                <ul v-if="custody.data.length" class="divide-y">
                    <li v-for="event in custody.data" :key="event.id" class="grid gap-1 py-2">
                        <strong>{{ actions[event.action] }} · {{ event.actor?.name }}</strong>
                        <span>{{ formatDate(event.created_at) }} · {{ event.location }}</span>
                        <span v-if="event.recipient">تحویل‌گیرنده پیشنهادی یا ثبت‌شده: {{ event.recipient }}</span>
                        <span v-if="event.note">{{ event.note }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-600">هنوز رویدادی برای اصل مدرک ثبت نشده است.</p>
                <nav v-if="custody.prev_page_url || custody.next_page_url" aria-label="صفحه‌بندی رویدادها" class="flex gap-3">
                    <Link v-if="custody.prev_page_url" :href="custody.prev_page_url">صفحه قبل</Link>
                    <Link v-if="custody.next_page_url" :href="custody.next_page_url">صفحه بعد</Link>
                </nav>
                <form v-if="canUpdate" class="grid gap-3 border-t pt-3 sm:grid-cols-2" @submit.prevent="saveCustody">
                    <label class="grid gap-1">اقدام
                        <select v-model="custodyForm.action" class="rounded-md border p-2" required>
                            <option value="">انتخاب اقدام</option>
                            <option v-for="action in availableActions" :key="action" :value="action">{{ actions[action] }}</option>
                        </select>
                    </label>
                    <label v-if="['move', 'return'].includes(custodyForm.action)" class="grid gap-1">محل جدید
                        <select v-if="locations.length" v-model="custodyForm.location" required class="rounded-md border p-2">
                            <option value="">انتخاب محل</option>
                            <option v-for="location in locations" :key="location" :value="location">{{ location }}</option>
                        </select>
                        <input v-else v-model="custodyForm.location" maxlength="255" required class="rounded-md border p-2" />
                    </label>
                    <template v-if="custodyForm.action === 'request'">
                        <div class="grid gap-1" role="group" aria-label="تحویل‌گیرنده">
                            <select v-model="recipientKind" aria-label="نوع تحویل‌گیرنده" class="rounded-md border-slate-300"><option value="internal">کاربر داخل سازمان</option><option value="external">شخص یا سازمان بیرونی</option></select>
                            <select v-if="recipientKind === 'internal'" v-model="custodyForm.recipient_user_id" aria-label="کاربر تحویل‌گیرنده" required class="rounded-md border-slate-300"><option value="">انتخاب تحویل‌گیرنده</option><option v-for="user in custodyUsers" :key="user.id" :value="user.id">{{ user.name }}</option></select>
                            <input v-else v-model="custodyForm.recipient" aria-label="نام تحویل‌گیرنده بیرونی" maxlength="255" required placeholder="نام شخص یا سازمان بیرونی" class="rounded-md border p-2" />
                            <span class="text-xs leading-6 text-slate-500">یادآوری بازگشت برای مسئول بایگانی و تحویل‌گیرنده داخلی ارسال می‌شود؛ پیگیری تحویل بیرونی با مسئول بایگانی است.</span>
                        </div>
                        <div class="grid gap-1" role="group" aria-labelledby="archive-due-label">
                            <span id="archive-due-label">موعد بازگشت</span><JalaliDatePicker v-model="custodyForm.due_on" required />
                        </div>
                    </template>
                    <label v-if="custodyForm.action" class="grid gap-1">توضیح
                        <textarea v-model="custodyForm.note" maxlength="500" :required="['request', 'reject'].includes(custodyForm.action)" class="rounded-md border p-2" />
                    </label>
                    <ul v-if="custodyForm.hasErrors" role="alert" class="text-sm text-red-700 sm:col-span-2">
                        <li v-for="(error, field) in custodyForm.errors" :key="field">{{ error }}</li>
                    </ul>
                    <div class="sm:col-span-2">
                        <button type="submit" :disabled="custodyForm.processing || !custodyForm.action" class="rounded-md bg-indigo-700 px-4 py-2 text-white disabled:opacity-60">ثبت اقدام</button>
                    </div>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
