<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
import Modal from "@/Components/Modal.vue";
import FormErrors from "@/Components/SalesErrors.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import {
    meetingDate,
    meetingStatus,
    responses,
    type Meeting,
} from "@/types/planning";
const props = defineProps<{
    meeting: Meeting;
    minutes: Array<{
        id: number;
        version: number;
        content: string;
        published_at: string;
    }>;
    taskLinks: Array<{
        id: number;
        task: { id: number; title: string; status: string } | null;
    }>;
    canManage: boolean;
    canCreateTask: boolean;
    departments: Array<{ id: number; name: string }>;
    users: Array<{
        id: number;
        name: string;
        departments: Array<{ id: number; name: string }>;
        managed_departments: Array<{ id: number; name: string }>;
    }>;
}>();
const page = usePage();
const myResponse = computed(
    () =>
        props.meeting.participants?.find(
            (p) => p.user_id === page.props.auth.user.id,
        )?.response,
);
const response = useForm({
    revision: props.meeting.revision,
    response: "accepted",
});
function respond(value: string) {
    response.response = value;
    response.revision = props.meeting.revision;
    response.post(route("planning.meetings.respond", props.meeting.id), {
        preserveScroll: true,
    });
}
const action = ref<"cancelled" | "completed" | "minutes" | "task" | null>(null);
const selectedVersion = ref(props.minutes[0]?.id ?? null);
watch(
    () => props.minutes,
    () => (selectedVersion.value = props.minutes[0]?.id ?? null),
);
const currentMinutes = computed(() =>
    props.minutes.find((v) => v.id === selectedVersion.value),
);
function requestKey() {
    return (
        globalThis.crypto?.randomUUID?.() ??
        "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
            const r = Math.floor(Math.random() * 16);
            return (c === "x" ? r : (r & 3) | 8).toString(16);
        })
    );
}
const form = useForm({
    revision: props.meeting.revision,
    status: "cancelled",
    reason: "",
    content: "",
    request_key: requestKey(),
    task_id: null as number | null,
    title: "",
    description: "",
    department_id: null as number | null,
    assignee_id: null as number | null,
    due_date: null as string | null,
});
const taskMode = ref("existing");
const taskQuery = ref("");
const taskOptions = ref<Array<{ id: number; title: string }>>([]);
const taskLoading = ref(false);
const searchError = ref("");
let timer: ReturnType<typeof setTimeout> | undefined;
let abort: AbortController | undefined;
watch(taskQuery, (q) => {
    clearTimeout(timer);
    abort?.abort();
    taskOptions.value = [];
    searchError.value = "";
    taskLoading.value = false;
    if (q.trim().length < 2) return;
    timer = setTimeout(async () => {
        abort = new AbortController();
        taskLoading.value = true;
        try {
            const result = await fetch(route("planning.tasks", { q }), {
                headers: { Accept: "application/json" },
                signal: abort.signal,
                credentials: "same-origin",
            });
            if (!result.ok) throw Error();
            taskOptions.value = await result.json();
        } catch (e) {
            if ((e as Error).name !== "AbortError")
                searchError.value =
                    "جست‌وجوی دستورکار ممکن نشد؛ دوباره تلاش کنید.";
        } finally {
            taskLoading.value = false;
        }
    }, 300);
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    abort?.abort();
});
const assignees = computed(() =>
    props.users.filter((u) =>
        [...u.departments, ...u.managed_departments].some(
            (d) => d.id === form.department_id,
        ),
    ),
);
watch(
    () => form.department_id,
    () => (form.assignee_id = null),
);
function begin(value: typeof action.value) {
    action.value = value;
    form.clearErrors();
    form.revision = props.meeting.revision;
    form.reason = "";
    form.content = props.minutes[0]?.content ?? "";
    form.request_key = requestKey();
}
function perform() {
    if (!action.value) return;
    let endpoint = "planning.meetings.transition";
    if (action.value === "minutes") endpoint = "planning.meetings.minutes";
    else if (action.value === "task") endpoint = "planning.meetings.tasks";
    else form.status = action.value;
    form.transform((v) => ({
        ...v,
        task_id: taskMode.value === "existing" ? v.task_id : null,
    })).post(route(endpoint, props.meeting.id), {
        preserveScroll: true,
        onSuccess: () => (action.value = null),
    });
}
const started = computed(
    () => new Date(props.meeting.starts_at).getTime() <= Date.now(),
);
</script>
<template>
    <PlanningLayout
        :title="meeting.title"
        :subtitle="meetingDate(meeting.starts_at) + ' — ساعت تهران'"
        ><template #actions
            ><Link
                :href="route('planning.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت به تقویم</Link
            ><Link
                v-if="
                    canManage && ['draft', 'scheduled'].includes(meeting.status)
                "
                :href="route('planning.meetings.edit', meeting.id)"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm font-medium text-white"
                >ویرایش جلسه</Link
            ></template
        >
        <div
            v-if="meeting.status === 'cancelled'"
            role="status"
            class="rounded-2xl bg-rose-50 p-5 text-sm leading-7 text-rose-900"
        >
            این جلسه لغو شده است. {{ meeting.cancellation_reason }}
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-6">
                <section class="rounded-2xl border bg-white p-5 sm:p-7">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <h2 class="text-lg font-bold text-slate-900">
                            دستور جلسه
                        </h2>
                        <span
                            class="rounded-xl bg-slate-100 px-3 py-2 text-xs text-slate-600"
                            >{{ meetingStatus[meeting.status] }}</span
                        >
                    </div>
                    <ol
                        v-if="meeting.agenda.length"
                        class="mt-5 list-inside list-decimal space-y-4 text-sm leading-7 text-slate-700"
                    >
                        <li
                            v-for="(item, i) in meeting.agenda"
                            :key="i"
                            class="whitespace-pre-wrap break-words"
                        >
                            {{ item }}
                        </li>
                    </ol>
                    <p v-else class="mt-5 text-sm text-slate-500">
                        دستور جلسه هنوز ثبت نشده است.
                    </p>
                </section>
                <section class="rounded-2xl border bg-white p-5 sm:p-7">
                    <header
                        class="flex flex-wrap items-center justify-between gap-4"
                    >
                        <h2 class="text-lg font-bold text-slate-900">
                            صورت‌جلسه
                        </h2>
                        <button
                            v-if="
                                canManage &&
                                started &&
                                ['scheduled', 'completed'].includes(
                                    meeting.status,
                                )
                            "
                            type="button"
                            class="rounded-xl border px-4 py-3 text-sm font-medium text-indigo-700"
                            @click="begin('minutes')"
                        >
                            انتشار نسخهٔ جدید
                        </button>
                    </header>
                    <div v-if="minutes.length" class="mt-5 space-y-5">
                        <div>
                            <label
                                for="minutes-version"
                                class="mb-2 block text-sm"
                                >نسخهٔ منتشرشده</label
                            ><select
                                id="minutes-version"
                                v-model.number="selectedVersion"
                                class="max-w-full rounded-xl border-slate-300 text-sm"
                            >
                                <option
                                    v-for="v in minutes"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    نسخهٔ
                                    {{
                                        new Intl.NumberFormat("fa-IR").format(
                                            v.version,
                                        )
                                    }}
                                    — {{ meetingDate(v.published_at) }}
                                </option>
                            </select>
                        </div>
                        <p
                            class="whitespace-pre-wrap break-words text-sm leading-8 text-slate-700"
                        >
                            {{ currentMinutes?.content }}
                        </p>
                    </div>
                    <p v-else class="mt-5 text-sm leading-7 text-slate-500">
                        صورت‌جلسه‌ای منتشر نشده است. نسخه‌های منتشرشده حفظ
                        می‌شوند و با انتشار نسخهٔ تازه حذف نمی‌شوند.
                    </p>
                </section>
                <section class="rounded-2xl border bg-white p-5 sm:p-7">
                    <header
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <h2 class="text-lg font-bold text-slate-900">
                            مصوبات و پیگیری
                        </h2>
                        <button
                            v-if="
                                canManage &&
                                ['scheduled', 'completed'].includes(
                                    meeting.status,
                                )
                            "
                            type="button"
                            class="rounded-xl border px-4 py-3 text-sm font-medium text-indigo-700"
                            @click="begin('task')"
                        >
                            اتصال یا ایجاد دستورکار
                        </button>
                    </header>
                    <ul v-if="taskLinks.length" class="mt-5 space-y-3">
                        <li
                            v-for="link in taskLinks"
                            :key="link.id"
                            class="rounded-xl border p-4 text-sm"
                        >
                            <Link
                                v-if="link.task"
                                :href="route('tasks.show', link.task.id)"
                                class="break-words font-medium text-indigo-700"
                                >{{ link.task.title }}</Link
                            ><span v-else class="text-slate-500"
                                >دستورکار مرتبط ثبت شده است؛ مشاهدهٔ جزئیات به
                                مجوز دستورکار نیاز دارد.</span
                            >
                        </li>
                    </ul>
                    <p v-else class="mt-5 text-sm leading-7 text-slate-500">
                        برای هر مصوبه، دستورکار قابل پیگیری ایجاد یا یک دستورکار
                        موجود را متصل کنید. دسترسی آن تابع مجوزهای دستورکار باقی
                        می‌ماند.
                    </p>
                </section>
            </div>
            <aside class="min-w-0 space-y-6">
                <section class="space-y-5 rounded-2xl border bg-white p-5">
                    <h2 class="font-bold text-slate-900">اطلاعات برگزاری</h2>
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-slate-400">برگزارکننده</dt>
                            <dd class="mt-1 text-slate-800">
                                {{ meeting.organizer?.name }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-400">شروع</dt>
                            <dd class="mt-1 leading-7">
                                {{ meetingDate(meeting.starts_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-400">پایان</dt>
                            <dd class="mt-1 leading-7">
                                {{ meetingDate(meeting.ends_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-400">محل یا نشانی</dt>
                            <dd
                                class="mt-1 whitespace-pre-wrap break-words leading-7"
                            >
                                {{ meeting.location || "مشخص نشده" }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="myResponse && meeting.status === 'scheduled'"
                        class="border-t pt-4"
                    >
                        <p class="mb-3 text-sm font-semibold">
                            پاسخ شما: {{ responses[myResponse] }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="v in [
                                    'accepted',
                                    'tentative',
                                    'declined',
                                ]"
                                :key="v"
                                type="button"
                                :disabled="response.processing"
                                :aria-pressed="myResponse === v"
                                class="rounded-xl border px-3 py-2 text-xs disabled:opacity-50"
                                :class="
                                    myResponse === v
                                        ? 'bg-indigo-50 text-indigo-800'
                                        : ''
                                "
                                @click="respond(v)"
                            >
                                {{ responses[v] }}
                            </button>
                        </div>
                        <FormErrors :errors="response.errors" />
                    </div>
                </section>
                <section class="rounded-2xl border bg-white p-5">
                    <h2 class="font-bold text-slate-900">حضور همکاران</h2>
                    <ul class="mt-4 space-y-4">
                        <li
                            v-for="p in meeting.participants"
                            :key="p.id"
                            class="flex flex-wrap items-center justify-between gap-2 text-sm"
                        >
                            <span class="break-words">{{ p.user.name }}</span
                            ><span
                                class="rounded-lg bg-slate-50 px-2 py-1 text-xs text-slate-500"
                                >{{ responses[p.response] }}</span
                            >
                        </li>
                    </ul>
                    <p
                        v-if="!meeting.participants?.length"
                        class="mt-4 text-sm text-slate-500"
                    >
                        همکاری دعوت نشده است.
                    </p>
                </section>
                <section
                    v-if="canManage && meeting.status === 'scheduled'"
                    class="space-y-3 rounded-2xl border bg-white p-5"
                >
                    <h2 class="font-bold text-slate-900">مدیریت جلسه</h2>
                    <button
                        v-if="started"
                        type="button"
                        class="w-full rounded-xl border px-4 py-3 text-sm"
                        @click="begin('completed')"
                    >
                        ثبت پایان برگزاری</button
                    ><button
                        type="button"
                        class="w-full rounded-xl border border-rose-200 px-4 py-3 text-sm text-rose-700"
                        @click="begin('cancelled')"
                    >
                        لغو جلسه
                    </button>
                </section>
            </aside>
        </div>
        <Modal :show="Boolean(action)" @close="action = null"
            ><form
                class="max-h-[85dvh] space-y-5 overflow-y-auto overscroll-contain p-6"
                @submit.prevent="perform"
            >
                <h2 class="text-lg font-bold text-slate-900">
                    {{
                        action === "minutes"
                            ? "انتشار صورت‌جلسه"
                            : action === "task"
                              ? "پیگیری مصوبه"
                              : action === "cancelled"
                                ? "لغو جلسه"
                                : "ثبت پایان جلسه"
                    }}
                </h2>
                <FormErrors :errors="form.errors" /><template
                    v-if="action === 'minutes'"
                    ><p class="text-sm leading-7 text-slate-500">
                        این متن برای تمام دعوت‌شده‌های فعلی قابل مشاهده خواهد
                        بود. نسخهٔ قبلی حفظ می‌شود.
                    </p>
                    <label for="minutes-content" class="block text-sm"
                        >متن صورت‌جلسه و تصمیم‌ها</label
                    ><textarea
                        id="minutes-content"
                        v-model="form.content"
                        required
                        rows="10"
                        maxlength="30000"
                        class="w-full rounded-xl border-slate-300 text-sm leading-8"
                    /></template
                ><template v-else-if="action === 'task'"
                    ><p class="text-sm leading-7 text-slate-500">
                        مشاهدهٔ دستورکار مستقل از دعوت جلسه است. محتوای خصوصی
                        صورت‌جلسه خودکار به دستورکار منتقل نمی‌شود.
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <label class="flex items-center gap-2 text-sm"
                            ><input
                                v-model="taskMode"
                                type="radio"
                                value="existing"
                            />دستورکار موجود</label
                        ><label
                            v-if="canCreateTask"
                            class="flex items-center gap-2 text-sm"
                            ><input
                                v-model="taskMode"
                                type="radio"
                                value="new"
                            />دستورکار جدید</label
                        >
                    </div>
                    <template v-if="taskMode === 'existing'"
                        ><label for="task-query" class="block text-sm"
                            >جست‌وجو در دستورکارهای مجاز شما</label
                        ><input
                            id="task-query"
                            v-model="taskQuery"
                            type="search"
                            autocomplete="off"
                            placeholder="حداقل دو حرف از عنوان…"
                            class="w-full rounded-xl border-slate-300 text-sm"
                        />
                        <p
                            v-if="taskLoading"
                            role="status"
                            class="text-sm text-slate-500"
                        >
                            در حال جست‌وجو…
                        </p>
                        <p
                            v-if="searchError"
                            role="alert"
                            class="text-sm text-rose-700"
                        >
                            {{ searchError }}
                        </p>
                        <div class="max-h-56 overflow-y-auto">
                            <label
                                v-for="t in taskOptions"
                                :key="t.id"
                                class="flex cursor-pointer items-start gap-3 rounded-xl p-3 text-sm hover:bg-slate-50"
                                ><input
                                    v-model="form.task_id"
                                    type="radio"
                                    :value="t.id"
                                    class="mt-1"
                                /><span class="break-words">{{
                                    t.title
                                }}</span></label
                            >
                        </div></template
                    ><template v-else
                        ><div>
                            <label for="action-title" class="mb-2 block text-sm"
                                >عنوان پیگیری</label
                            ><input
                                id="action-title"
                                v-model="form.title"
                                required
                                maxlength="255"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            />
                        </div>
                        <div>
                            <label
                                for="action-description"
                                class="mb-2 block text-sm"
                                >شرح قابل انتشار در دستورکار</label
                            ><textarea
                                id="action-description"
                                v-model="form.description"
                                rows="3"
                                maxlength="10000"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    for="action-unit"
                                    class="mb-2 block text-sm"
                                    >واحد مسئول</label
                                ><select
                                    id="action-unit"
                                    v-model.number="form.department_id"
                                    required
                                    class="w-full rounded-xl border-slate-300 text-sm"
                                >
                                    <option :value="null" disabled>
                                        انتخاب واحد
                                    </option>
                                    <option
                                        v-for="d in departments"
                                        :key="d.id"
                                        :value="d.id"
                                    >
                                        {{ d.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label
                                    for="action-assignee"
                                    class="mb-2 block text-sm"
                                    >مسئول پیگیری</label
                                ><select
                                    id="action-assignee"
                                    v-model.number="form.assignee_id"
                                    required
                                    class="w-full rounded-xl border-slate-300 text-sm"
                                >
                                    <option :value="null" disabled>
                                        انتخاب همکار
                                    </option>
                                    <option
                                        v-for="u in assignees"
                                        :key="u.id"
                                        :value="u.id"
                                    >
                                        {{ u.name }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div role="group" aria-label="مهلت پیگیری">
                            <p class="mb-2 text-sm">مهلت پیگیری</p>
                            <JalaliDatePicker
                                v-model="form.due_date"
                            /></div></template></template
                ><template v-else
                    ><p class="text-sm leading-7 text-slate-600">
                        {{
                            action === "cancelled"
                                ? "لغو به دعوت‌شده‌ها اطلاع داده می‌شود و سابقهٔ جلسه حفظ خواهد شد."
                                : "با ثبت پایان، زمان و افراد جلسه دیگر قابل تغییر نیستند؛ ثبت نسخهٔ جدید صورت‌جلسه و پیگیری مصوبات ادامه دارد."
                        }}
                    </p>
                    <div v-if="action === 'cancelled'">
                        <label for="cancel-reason" class="mb-2 block text-sm"
                            >علت لغو</label
                        ><textarea
                            id="cancel-reason"
                            v-model="form.reason"
                            required
                            rows="3"
                            maxlength="2000"
                            class="w-full rounded-xl border-slate-300 text-sm"
                        /></div
                ></template>
                <footer class="flex flex-wrap justify-end gap-3">
                    <button
                        type="button"
                        class="rounded-xl border px-4 py-3 text-sm"
                        @click="action = null"
                    >
                        انصراف</button
                    ><button
                        type="submit"
                        :disabled="
                            form.processing ||
                            (action === 'task' &&
                                taskMode === 'existing' &&
                                !form.task_id)
                        "
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        {{ form.processing ? "در حال ثبت…" : "ثبت و تأیید" }}
                    </button>
                </footer>
            </form></Modal
        ></PlanningLayout
    >
</template>
