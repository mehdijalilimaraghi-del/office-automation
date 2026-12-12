<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
import Modal from "@/Components/Modal.vue";
import FormErrors from "@/Components/SalesErrors.vue";
import JalaliDateTimePicker from "@/Components/JalaliDateTimePicker.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { meetingDate } from "@/types/planning";
import { createRequestKey } from "@/Utils/requestKey";
interface PlannedTask {
    id: number;
    title: string;
    status: string;
    start_date: string | null;
    due_date: string | null;
    assignee: { id: number; name: string } | null;
    can_update: boolean;
    can_repeat: boolean;
}
interface Recurrence {
    id: number;
    template_title: string;
    cadence: string;
    next_at: string;
    is_active: boolean;
    revision: number;
    paused_reason: string | null;
}
const props = defineProps<{
    tasks: PlannedTask[];
    truncated: boolean;
    filters: { q?: string; view?: string; mine?: boolean };
    dependencies: Array<{
        predecessor_task_id: number;
        successor_task_id: number;
        type: string;
    }>;
    hierarchy: Array<{ id: number; parent_id: number; child_id: number }>;
    recurrences: Recurrence[];
}>();
const view = ref(props.filters.view ?? "board");
const query = ref(props.filters.q ?? "");
const mine = ref(props.filters.mine ?? false);
const labels: Record<string, string> = {
    todo: "انجام‌نشده",
    in_progress: "در حال انجام",
    observed: "مشاهده‌شده",
    completed: "تکمیل‌شده",
    cancelled: "لغوشده",
    cannot_continue: "امکان ادامه ندارد",
};
const cadenceLabels: Record<string, string> = {
    daily: "روزانه",
    weekly: "هفتگی",
    monthly: "ماهانهٔ شمسی",
};
function apply() {
    router.get(
        route("planning.task-planning"),
        { q: query.value, mine: mine.value ? 1 : 0, view: view.value },
        { preserveState: true, replace: true },
    );
}
function choose(value: string) {
    view.value = value;
    apply();
}
const columns = computed(() =>
    Object.entries(labels).map(([id, label]) => ({
        id,
        label,
        tasks: props.tasks.filter((t) => t.status === id),
    })),
);
const byId = computed(() =>
    Object.fromEntries(props.tasks.map((t) => [t.id, t])),
);
const dated = computed(() =>
    props.tasks.filter((t) => t.due_date || t.start_date),
);
const undated = computed(() =>
    props.tasks.filter((t) => !t.due_date && !t.start_date),
);
const timelineStart = ref<string | null>(
    new Date(Date.now() - 7 * 86400000).toISOString().slice(0, 10),
);
const timelineDays = computed(() =>
    Array.from({ length: 31 }, (_, i) => {
        const d = new Date(
            (timelineStart.value ?? new Date().toISOString().slice(0, 10)) +
                "T12:00:00Z",
        );
        d.setUTCDate(d.getUTCDate() + i);
        return {
            key: d.toISOString().slice(0, 10),
            label: new Intl.DateTimeFormat("fa-IR", {
                day: "numeric",
                month: "short",
                timeZone: "UTC",
            }).format(d),
        };
    }),
);
function plainDate(v: string | null) {
    return v
        ? new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "medium",
              timeZone: "UTC",
          }).format(new Date(v.slice(0, 10) + "T12:00:00Z"))
        : "بدون تاریخ";
}
function bar(task: PlannedTask) {
    const base = new Date(
        (timelineStart.value ?? new Date().toISOString().slice(0, 10)) +
            "T12:00:00Z",
    ).getTime();
    const start = new Date(
        (
            task.start_date ??
            task.due_date ??
            timelineStart.value ??
            new Date().toISOString().slice(0, 10)
        ).slice(0, 10) + "T12:00:00Z",
    ).getTime();
    const end = new Date(
        (
            task.due_date ??
            task.start_date ??
            timelineStart.value ??
            new Date().toISOString().slice(0, 10)
        ).slice(0, 10) + "T12:00:00Z",
    ).getTime();
    const a = Math.floor((start - base) / 86400000);
    const b = Math.floor((end - base) / 86400000);
    return {
        gridColumn: `${Math.max(0, a) + 1} / ${Math.min(30, b) + 2}`,
        display: b < 0 || a > 30 ? "none" : undefined,
    };
}
const dialog = ref<"hierarchy" | "recurrence" | "resume" | null>(null);
const selectedRecurrence = ref<Recurrence | null>(null);
const form = useForm({
    parent_id: null as number | null,
    child_id: null as number | null,
    remove: false,
    task_id: null as number | null,
    request_key: createRequestKey(),
    cadence: "weekly",
    next_at: null as string | null,
    until_date: null as string | null,
    revision: 1,
    is_active: true,
});
function open(value: typeof dialog.value, r?: Recurrence) {
    dialog.value = value;
    selectedRecurrence.value = r ?? null;
    form.clearErrors();
    form.request_key = createRequestKey();
    form.next_at = null;
    form.revision = r?.revision ?? 1;
}
function save() {
    if (dialog.value === "hierarchy")
        form.post(route("planning.hierarchy"), {
            preserveScroll: true,
            onSuccess: () => (dialog.value = null),
        });
    else if (dialog.value === "resume" && selectedRecurrence.value) {
        form.is_active = true;
        form.put(
            route("planning.recurrences.update", selectedRecurrence.value.id),
            { preserveScroll: true, onSuccess: () => (dialog.value = null) },
        );
    } else
        form.post(route("planning.recurrences.store"), {
            preserveScroll: true,
            onSuccess: () => (dialog.value = null),
        });
}
const pause = useForm({ revision: 1, is_active: false });
function pauseRecurrence(r: Recurrence) {
    if (
        !window.confirm(
            "تولید دستورکارهای بعدی متوقف شود؟ دستورکارهای ساخته‌شده حفظ می‌شوند.",
        )
    )
        return;
    pause.revision = r.revision;
    pause.put(route("planning.recurrences.update", r.id), {
        preserveScroll: true,
    });
}
</script>
<template>
    <PlanningLayout
        title="برنامه‌ریزی دستورکارها"
        subtitle="نماها فقط دستورکارهای مجاز شما را نمایش می‌دهند. تغییر وضعیت و تأیید همچنان از صفحهٔ دستورکار انجام می‌شود."
        ><template #actions
            ><button
                v-if="tasks.filter((t) => t.can_update).length >= 2"
                type="button"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                @click="open('hierarchy')"
            >
                مدیریت زیرکار</button
            ><button
                v-if="tasks.some((t) => t.can_repeat)"
                type="button"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm font-medium text-white"
                @click="open('recurrence')"
            >
                تکرار دستورکار
            </button></template
        >
        <form
            class="flex flex-wrap items-center gap-4 rounded-2xl border bg-white p-4"
            @submit.prevent="apply"
        >
            <label for="planning-task-q" class="sr-only">عنوان دستورکار</label
            ><input
                id="planning-task-q"
                v-model="query"
                type="search"
                maxlength="150"
                autocomplete="off"
                placeholder="جست‌وجوی عنوان…"
                class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm"
            /><label class="flex items-center gap-2 text-sm"
                ><input
                    v-model="mine"
                    type="checkbox"
                    class="rounded text-indigo-600"
                />فقط مسئولیت من</label
            ><button
                type="submit"
                class="rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
            >
                نمایش
            </button>
        </form>
        <p
            v-if="truncated"
            role="status"
            class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900"
        >
            ۲۰۰ دستورکار نخست نمایش داده می‌شود؛ جست‌وجو را محدودتر کنید.
        </p>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="v in [
                    { id: 'board', label: 'برد کار' },
                    { id: 'calendar', label: 'تقویم مهلت‌ها' },
                    { id: 'gantt', label: 'گانت' },
                ]"
                :key="v.id"
                type="button"
                :aria-pressed="view === v.id"
                class="rounded-xl border px-4 py-3 text-sm"
                :class="
                    view === v.id
                        ? 'border-indigo-200 bg-indigo-50 font-semibold text-indigo-800'
                        : 'bg-white text-slate-600'
                "
                @click="choose(v.id)"
            >
                {{ v.label }}
            </button>
        </div>
        <div
            v-if="view === 'board'"
            role="region"
            aria-label="برد دستورکارها؛ پیمایش افقی"
            tabindex="0"
            class="overflow-x-auto rounded-2xl border bg-slate-100 p-4 focus-visible:ring-2 focus-visible:ring-indigo-500"
        >
            <div class="grid min-w-[1150px] grid-cols-6 items-start gap-4">
                <section
                    v-for="column in columns"
                    :key="column.id"
                    class="min-w-0"
                >
                    <header
                        class="mb-4 flex items-center justify-between gap-2 text-sm font-semibold text-slate-700"
                    >
                        <h2>{{ column.label }}</h2>
                        <span
                            class="rounded-lg bg-white px-2 py-1 text-xs tabular-nums"
                            >{{
                                new Intl.NumberFormat("fa-IR").format(
                                    column.tasks.length,
                                )
                            }}</span
                        >
                    </header>
                    <div class="space-y-3">
                        <Link
                            v-for="task in column.tasks"
                            :key="task.id"
                            :href="route('tasks.show', task.id)"
                            class="block rounded-xl border border-slate-200 bg-white p-4 shadow-sm hover:border-indigo-300"
                            ><p
                                class="break-words text-sm font-medium leading-7 text-slate-900"
                            >
                                {{ task.title }}
                            </p>
                            <p class="mt-3 text-xs text-slate-400">
                                {{ task.assignee?.name ?? "بدون مسئول" }}
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                {{ plainDate(task.due_date) }}
                            </p></Link
                        >
                        <p
                            v-if="!column.tasks.length"
                            class="rounded-xl border border-dashed border-slate-300 p-5 text-center text-xs text-slate-400"
                        >
                            دستورکاری نیست
                        </p>
                    </div>
                </section>
            </div>
        </div>
        <section
            v-else-if="view === 'calendar'"
            class="rounded-2xl border bg-white p-5"
        >
            <h2 class="font-bold text-slate-900">به ترتیب مهلت</h2>
            <ul class="mt-4 divide-y">
                <li
                    v-for="task in dated"
                    :key="task.id"
                    class="flex flex-wrap justify-between gap-3 py-4"
                >
                    <Link
                        :href="route('tasks.show', task.id)"
                        class="min-w-0 break-words text-sm text-indigo-700"
                        >{{ task.title }}</Link
                    ><span class="text-xs text-slate-500">{{
                        plainDate(task.due_date ?? task.start_date)
                    }}</span>
                </li>
            </ul>
            <p v-if="!dated.length" class="py-10 text-sm text-slate-500">
                دستورکار تاریخ‌داری برای نمایش ندارید.
            </p>
            <p v-if="undated.length" class="mt-4 text-xs text-slate-400">
                {{
                    new Intl.NumberFormat("fa-IR").format(undated.length)
                }}
                دستورکار بدون تاریخ، در برد قابل مشاهده است.
            </p>
        </section>
        <section v-else class="min-w-0 rounded-2xl border bg-white p-5">
            <header
                class="mb-5 flex flex-wrap items-center justify-between gap-4"
            >
                <h2 class="font-bold text-slate-900">گانت ۳۱ روزه</h2>
                <div role="group" aria-label="شروع بازهٔ گانت" class="max-w-xs">
                    <JalaliDatePicker v-model="timelineStart" />
                </div>
            </header>
            <div
                role="region"
                aria-label="گانت؛ پیمایش افقی"
                tabindex="0"
                class="overflow-x-auto focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                <div class="min-w-[1400px]">
                    <div class="grid grid-cols-[250px_1fr] border-b">
                        <div class="p-3 text-sm font-semibold">دستورکار</div>
                        <div class="grid grid-cols-[repeat(31,minmax(0,1fr))]">
                            <div
                                v-for="day in timelineDays"
                                :key="day.key"
                                class="border-r p-1 text-center text-[10px] text-slate-500"
                            >
                                {{ day.label }}
                            </div>
                        </div>
                    </div>
                    <div
                        v-for="task in dated"
                        :key="task.id"
                        class="grid min-h-14 grid-cols-[250px_1fr] items-center border-b"
                    >
                        <Link
                            :href="route('tasks.show', task.id)"
                            class="break-words p-3 text-xs leading-6 text-indigo-700"
                            >{{ task.title
                            }}<span class="block text-[10px] text-slate-400"
                                >{{ plainDate(task.start_date) }} تا
                                {{ plainDate(task.due_date) }}</span
                            ></Link
                        >
                        <div
                            class="grid grid-cols-[repeat(31,minmax(0,1fr))] py-2"
                        >
                            <Link
                                :href="route('tasks.show', task.id)"
                                :style="bar(task)"
                                :aria-label="
                                    task.title +
                                    '؛ ' +
                                    plainDate(task.start_date) +
                                    ' تا ' +
                                    plainDate(task.due_date)
                                "
                                class="h-7 rounded-lg bg-indigo-400 hover:bg-indigo-500"
                            />
                        </div>
                    </div>
                </div>
            </div>
            <p v-if="!dated.length" class="py-8 text-sm text-slate-500">
                برای نمایش گانت، تاریخ شروع یا مهلت دستورکار باید ثبت شده باشد.
            </p>
        </section>
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">وابستگی‌ها</h2>
                <ul class="mt-4 space-y-3">
                    <li
                        v-for="(edge, i) in dependencies"
                        :key="i"
                        class="rounded-xl bg-slate-50 p-3 text-sm leading-7"
                    >
                        <Link
                            :href="
                                route('tasks.show', edge.predecessor_task_id)
                            "
                            class="text-indigo-700"
                            >{{ byId[edge.predecessor_task_id]?.title }}</Link
                        ><span class="mx-2 text-slate-400">← پیش‌نیازِ</span
                        ><Link
                            :href="route('tasks.show', edge.successor_task_id)"
                            class="text-indigo-700"
                            >{{ byId[edge.successor_task_id]?.title }}</Link
                        >
                    </li>
                </ul>
                <p
                    v-if="!dependencies.length"
                    class="py-8 text-sm text-slate-500"
                >
                    بین دستورکارهای این نما وابستگی ثبت نشده است.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">ساختار زیرکارها</h2>
                <ul class="mt-4 space-y-3">
                    <li
                        v-for="edge in hierarchy"
                        :key="edge.id"
                        class="rounded-xl bg-slate-50 p-3 text-sm leading-7"
                    >
                        <span class="font-semibold">{{
                            byId[edge.parent_id]?.title
                        }}</span
                        ><span class="mx-2 text-slate-400">←</span
                        ><Link
                            :href="route('tasks.show', edge.child_id)"
                            class="text-indigo-700"
                            >{{ byId[edge.child_id]?.title }}</Link
                        >
                    </li>
                </ul>
                <p v-if="!hierarchy.length" class="py-8 text-sm text-slate-500">
                    زیرکاری در این نما ثبت نشده است.
                </p>
                <p class="text-xs leading-6 text-slate-400">
                    پایان یک زیرکار، وضعیت والد را خودکار تغییر نمی‌دهد.
                </p>
            </section>
        </div>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-bold text-slate-900">تکرارهای تعریف‌شدهٔ من</h2>
            <p class="mt-3 text-xs leading-6 text-slate-500">
                الگو هنگام ثبت ثابت می‌شود. در زمان اجرا مجوزها و مسئول دوباره
                بررسی می‌شوند. پس از قطعی طولانی، یک نوبت عقب‌افتاده ساخته
                می‌شود و نوبت بعد به آینده می‌رود.
            </p>
            <FormErrors :errors="pause.errors" />
            <div
                v-for="r in recurrences"
                :key="r.id"
                class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border p-4"
            >
                <div class="min-w-0">
                    <h3 class="break-words text-sm font-semibold">
                        {{ r.template_title }}
                    </h3>
                    <p class="mt-2 text-xs leading-6 text-slate-500">
                        {{ cadenceLabels[r.cadence] }} · نوبت بعد:
                        {{ meetingDate(r.next_at) }}
                    </p>
                    <p v-if="!r.is_active" class="mt-2 text-xs text-amber-700">
                        {{
                            r.paused_reason === "authorization_changed"
                                ? "متوقف به علت تغییر دسترسی"
                                : r.paused_reason === "template_invalid"
                                  ? "متوقف به علت نامعتبر شدن الگو"
                                  : r.paused_reason === "finished"
                                    ? "بازه پایان یافته است"
                                    : "متوقف توسط شما"
                        }}
                    </p>
                </div>
                <button
                    v-if="r.is_active"
                    type="button"
                    class="rounded-xl border px-4 py-2 text-sm text-rose-700"
                    @click="pauseRecurrence(r)"
                >
                    توقف تکرار</button
                ><button
                    v-else
                    type="button"
                    class="rounded-xl border px-4 py-2 text-sm text-indigo-700"
                    @click="open('resume', r)"
                >
                    تنظیم شروع دوباره
                </button>
            </div>
            <p v-if="!recurrences.length" class="py-8 text-sm text-slate-500">
                برنامهٔ تکراری ثبت نکرده‌اید.
            </p>
        </section>
        <Modal :show="Boolean(dialog)" @close="dialog = null"
            ><form
                class="max-h-[85dvh] space-y-5 overflow-y-auto overscroll-contain p-6"
                @submit.prevent="save"
            >
                <h2 class="text-lg font-bold text-slate-900">
                    {{
                        dialog === "hierarchy"
                            ? "مدیریت زیرکار"
                            : dialog === "resume"
                              ? "شروع دوبارهٔ تکرار"
                              : "تکرار دستورکار"
                    }}
                </h2>
                <FormErrors :errors="form.errors" /><template
                    v-if="dialog === 'hierarchy'"
                    ><p class="text-sm leading-7 text-slate-500">
                        برای اتصال یا جداکردن زیرکار باید اجازهٔ ویرایش هر دو
                        دستورکار را داشته باشید.
                    </p>
                    <div
                        v-for="field in ['parent_id', 'child_id'] as const"
                        :key="field"
                    >
                        <label :for="field" class="mb-2 block text-sm">{{
                            field === "parent_id" ? "دستورکار والد" : "زیرکار"
                        }}</label
                        ><select
                            :id="field"
                            v-model.number="form[field]"
                            required
                            class="w-full rounded-xl border-slate-300 text-sm"
                        >
                            <option :value="null" disabled>
                                انتخاب دستورکار
                            </option>
                            <option
                                v-for="t in tasks.filter((t) => t.can_update)"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.title }}
                            </option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.remove" type="checkbox" />این
                        ارتباط جدا شود</label
                    ></template
                ><template v-else
                    ><div v-if="dialog === 'recurrence'">
                        <label for="recurring-task" class="mb-2 block text-sm"
                            >دستورکار مبنا</label
                        ><select
                            id="recurring-task"
                            v-model.number="form.task_id"
                            required
                            class="w-full rounded-xl border-slate-300 text-sm"
                        >
                            <option :value="null" disabled>
                                انتخاب دستورکار
                            </option>
                            <option
                                v-for="t in tasks.filter((t) => t.can_repeat)"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.title }}
                            </option>
                        </select>
                    </div>
                    <div v-if="dialog === 'recurrence'">
                        <label
                            for="recurrence-cadence"
                            class="mb-2 block text-sm"
                            >دورهٔ تکرار</label
                        ><select
                            id="recurrence-cadence"
                            v-model="form.cadence"
                            class="w-full rounded-xl border-slate-300 text-sm"
                        >
                            <option
                                v-for="(label, key) in cadenceLabels"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </div>
                    <div role="group" aria-label="شروع نوبت بعد؛ ساعت تهران">
                        <p class="mb-2 text-sm">شروع نوبت بعد — ساعت تهران</p>
                        <JalaliDateTimePicker v-model="form.next_at" />
                    </div>
                    <div
                        v-if="dialog === 'recurrence'"
                        role="group"
                        aria-label="پایان تکرار اختیاری"
                    >
                        <p class="mb-2 text-sm">تا تاریخ — اختیاری</p>
                        <JalaliDatePicker v-model="form.until_date" /></div
                ></template>
                <footer class="flex justify-end gap-3">
                    <button
                        type="button"
                        class="rounded-xl border px-4 py-3 text-sm"
                        @click="dialog = null"
                    >
                        انصراف</button
                    ><button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        {{ form.processing ? "در حال ثبت…" : "ذخیره" }}
                    </button>
                </footer>
            </form></Modal
        ></PlanningLayout
    >
</template>
