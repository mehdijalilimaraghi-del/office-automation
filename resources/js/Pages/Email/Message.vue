<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import EmailLayout from '@/Components/EmailLayout.vue';
import type { EmailAccount, MailMessage } from '@/types/email';
import { emailDate } from '@/types/email';
const props = defineProps<{
    account: EmailAccount;
    message: MailMessage;
    selection: { folder: string; uidvalidity: string; uid: number };
}>();
const busy = ref(''),
    error = ref(''),
    notice = ref('');
async function change(action: string): Promise<void> {
    if (busy.value) return;
    if (
        action === 'delete' &&
        !window.confirm(
            'این پیام برای همیشه از سرور ایمیل حذف شود؟ این کار برگشت‌پذیر نیست.',
        )
    )
        return;
    busy.value = action;
    error.value = '';
    try {
        const { data } = await axios.post(
            route('email.change', {
                account: props.account.id,
                uid: props.selection.uid,
            }),
            { ...props.selection, action, confirmed: true },
        );
        notice.value = data.message;
        if (['trash', 'delete', 'restore'].includes(action))
            router.visit(
                route('email.index', {
                    account: props.account.id,
                    folder: props.selection.folder,
                }),
            );
    } catch (e) {
        const errors = axios.isAxiosError(e)
            ? e.response?.data?.errors
            : undefined;
        error.value = errors
            ? String(Object.values(errors).flat()[0])
            : 'تغییر روی سرور تأیید نشد؛ صندوق را تازه‌سازی کنید.';
    } finally {
        busy.value = '';
    }
}
function reply(mode: string): void {
    if (busy.value) return;
    busy.value = mode;
    router.post(
        route('email.reply', {
            account: props.account.id,
            uid: props.selection.uid,
        }),
        { ...props.selection, mode },
        {
            onFinish: () => (busy.value = ''),
            onError: () =>
                (error.value =
                    'آماده‌سازی پیش‌نویس انجام نشد؛ دوباره تلاش کنید.'),
        },
    );
}
onMounted(() => {
    if (!props.message.seen) void change('read');
});
</script>
<template>
    <EmailLayout title="مشاهدهٔ ایمیل" :description="account.name"
        ><div class="flex flex-wrap items-center justify-between gap-3">
            <Link
                :href="
                    route('email.index', {
                        account: account.id,
                        folder: selection.folder,
                    })
                "
                class="min-h-11 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >بازگشت به صندوق</Link
            >
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="item in [
                        { mode: 'reply', label: 'پاسخ' },
                        { mode: 'reply_all', label: 'پاسخ به همه' },
                        { mode: 'forward', label: 'ارسال مجدد' },
                    ]"
                    :key="item.mode"
                    :disabled="!!busy"
                    class="min-h-11 rounded-xl bg-indigo-700 px-4 text-sm font-semibold text-white disabled:opacity-40"
                    @click="reply(item.mode)"
                >
                    {{ item.label }}
                </button>
            </div>
        </div>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl bg-rose-50 p-4 text-sm text-rose-800"
        >
            {{ error }}
        </p>
        <p
            v-if="notice"
            role="status"
            class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800"
        >
            {{ notice }}
        </p>
        <article
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <header class="space-y-4 border-b border-slate-100 p-5 sm:p-7">
                <div class="flex flex-wrap justify-between gap-3">
                    <h2 class="break-words text-xl font-bold">
                        {{ message.subject || 'بدون موضوع' }}
                    </h2>
                    <time class="text-xs text-slate-500">{{
                        emailDate(message.date)
                    }}</time>
                </div>
                <dl class="space-y-2 text-sm">
                    <div class="flex gap-3">
                        <dt class="w-16 shrink-0 text-slate-400">فرستنده</dt>
                        <dd class="break-all">
                            <span
                                v-for="person in message.from"
                                :key="person.address"
                                class="ml-3"
                                >{{ person.name }}
                                <bdi>{{ person.address }}</bdi></span
                            >
                        </dd>
                    </div>
                    <div class="flex gap-3">
                        <dt class="w-16 shrink-0 text-slate-400">گیرنده</dt>
                        <dd class="break-all">
                            <bdi
                                v-for="person in message.to"
                                :key="person.address"
                                class="ml-3"
                                >{{ person.address }}</bdi
                            >
                        </dd>
                    </div>
                    <div v-if="message.cc.length" class="flex gap-3">
                        <dt class="w-16 shrink-0 text-slate-400">رونوشت</dt>
                        <dd class="break-all">
                            <bdi
                                v-for="person in message.cc"
                                :key="person.address"
                                class="ml-3"
                                >{{ person.address }}</bdi
                            >
                        </dd>
                    </div>
                </dl>
                <div class="flex flex-wrap gap-2">
                    <button
                        :disabled="!!busy"
                        class="min-h-10 rounded-lg border px-3 text-xs text-slate-600 disabled:opacity-40"
                        @click="change('unread')"
                    >
                        علامت به‌عنوان خوانده‌نشده</button
                    ><template v-if="selection.folder === account.trash_folder"
                        ><button
                            :disabled="!!busy"
                            class="min-h-10 rounded-lg border px-3 text-xs text-indigo-700"
                            @click="change('restore')"
                        >
                            بازگردانی به دریافتی</button
                        ><button
                            :disabled="!!busy"
                            class="min-h-10 rounded-lg border border-rose-200 px-3 text-xs text-rose-700"
                            @click="change('delete')"
                        >
                            حذف دائمی از سرور
                        </button></template
                    ><button
                        v-else
                        :disabled="!!busy"
                        class="min-h-10 rounded-lg border border-rose-200 px-3 text-xs text-rose-700"
                        @click="change('trash')"
                    >
                        انتقال به حذف‌شده‌های سرور
                    </button>
                </div>
            </header>
            <p
                class="border-b bg-slate-50 px-5 py-3 text-xs leading-6 text-slate-500"
            >
                تصاویر بیرونی و محتوای فعال برای حفظ حریم خصوصی بارگیری
                نمی‌شوند. پیوندهای پیام در پایین متن قابل مشاهده‌اند.
            </p>
            <iframe
                :srcdoc="message.html"
                sandbox=""
                referrerpolicy="no-referrer"
                title="متن ایمیل"
                class="block h-[60vh] min-h-80 w-full border-0"
            />
            <section
                v-if="message.attachments.length"
                class="space-y-3 border-t p-5"
            >
                <h3 class="text-sm font-bold">فایل‌های پیوست</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <a
                        v-for="file in message.attachments"
                        :key="file.part"
                        :href="
                            route('email.attachment', {
                                account: account.id,
                                uid: selection.uid,
                                part: file.part,
                                folder: selection.folder,
                                uidvalidity: selection.uidvalidity,
                            })
                        "
                        class="flex min-h-14 items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:bg-indigo-50"
                        ><span class="min-w-0 truncate">{{ file.name }}</span
                        ><span class="shrink-0 text-xs text-indigo-700"
                            >دریافت · {{ Math.ceil(file.size / 1024) }} KB</span
                        ></a
                    >
                </div>
            </section>
            <section v-if="message.links.length" class="space-y-3 border-t p-5">
                <h3 class="text-sm font-bold">پیوندهای داخل پیام</h3>
                <a
                    v-for="(link, index) in message.links"
                    :key="index"
                    :href="link.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="block break-all text-sm text-indigo-700 underline"
                    >{{ link.text }} — <bdi>{{ link.url }}</bdi></a
                >
            </section>
        </article></EmailLayout
    >
</template>
