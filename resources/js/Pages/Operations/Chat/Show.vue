<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import axios from "axios";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import { createRequestKey } from "@/Utils/requestKey";
import { operationsDate } from "@/types/operations";
type Message = {
    id: number;
    sender_id: number;
    sender: string;
    body: string;
    created_at: string;
    documents: Array<{ id: number; title: string }>;
    reference?: { title: string; url: string } | null;
};
const props = defineProps<{
    channel: {
        id: number;
        revision: number;
        title: string;
        kind: string;
        is_archived: boolean;
    };
    messages: Message[];
    canRead: boolean;
    canManage: boolean;
    members: Array<{ id: number; name: string }>;
    users: Array<{ id: number; name: string }>;
}>();
const page = usePage();
const messages = ref<Message[]>([...props.messages]);
const pane = ref<HTMLElement | null>(null);
const body = ref("");
const referenceType = ref("task");
const referenceQuery = ref("");
const referenceId = ref<number | null>(null);
const referenceOptions = ref<Array<{ id: number; title: string }>>([]);
const referenceOpen = ref(false);
const file = ref<File | null>(null);
const picker = ref<HTMLInputElement | null>(null);
const sending = ref(false);
const loading = ref(false);
const older = ref(props.messages.length === 50);
const error = ref("");
const errors = ref<Record<string, string>>({});
const offline = ref(false);
const archived = ref(props.channel.is_archived);
const atBottom = ref(true);
const key = ref(createRequestKey());
const managing = ref(!props.canRead && props.canManage);
const memberSearch = ref("");
const membersForm = useForm({
    revision: props.channel.revision,
    title: props.channel.title,
    is_archived: props.channel.is_archived,
    members: props.members.map((member) => member.id),
});
const people = computed(() =>
    props.users.filter((person) => person.name.includes(memberSearch.value)),
);
let timer: ReturnType<typeof setInterval> | undefined;
const abort = new AbortController();
useSalesDraftGuard(
    () => (!!body.value.trim() || !!file.value) && !sending.value,
);
async function searchReferences() {
    try {
        const response = await axios.get(route("operations.chat.references"), {
            params: { type: referenceType.value, q: referenceQuery.value },
            signal: abort.signal,
        });
        referenceOptions.value = response.data.references;
    } catch {
        error.value = "جست‌وجوی مرجع ممکن نشد؛ دسترسی و اتصال را بررسی کنید.";
    }
}
let polling = false;
watch([body, file, referenceId, referenceType], () => {
    if (!sending.value) key.value = createRequestKey();
});
watch(
    () => props.channel.revision,
    () => {
        membersForm.revision = props.channel.revision;
        archived.value = props.channel.is_archived;
    },
);
function merge(rows: Message[]) {
    const result = new Map(messages.value.map((m) => [m.id, m]));
    for (const row of rows) result.set(row.id, row);
    messages.value = [...result.values()].sort((a, b) => a.id - b.id);
}
async function read() {
    if (
        !props.canRead ||
        document.hidden ||
        !document.hasFocus() ||
        !atBottom.value ||
        !messages.value.length
    )
        return;
    try {
        await axios.post(
            route("operations.chat.read", props.channel.id),
            { last_id: messages.value.at(-1)?.id },
            { signal: abort.signal },
        );
    } catch {
        /* Retry on next visible poll; never claim an unconfirmed read. */
    }
}
async function scroll() {
    await nextTick();
    if (pane.value) pane.value.scrollTop = pane.value.scrollHeight;
    atBottom.value = true;
    await read();
}
function onScroll() {
    const el = pane.value;
    if (el)
        atBottom.value = el.scrollHeight - el.scrollTop - el.clientHeight < 60;
    if (atBottom.value) void read();
}
async function poll() {
    if (!props.canRead || document.hidden || polling) return;
    polling = true;
    try {
        const response = await axios.get(
            route("operations.chat.messages", props.channel.id),
            {
                params: { after: messages.value.at(-1)?.id ?? 0 },
                signal: abort.signal,
            },
        );
        const follow = atBottom.value;
        merge(response.data.messages);
        archived.value = response.data.archived;
        offline.value = false;
        if (follow) await scroll();
    } catch (e) {
        if (!axios.isCancel(e)) {
            offline.value = true;
            if (
                axios.isAxiosError(e) &&
                [403, 404].includes(e.response?.status ?? 0)
            ) {
                error.value =
                    "دسترسی به این گفت‌وگو تغییر کرده است. به فهرست گفت‌وگوها بازگردید.";
                if (timer) clearInterval(timer);
            }
        }
    } finally {
        polling = false;
    }
}
async function history() {
    if (loading.value || !older.value) return;
    loading.value = true;
    try {
        const height = pane.value?.scrollHeight ?? 0;
        const top = pane.value?.scrollTop ?? 0;
        const response = await axios.get(
            route("operations.chat.messages", props.channel.id),
            { params: { before: messages.value[0]?.id }, signal: abort.signal },
        );
        older.value = response.data.messages.length === 50;
        merge(response.data.messages);
        await nextTick();
        if (pane.value)
            pane.value.scrollTop = top + pane.value.scrollHeight - height;
    } catch (e) {
        if (!axios.isCancel(e))
            error.value = "دریافت پیام‌های قبلی ممکن نشد. دوباره تلاش کنید.";
    } finally {
        loading.value = false;
    }
}
async function send() {
    if (sending.value || (!body.value.trim() && !file.value)) return;
    sending.value = true;
    error.value = "";
    errors.value = {};
    const data = new FormData();
    data.append("body", body.value);
    data.append("request_key", key.value);
    if (referenceId.value) {
        data.append("reference_type", referenceType.value);
        data.append("reference_id", String(referenceId.value));
    }
    if (file.value) data.append("file", file.value);
    try {
        const response = await axios.post(
            route("operations.chat.send", props.channel.id),
            data,
            { signal: abort.signal },
        );
        merge([response.data.message]);
        body.value = "";
        referenceId.value = null;
        referenceOptions.value = [];
        referenceOpen.value = false;
        file.value = null;
        if (picker.value) picker.value.value = "";
        key.value = createRequestKey();
        await scroll();
    } catch (e) {
        if (!axios.isCancel(e)) {
            if (axios.isAxiosError(e) && e.response?.status === 422) {
                errors.value = Object.fromEntries(
                    Object.entries(e.response.data.errors ?? {}).map(
                        ([field, messages]) => [
                            field,
                            Array.isArray(messages)
                                ? String(messages[0])
                                : String(messages),
                        ],
                    ),
                );
            } else
                error.value =
                    "ارسال پیام تأیید نشد. متن و فایل حفظ شده‌اند؛ اتصال را بررسی و دوباره تلاش کنید.";
        }
    } finally {
        sending.value = false;
    }
}
function selectFile(e: Event) {
    file.value = (e.target as HTMLInputElement).files?.[0] ?? null;
}
function saveMembers() {
    membersForm.revision = props.channel.revision;
    membersForm.put(route("operations.chat.update", props.channel.id), {
        preserveScroll: true,
        onSuccess: () => {
            managing.value = false;
            membersForm.defaults();
        },
    });
}
function focus() {
    void poll();
}
onMounted(() => {
    void scroll();
    timer = setInterval(poll, 10000);
    document.addEventListener("visibilitychange", focus);
    window.addEventListener("focus", focus);
});
onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
    abort.abort();
    document.removeEventListener("visibilitychange", focus);
    window.removeEventListener("focus", focus);
});
</script>
<template>
    <OperationsLayout
        :title="channel.title"
        :subtitle="
            channel.kind === 'direct'
                ? 'گفت‌وگوی مستقیم و خصوصی'
                : 'گروه کاری با عضویت مشخص'
        "
        ><template #actions
            ><Link
                :href="route('operations.chat.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >گفت‌وگوها</Link
            ><button
                v-if="canManage"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                @click="managing = !managing"
            >
                مدیریت اعضا
            </button></template
        >
        <p
            v-if="offline"
            role="status"
            class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900"
        >
            ارتباط موقتاً برقرار نیست؛ دریافت پیام‌ها خودکار دوباره امتحان
            می‌شود.
        </p>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl bg-rose-50 p-4 text-sm leading-7 text-rose-800"
        >
            {{ error }}
        </p>
        <form
            v-if="managing && canManage"
            class="space-y-5 rounded-2xl border bg-white p-5"
            @submit.prevent="saveMembers"
        >
            <h2 class="font-semibold">عنوان و اعضای گروه</h2>
            <Errors :errors="membersForm.errors" /><label class="block text-sm"
                >عنوان<input
                    v-model="membersForm.title"
                    required
                    maxlength="150"
                    class="mt-2 w-full" /></label
            ><label class="block text-sm"
                >جست‌وجوی همکار<input
                    v-model="memberSearch"
                    type="search"
                    class="mt-2 w-full"
            /></label>
            <div
                class="max-h-64 space-y-3 overflow-y-auto rounded-xl border p-3"
            >
                <label
                    v-for="person in people"
                    :key="person.id"
                    class="flex items-center gap-3 text-sm"
                    ><input
                        v-model="membersForm.members"
                        type="checkbox"
                        :value="person.id"
                        :disabled="person.id === page.props.auth.user.id"
                        class="rounded"
                    />{{ person.name }}</label
                >
            </div>
            <label class="flex items-center gap-3 text-sm"
                ><input
                    v-model="membersForm.is_archived"
                    type="checkbox"
                    class="rounded"
                />گفت‌وگو بایگانی شود (فقط خواندنی)</label
            >
            <p
                class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900"
            >
                عضو حذف‌شده دسترسی پیام‌ها و فایل‌ها را از دست می‌دهد. عضو جدید
                یا عضوِ دوباره اضافه‌شده، فقط پیام‌های پس از عضویت جدید را
                می‌بیند.
            </p>
            <button
                :disabled="membersForm.processing"
                class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
            >
                {{
                    membersForm.processing
                        ? "در حال ذخیره…"
                        : "ذخیرهٔ اعضا و وضعیت"
                }}
            </button>
        </form>
        <section
            v-if="canRead"
            class="overflow-hidden rounded-2xl border bg-white"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <h2 class="text-sm font-semibold">پیام‌ها</h2>
                <span class="text-xs text-slate-500">{{
                    archived
                        ? "بایگانی‌شده · فقط خواندنی"
                        : "دریافت خودکار پیام‌های جدید"
                }}</span>
            </div>
            <div
                ref="pane"
                class="max-h-[65vh] min-h-64 space-y-4 overflow-y-auto bg-slate-50 p-4 sm:p-6"
                aria-label="پیام‌های گفت‌وگو"
                @scroll="onScroll"
            >
                <button
                    v-if="older"
                    :disabled="loading"
                    class="mx-auto block rounded-xl border bg-white px-4 py-2 text-sm"
                    @click="history"
                >
                    {{ loading ? "در حال دریافت…" : "پیام‌های قبلی" }}
                </button>
                <p
                    v-if="!messages.length"
                    class="py-10 text-center text-sm text-slate-500"
                >
                    پیامی در دسترس شما نیست. گفت‌وگو را آغاز کنید.
                </p>
                <article
                    v-for="message in messages"
                    :key="message.id"
                    class="max-w-[94%] rounded-2xl border p-4 sm:max-w-[80%]"
                    :class="
                        message.sender_id === page.props.auth.user.id
                            ? 'ml-auto border-indigo-100 bg-indigo-50'
                            : 'mr-auto border-slate-200 bg-white'
                    "
                >
                    <div class="flex flex-wrap justify-between gap-3">
                        <h3 class="text-xs font-semibold text-slate-700">
                            {{ message.sender }}
                        </h3>
                        <time class="text-[11px] text-slate-500">{{
                            operationsDate(message.created_at)
                        }}</time>
                    </div>
                    <p
                        v-if="message.body"
                        class="mt-3 whitespace-pre-wrap break-words text-sm leading-8 [overflow-wrap:anywhere]"
                    >
                        {{ message.body }}
                    </p>
                    <Link
                        v-if="message.reference"
                        :href="message.reference.url"
                        class="mt-3 block rounded-xl border bg-white p-3 text-xs text-indigo-700"
                        >مرجع: {{ message.reference.title }}</Link
                    >
                    <a
                        v-for="document in message.documents"
                        :key="document.id"
                        :href="route('documents.download', document.id)"
                        class="mt-3 block break-words rounded-xl border bg-white p-3 text-xs text-indigo-700"
                        >دریافت {{ document.title }}</a
                    >
                </article>
            </div>
            <button
                v-if="!atBottom"
                class="m-4 rounded-xl border px-4 py-2 text-sm text-indigo-700"
                @click="scroll"
            >
                رفتن به آخرین پیام
            </button>
            <form
                v-if="!archived"
                class="space-y-3 border-t p-4"
                @submit.prevent="send"
            >
                <Errors :errors="errors" /><label class="block text-sm"
                    >پیام<textarea
                        v-model="body"
                        :disabled="sending"
                        rows="3"
                        maxlength="10000"
                        class="mt-2 w-full"
                        placeholder="پیام خود را بنویسید…"
                    />
                </label>
                <button
                    type="button"
                    class="rounded-xl border px-3 py-2 text-xs"
                    :aria-expanded="referenceOpen"
                    @click="referenceOpen = !referenceOpen"
                >
                    ارجاع به دستورکار یا سند
                </button>
                <div
                    v-if="referenceOpen"
                    class="space-y-3 rounded-xl bg-slate-50 p-4"
                >
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="text-xs"
                            >نوع مرجع<select
                                v-model="referenceType"
                                class="mt-2 w-full"
                                @change="
                                    referenceId = null;
                                    referenceOptions = [];
                                "
                            >
                                <option value="task">دستورکار</option>
                                <option value="document">سند</option>
                            </select></label
                        ><label class="text-xs"
                            >عنوان مرجع<input
                                v-model="referenceQuery"
                                type="search"
                                minlength="2"
                                maxlength="100"
                                class="mt-2 w-full" /></label
                        ><button
                            type="button"
                            class="self-end rounded-xl border bg-white px-3 py-2 text-xs"
                            @click="searchReferences"
                        >
                            جست‌وجوی مرجع
                        </button>
                    </div>
                    <label v-if="referenceOptions.length" class="block text-xs"
                        >مرجع انتخابی<select
                            v-model="referenceId"
                            class="mt-2 w-full"
                        >
                            <option :value="null">بدون مرجع</option>
                            <option
                                v-for="reference in referenceOptions"
                                :key="reference.id"
                                :value="reference.id"
                            >
                                {{ reference.title }}
                            </option>
                        </select></label
                    >
                    <p class="text-xs leading-7 text-slate-500">
                        نام و پیوند مرجع فقط برای اعضایی نمایش داده می‌شود که
                        اجازهٔ مشاهدهٔ خود آن مرجع را دارند.
                    </p>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="min-w-0 text-xs text-slate-500"
                        >پیوست اختیاری (حداکثر ۱۰ مگابایت)<input
                            ref="picker"
                            type="file"
                            :disabled="sending"
                            accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.txt,.zip"
                            class="mt-2 block max-w-full"
                            @change="selectFile" /></label
                    ><button
                        :disabled="sending || (!body.trim() && !file)"
                        class="rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white"
                    >
                        {{ sending ? "در حال ارسال…" : "ارسال پیام" }}
                    </button>
                </div>
            </form>
        </section>
        <p
            v-else
            class="rounded-2xl border bg-white p-6 text-sm leading-8 text-slate-600"
        >
            شما مسئول مدیریت این گروه واحد هستید، اما هنوز عضو گفت‌وگو نیستید.
            با ثبت عضویت خود فقط پیام‌های بعدی را خواهید دید.
        </p></OperationsLayout
    >
</template>
