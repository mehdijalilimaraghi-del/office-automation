<script setup lang="ts">
import { computed, ref, onBeforeUnmount } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import EmailLayout from '@/Components/EmailLayout.vue';
import CorrespondenceRichTextEditor from '@/Components/CorrespondenceRichTextEditor.vue';
import type { EmailAccount, EmailDraft } from '@/types/email';
const props = defineProps<{
    account: EmailAccount;
    draft: EmailDraft | null;
}>();
const escape = (text: string): string =>
    text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\n/g, '<br>');
const form = useForm({
    subject: props.draft?.subject ?? '',
    body:
        props.draft?.body ??
        '<p><br></p><p>' + escape(props.account.signature ?? '') + '</p>',
    to: props.draft?.recipients.to.join(', ') ?? '',
    cc: props.draft?.recipients.cc.join(', ') ?? '',
    bcc: props.draft?.recipients.bcc.join(', ') ?? '',
    revision: props.draft?.revision ?? 1,
    attachments: [] as File[],
    remove_attachment_ids: [] as number[],
});
const readOnly = computed(
        () => !!props.draft && props.draft.status !== 'draft',
    ),
    action = ref(''),
    imagesProcessing = ref(false),
    showCopies = ref(!!form.cc || !!form.bcc);
const clientError = computed(() =>
    form.attachments.length +
        (props.draft?.attachments.filter(
            (file) => !form.remove_attachment_ids.includes(file.id),
        ).length ?? 0) >
    10
        ? 'حداکثر ۱۰ پیوست قابل ثبت است.'
        : '',
);
let saving = false;
const stopGuard = router.on('before', (event) => {
    if (
        form.isDirty &&
        !saving &&
        !action.value &&
        !window.confirm(
            'تغییرات ذخیره نشده‌اند. بدون ذخیره از این صفحه خارج شوید؟',
        )
    )
        event.preventDefault();
});
function beforeUnload(event: BeforeUnloadEvent): void {
    if (form.isDirty) {
        event.preventDefault();
        event.returnValue = '';
    }
}
window.addEventListener('beforeunload', beforeUnload);
onBeforeUnmount(() => {
    stopGuard();
    window.removeEventListener('beforeunload', beforeUnload);
});
function save(): void {
    if (imagesProcessing.value) return;
    saving = true;
    const options = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.attachments = [];
            form.remove_attachment_ids = [];
            form.revision = props.draft?.revision ?? 1;
            form.defaults();
        },
        onFinish: () => (saving = false),
    };
    if (props.draft)
        form.transform((data) => ({ ...data, _method: 'put' })).post(
            route('email.drafts.update', props.draft.id),
            options,
        );
    else form.post(route('email.drafts.store', props.account.id), options);
}
function choose(event: Event): void {
    const input = event.target as HTMLInputElement;
    const incoming = Array.from(input.files ?? []);
    form.attachments.push(
        ...incoming.filter(
            (file) =>
                !form.attachments.some(
                    (old) =>
                        old.name === file.name &&
                        old.size === file.size &&
                        old.lastModified === file.lastModified,
                ),
        ),
    );
    input.value = '';
}
function remove(id: number): void {
    const index = form.remove_attachment_ids.indexOf(id);
    if (index >= 0) form.remove_attachment_ids.splice(index, 1);
    else form.remove_attachment_ids.push(id);
}
function send(): void {
    if (!props.draft || form.isDirty || imagesProcessing.value) return;
    if (
        !window.confirm(
            'ایمیل از حساب این واحد برای گیرندگان مشخص‌شده ارسال شود؟',
        )
    )
        return;
    action.value = 'send';
    router.post(
        route('email.drafts.send', props.draft.id),
        { revision: props.draft.revision, confirmed: true },
        { preserveScroll: true, onFinish: () => (action.value = '') },
    );
}
function deleteDraft(): void {
    if (
        !props.draft ||
        !window.confirm('پیش‌نویس و فایل‌های همراه آن از سامانه حذف شوند؟')
    )
        return;
    action.value = 'delete';
    router.delete(route('email.drafts.destroy', props.draft.id), {
        data: { confirmed: true },
    });
}
</script>
<template>
    <EmailLayout
        :title="draft?.status === 'sent' ? 'پیام ارسال‌شده' : 'نگارش ایمیل'"
        :description="account.name + ' — ' + account.address"
        ><div class="flex flex-wrap items-center justify-between gap-3">
            <Link
                :href="route('email.index', { account: account.id })"
                class="min-h-11 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >بازگشت به صندوق</Link
            >
            <p class="text-xs text-slate-500">
                پیش‌نویس‌ها در سامانه ذخیره می‌شوند؛ ارسال، اقدام جداگانه است.
            </p>
        </div>
        <p
            v-if="
                draft?.status === 'needs_review' || draft?.status === 'sending'
            "
            role="alert"
            class="rounded-xl bg-amber-50 p-5 text-sm leading-7 text-amber-900"
        >
            {{
                draft.status === 'sending'
                    ? 'ارسال آغاز شده است؛ این صفحه را برای پیگیری تازه‌سازی کنید.'
                    : 'نتیجهٔ ارسال مشخص نیست؛ برای جلوگیری از ارسال تکراری، پیام خودکار دوباره ارسال نمی‌شود. ابتدا صندوق ارسالی سرور را بررسی کنید.'
            }}
        </p>
        <div
            v-if="draft?.status === 'sent'"
            role="status"
            class="rounded-xl bg-emerald-50 p-5 text-sm leading-7 text-emerald-900"
        >
            سرور SMTP پیام را پذیرفته است؛ این وضعیت تأیید خواندن یا تحویل نهایی
            به گیرنده نیست.<template v-if="!draft.sent_copy_saved"
                ><p>ذخیرهٔ نسخه در پوشهٔ ارسالی تأیید نشده است.</p>
                <button
                    class="mt-2 rounded-lg border border-emerald-200 px-3 py-2 font-semibold"
                    @click="
                        router.post(route('email.drafts.sent-copy', draft.id))
                    "
                >
                    همگام‌سازی نسخهٔ ارسالی؛ بدون ارسال دوباره
                </button></template
            >
        </div>
        <form
            class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7"
            @submit.prevent="save"
        >
            <fieldset
                :disabled="readOnly || form.processing || !!action"
                class="min-w-0 space-y-5"
            >
                <div class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">
                    از: <bdi class="font-semibold">{{ account.address }}</bdi>
                </div>
                <label class="block text-sm font-semibold"
                    >گیرنده<textarea
                        v-model="form.to"
                        dir="ltr"
                        rows="2"
                        placeholder="user@example.com, another@example.com"
                        class="mt-2 w-full rounded-xl border-slate-300 text-left text-sm"
                    /><span
                        class="mt-1 block text-xs font-normal text-slate-500"
                        >نشانی‌ها را با ویرگول جدا کنید.</span
                    ></label
                ><button
                    v-if="!readOnly"
                    type="button"
                    class="text-xs font-semibold text-indigo-700"
                    @click="showCopies = !showCopies"
                >
                    {{
                        showCopies
                            ? 'بستن رونوشت‌ها'
                            : 'افزودن رونوشت و رونوشت مخفی'
                    }}
                </button>
                <div v-show="showCopies" class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold"
                        >رونوشت (CC)<textarea
                            v-model="form.cc"
                            rows="2"
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left text-sm"
                        /></label
                    ><label class="text-sm font-semibold"
                        >رونوشت مخفی (BCC)<textarea
                            v-model="form.bcc"
                            rows="2"
                            dir="ltr"
                            class="mt-2 w-full rounded-xl border-slate-300 text-left text-sm"
                        />
                    </label>
                </div>
                <label class="block text-sm font-semibold"
                    >موضوع<input
                        v-model="form.subject"
                        maxlength="255"
                        class="mt-2 w-full rounded-xl border-slate-300" /></label
                ><CorrespondenceRichTextEditor
                    v-model="form.body"
                    label="متن ایمیل"
                    :disabled="readOnly || form.processing"
                    @processing="imagesProcessing = $event"
                />
                <section class="space-y-3 border-t border-slate-100 pt-5">
                    <h3 class="text-sm font-bold">پیوست‌ها</h3>
                    <template v-if="!readOnly"
                        ><p class="text-xs leading-6 text-slate-500">
                            حداکثر ۱۰ فایل با حجم مجموع ۲۰ مگابایت. تصویرهای
                            داخل متن همراه ایمیل ارسال می‌شوند.
                        </p>
                        <input
                            type="file"
                            multiple
                            aria-label="افزودن فایل پیوست"
                            class="block max-w-full text-sm text-slate-600 file:ml-3 file:rounded-xl file:border-0 file:bg-indigo-50 file:px-4 file:py-3 file:text-indigo-700"
                            @change="choose"
                    /></template>
                    <ul class="divide-y rounded-xl border border-slate-200">
                        <li
                            v-for="file in draft?.attachments ?? []"
                            :key="file.id"
                            class="flex items-center justify-between gap-3 p-3 text-sm"
                            :class="
                                form.remove_attachment_ids.includes(file.id)
                                    ? 'bg-rose-50 text-rose-500 line-through'
                                    : ''
                            "
                        >
                            <a
                                :href="
                                    route('email.drafts.attachment', {
                                        draft: draft!.id,
                                        attachment: file.id,
                                    })
                                "
                                class="min-w-0 truncate text-indigo-700"
                                >{{ file.name }}</a
                            ><button
                                v-if="!readOnly"
                                type="button"
                                class="min-h-10 shrink-0 px-3 text-xs text-rose-700"
                                @click="remove(file.id)"
                            >
                                {{
                                    form.remove_attachment_ids.includes(file.id)
                                        ? 'برگرداندن'
                                        : 'حذف از پیش‌نویس'
                                }}
                            </button>
                        </li>
                        <li
                            v-for="(file, index) in form.attachments"
                            :key="index"
                            class="flex items-center justify-between gap-3 p-3 text-sm"
                        >
                            <span class="min-w-0 truncate">{{ file.name }}</span
                            ><button
                                type="button"
                                class="min-h-10 px-3 text-xs text-rose-700"
                                @click="form.attachments.splice(index, 1)"
                            >
                                حذف
                            </button>
                        </li>
                    </ul>
                </section>
            </fieldset>
            <p
                v-if="clientError"
                role="alert"
                class="mt-3 text-sm text-rose-700"
            >
                {{ clientError }}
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
            <p
                v-if="form.isDirty && !readOnly"
                class="mt-4 text-xs text-amber-700"
            >
                تغییرات ذخیره‌نشده دارید؛ قبل از ارسال، پیش‌نویس را ذخیره کنید.
            </p>
            <p
                v-if="form.progress"
                role="status"
                class="mt-3 text-xs text-indigo-700"
            >
                بارگذاری فایل‌ها: {{ form.progress.percentage }}٪
            </p>
            <div
                v-if="!readOnly"
                class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t pt-5"
            >
                <button
                    v-if="draft"
                    type="button"
                    class="min-h-11 rounded-xl px-4 text-sm text-rose-700"
                    @click="deleteDraft"
                >
                    حذف پیش‌نویس سامانه
                </button>
                <div class="mr-auto flex gap-3">
                    <button
                        :disabled="
                            form.processing ||
                            imagesProcessing ||
                            !!clientError ||
                            !!action
                        "
                        class="min-h-12 rounded-xl border border-indigo-200 px-5 text-sm font-semibold text-indigo-700 disabled:opacity-40"
                    >
                        {{
                            form.processing ? 'در حال ذخیره…' : 'ذخیره پیش‌نویس'
                        }}</button
                    ><button
                        type="button"
                        :disabled="
                            !draft ||
                            form.isDirty ||
                            form.processing ||
                            imagesProcessing ||
                            !!action ||
                            !form.to.trim() ||
                            !form.subject.trim()
                        "
                        class="min-h-12 rounded-xl bg-indigo-700 px-6 text-sm font-bold text-white disabled:opacity-40"
                        @click="send"
                    >
                        {{
                            action === 'send' ? 'در حال ارسال…' : 'ارسال ایمیل'
                        }}
                    </button>
                </div>
            </div>
        </form></EmailLayout
    >
</template>
