<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import EmailLayout from '@/Components/EmailLayout.vue';
import type { EmailAccount, MailSummary } from '@/types/email';
import { emailDate } from '@/types/email';
const props = defineProps<{
    accounts: EmailAccount[];
    canAdminister: boolean;
    canManageUnits: boolean;
}>();
const initial = new URLSearchParams(window.location.search);
const accountId = ref(
    props.accounts.find(
        (account) => account.id === Number(initial.get('account')),
    )?.id ??
        props.accounts[0]?.id ??
        0,
);
const account = computed(() =>
    props.accounts.find((item) => item.id === accountId.value),
);
const folders = ref<{ path: string; name: string }[]>([]),
    folder = ref(initial.get('folder') ?? 'INBOX'),
    mode = ref('remote'),
    q = ref(''),
    page = ref(1),
    lastPage = ref(1),
    total = ref(0),
    unseen = ref(0),
    validity = ref(''),
    busy = ref(false),
    error = ref(''),
    notice = ref('');
const items = ref<MailSummary[]>([]),
    drafts = ref<
        {
            id: number;
            subject: string;
            status: string;
            updated_at: string;
            error_code: string | null;
        }[]
    >([]);
let sequence = 0,
    folderSequence = 0;
const status: Record<string, string> = {
    draft: 'پیش‌نویس',
    sending: 'در حال ارسال',
    sent: 'تحویل به سرور ارسال',
    needs_review: 'نتیجهٔ ارسال نامشخص',
};
function folderName(path: string, name?: string): string {
    return path === 'INBOX'
        ? 'دریافتی'
        : path === account.value?.sent_folder
          ? 'ارسالی'
          : path === account.value?.trash_folder
            ? 'حذف‌شده‌ها'
            : (name ?? path);
}
async function load(poll = false): Promise<void> {
    if (!accountId.value) return;
    const serial = ++sequence;
    busy.value = true;
    if (!poll) error.value = '';
    try {
        if (mode.value === 'drafts') {
            const { data } = await axios.get(
                route('email.drafts.index', accountId.value),
                { params: { page: page.value } },
            );
            if (serial !== sequence) return;
            drafts.value = data.data;
            total.value = data.total;
            lastPage.value = data.last_page;
        } else {
            const { data } = await axios.get(
                route('email.messages', accountId.value),
                {
                    params: {
                        folder: folder.value,
                        page: page.value,
                        q: q.value,
                    },
                },
            );
            if (serial !== sequence) return;
            if (poll && data.unseen > unseen.value)
                notice.value = 'ایمیل تازه‌ای در صندوق دریافت شده است.';
            items.value = data.items;
            total.value = data.total;
            lastPage.value = data.last_page;
            validity.value = data.uidvalidity;
            unseen.value = data.unseen;
        }
    } catch (e) {
        if (serial !== sequence) return;
        const errors = axios.isAxiosError(e)
            ? e.response?.data?.errors
            : undefined;
        error.value = errors
            ? String(Object.values(errors).flat()[0])
            : 'دریافت اطلاعات صندوق انجام نشد. ارتباط را بررسی و دوباره تلاش کنید.';
    } finally {
        if (serial === sequence) busy.value = false;
    }
}
watch(
    accountId,
    async () => {
        ++sequence;
        const serial = ++folderSequence;
        folders.value = [];
        items.value = [];
        drafts.value = [];
        mode.value = 'remote';
        page.value = 1;
        unseen.value = 0;
        notice.value = '';
        try {
            const { data } = await axios.get(
                route('email.folders', accountId.value),
            );
            if (serial !== folderSequence) return;
            folders.value = data;
            if (
                !data.some(
                    (item: { path: string }) => item.path === folder.value,
                )
            )
                folder.value = 'INBOX';
        } catch {
            if (serial === folderSequence)
                error.value =
                    'فهرست پوشه‌ها دریافت نشد؛ اتصال حساب را بررسی کنید.';
        }
        if (serial === folderSequence) await load();
    },
    { immediate: true },
);
function select(path: string): void {
    folder.value = path;
    mode.value = 'remote';
    page.value = 1;
    q.value = '';
    notice.value = '';
    void load();
}
function showDrafts(): void {
    mode.value = 'drafts';
    page.value = 1;
    notice.value = '';
    void load();
}
function paginate(delta: number): void {
    page.value += delta;
    void load();
}
async function star(item: MailSummary): Promise<void> {
    try {
        await axios.post(
            route('email.change', { account: accountId.value, uid: item.uid }),
            {
                folder: folder.value,
                uidvalidity: validity.value,
                action: item.flagged ? 'unstar' : 'star',
            },
        );
        item.flagged = !item.flagged;
    } catch {
        error.value = 'تغییر نشان پیام روی سرور تأیید نشد.';
    }
}
const timer = window.setInterval(() => {
    if (!document.hidden && !busy.value && mode.value === 'remote')
        void load(true);
}, 60000);
onBeforeUnmount(() => {
    window.clearInterval(timer);
    sequence++;
    folderSequence++;
});
</script>
<template>
    <EmailLayout
        title="ایمیل واحدها"
        description="صندوق مشترک واحد؛ پیام‌ها مستقیماً از سرور ایمیل خوانده می‌شوند."
        ><section
            v-if="!accounts.length"
            class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center"
        >
            <h2 class="text-lg font-bold">صندوق ایمیلی برای شما فعال نیست</h2>
            <p class="mt-3 text-sm leading-7 text-slate-500">
                مدیر سامانه حساب واحد را ثبت می‌کند و مدیر واحد مسئولان آن را
                تعیین می‌کند.
            </p>
            <Link
                v-if="canAdminister || canManageUnits"
                :href="route('email.settings')"
                class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-indigo-700 px-5 text-sm font-semibold text-white"
                >تنظیم حساب و دسترسی</Link
            >
        </section>
        <div v-else class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-[240px_minmax(0,1fr)]">
            <aside
                class="h-fit min-w-0 max-w-full space-y-4 overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <label
                    class="block text-xs font-semibold text-slate-500"
                    for="email-account"
                    >حساب واحد</label
                ><select
                    id="email-account"
                    v-model.number="accountId"
                    class="w-full rounded-xl border-slate-300 text-sm"
                >
                    <option
                        v-for="item in accounts"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }}
                    </option>
                </select>
                <p
                    dir="ltr"
                    class="break-all text-right text-xs text-slate-500"
                >
                    {{ account?.address }}
                </p>
                <Link
                    :href="route('email.compose', accountId)"
                    class="flex min-h-12 items-center justify-center rounded-xl bg-indigo-700 text-sm font-bold text-white"
                    >نوشتن ایمیل</Link
                >
                <nav
                    aria-label="پوشه‌های ایمیل"
                    class="flex max-h-[50vh] gap-1 overflow-auto lg:flex-col"
                >
                    <button
                        v-for="item in folders"
                        :key="item.path"
                        class="flex min-h-11 shrink-0 items-center justify-between gap-2 rounded-xl px-3 text-right text-sm"
                        :class="
                            mode === 'remote' && folder === item.path
                                ? 'bg-indigo-50 font-bold text-indigo-700'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="select(item.path)"
                    >
                        {{ folderName(item.path, item.name)
                        }}<span
                            v-if="
                                item.path === folder &&
                                unseen &&
                                mode === 'remote'
                            "
                            class="rounded-full bg-indigo-100 px-2 text-xs"
                            >{{
                                new Intl.NumberFormat('fa-IR').format(unseen)
                            }}</span
                        ></button
                    ><button
                        class="min-h-11 shrink-0 rounded-xl px-3 text-right text-sm"
                        :class="
                            mode === 'drafts'
                                ? 'bg-indigo-50 font-bold text-indigo-700'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="showDrafts"
                    >
                        پیش‌نویس‌ها و وضعیت ارسال سامانه
                    </button>
                </nav>
            </aside>
            <section
                class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <header
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5"
                >
                    <div>
                        <h2 class="font-bold">
                            {{
                                mode === 'drafts'
                                    ? 'پیش‌نویس‌ها و وضعیت ارسال'
                                    : folderName(folder)
                            }}
                        </h2>
                        <p class="mt-1 text-xs text-slate-500">
                            {{
                                new Intl.NumberFormat('fa-IR').format(total)
                            }}
                            پیام
                        </p>
                    </div>
                    <button
                        :disabled="busy"
                        class="min-h-10 rounded-xl border border-slate-200 px-4 text-sm text-slate-600 disabled:opacity-50"
                        @click="load()"
                    >
                        {{ busy ? 'در حال دریافت…' : 'تازه‌سازی' }}
                    </button>
                </header>
                <form
                    v-if="mode === 'remote'"
                    class="flex gap-2 border-b border-slate-100 p-4"
                    @submit.prevent="
                        page = 1;
                        load();
                    "
                >
                    <input
                        v-model="q"
                        type="search"
                        maxlength="120"
                        aria-label="جست‌وجو در ایمیل‌ها"
                        placeholder="جست‌وجو در پیام‌های این پوشه…"
                        class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm"
                    /><button
                        class="rounded-xl bg-slate-100 px-4 text-sm font-semibold"
                    >
                        جست‌وجو
                    </button>
                </form>
                <p
                    v-if="notice"
                    role="status"
                    class="m-4 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800"
                >
                    {{ notice }}
                </p>
                <div
                    v-if="error"
                    role="alert"
                    class="m-4 rounded-xl bg-rose-50 p-4 text-sm leading-7 text-rose-800"
                >
                    {{ error
                    }}<button class="mr-3 underline" @click="load()">
                        تلاش دوباره
                    </button>
                </div>
                <div
                    v-if="busy && !items.length && !drafts.length"
                    aria-busy="true"
                    class="space-y-4 p-6"
                >
                    <div
                        v-for="i in 5"
                        :key="i"
                        class="h-14 animate-pulse rounded-xl bg-slate-100"
                    />
                    <span class="sr-only">در حال دریافت ایمیل‌ها</span>
                </div>
                <div
                    v-else-if="mode === 'remote'"
                    class="max-h-[65vh] divide-y divide-slate-100 overflow-y-auto"
                >
                    <div
                        v-for="item in items"
                        :key="item.uid"
                        class="flex items-start gap-3 p-4 hover:bg-slate-50"
                        :class="!item.seen ? 'bg-indigo-50/40' : ''"
                    >
                        <button
                            :aria-label="
                                item.flagged
                                    ? 'برداشتن نشان پیام'
                                    : 'نشان‌گذاری پیام'
                            "
                            class="min-h-10 min-w-10 rounded-xl text-xl"
                            :class="
                                item.flagged
                                    ? 'text-amber-500'
                                    : 'text-slate-300'
                            "
                            @click="star(item)"
                        >
                            {{ item.flagged ? '★' : '☆' }}</button
                        ><Link
                            :href="
                                route('email.message', {
                                    account: accountId,
                                    uid: item.uid,
                                    folder,
                                    uidvalidity: validity,
                                })
                            "
                            class="min-w-0 flex-1"
                            ><div class="flex flex-wrap justify-between gap-2">
                                <span
                                    class="text-sm"
                                    :class="
                                        !item.seen
                                            ? 'font-bold text-slate-900'
                                            : 'text-slate-600'
                                    "
                                    >{{
                                        item.from
                                            .map(
                                                (person) =>
                                                    person.name ||
                                                    person.address,
                                            )
                                            .join('، ') || 'فرستنده نامشخص'
                                    }}</span
                                ><time class="text-xs text-slate-400">{{
                                    emailDate(item.date)
                                }}</time>
                            </div>
                            <h3
                                class="mt-2 truncate text-sm"
                                :class="
                                    !item.seen ? 'font-bold' : 'text-slate-600'
                                "
                            >
                                {{ item.subject || 'بدون موضوع' }}
                            </h3></Link
                        >
                    </div>
                    <p
                        v-if="!items.length && !error"
                        class="p-14 text-center text-sm text-slate-500"
                    >
                        {{
                            q
                                ? 'پیامی با این عبارت پیدا نشد.'
                                : 'این پوشه پیامی ندارد.'
                        }}
                    </p>
                </div>
                <div v-else class="max-h-[65vh] divide-y overflow-auto">
                    <Link
                        v-for="draft in drafts"
                        :key="draft.id"
                        :href="route('email.drafts.edit', draft.id)"
                        class="flex flex-wrap items-center justify-between gap-3 p-5 hover:bg-slate-50"
                        ><span class="text-sm font-semibold">{{
                            draft.subject || 'بدون موضوع'
                        }}</span
                        ><span
                            class="rounded-full px-3 py-1 text-xs"
                            :class="
                                draft.status === 'needs_review'
                                    ? 'bg-amber-50 text-amber-800'
                                    : draft.status === 'sent'
                                      ? 'bg-emerald-50 text-emerald-800'
                                      : 'bg-slate-100 text-slate-600'
                            "
                            >{{ status[draft.status] ?? draft.status }}</span
                        ><time class="text-xs text-slate-400">{{
                            emailDate(draft.updated_at)
                        }}</time></Link
                    >
                    <p
                        v-if="!drafts.length && !error"
                        class="p-14 text-center text-sm text-slate-500"
                    >
                        پیش‌نویس یا ارسال ثبت‌شده‌ای در سامانه وجود ندارد.
                    </p>
                </div>
                <footer
                    class="flex items-center justify-between border-t border-slate-100 p-4 text-sm"
                >
                    <button
                        :disabled="busy || page <= 1"
                        class="min-h-10 rounded-lg px-4 disabled:opacity-30"
                        @click="paginate(-1)"
                    >
                        صفحهٔ قبل</button
                    ><span class="text-xs text-slate-500"
                        >{{ page }} از {{ lastPage }}</span
                    ><button
                        :disabled="busy || page >= lastPage"
                        class="min-h-10 rounded-lg px-4 disabled:opacity-30"
                        @click="paginate(1)"
                    >
                        صفحهٔ بعد
                    </button>
                </footer>
            </section>
        </div></EmailLayout
    >
</template>
