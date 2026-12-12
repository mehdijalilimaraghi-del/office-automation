<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { meetingDate, meetingStatus, type Meeting } from "@/types/planning";
const props = defineProps<{
    meetings: {
        data: Meeting[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    calendar: Meeting[];
    calendarTruncated: boolean;
    filters: { q?: string; status?: string; from: string; to: string };
}>();
const page = usePage();
const view = ref(
    new URLSearchParams(page.url.split("?")[1] ?? "").get("view") === "list"
        ? "list"
        : "calendar",
);
const search = ref(props.filters.q ?? "");
const status = ref(props.filters.status ?? "");
const from = ref<string | null>(props.filters.from);
const to = ref<string | null>(props.filters.to);
function apply() {
    router.get(
        route("planning.index"),
        {
            q: search.value,
            status: status.value,
            from: from.value,
            to: to.value,
            view: view.value,
        },
        { preserveState: true, replace: true },
    );
}
function changeView(value: string) {
    view.value = value;
    apply();
}
const dateKey = (d: Date) => d.toISOString().slice(0, 10);
const days = computed(() => {
    const list: Array<{
        key: string;
        label: string;
        events: Meeting[];
    } | null> = [];
    const start = new Date(props.filters.from + "T12:00:00Z");
    const end = new Date(props.filters.to + "T12:00:00Z");
    for (let i = 0; i < (start.getUTCDay() + 1) % 7; i++) list.push(null);
    for (let d = new Date(start); d <= end; d.setUTCDate(d.getUTCDate() + 1)) {
        const key = dateKey(d);
        list.push({
            key,
            label: new Intl.DateTimeFormat("fa-IR", {
                day: "numeric",
                month: "short",
                timeZone: "UTC",
            }).format(d),
            events: props.calendar.filter(
                (e) =>
                    new Intl.DateTimeFormat("en-CA", {
                        timeZone: "Asia/Tehran",
                        year: "numeric",
                        month: "2-digit",
                        day: "2-digit",
                    }).format(new Date(e.starts_at)) <= key &&
                    new Intl.DateTimeFormat("en-CA", {
                        timeZone: "Asia/Tehran",
                        year: "numeric",
                        month: "2-digit",
                        day: "2-digit",
                    }).format(new Date(e.ends_at)) >= key,
            ),
        });
    }
    return list;
});
function shift(n: number) {
    const start = new Date(props.filters.from + "T12:00:00Z");
    const end = new Date(props.filters.to + "T12:00:00Z");
    const length = Math.round((end.getTime() - start.getTime()) / 86400000) + 1;
    start.setUTCDate(start.getUTCDate() + n * length);
    end.setUTCDate(end.getUTCDate() + n * length);
    from.value = dateKey(start);
    to.value = dateKey(end);
    apply();
}
</script>
<template>
    <PlanningLayout
        title="جلسات و تقویم"
        subtitle="جلسات، دعوت‌های دریافتی و زمان‌های برنامه‌ریزی‌شدهٔ خود را پیگیری کنید."
        ><template #actions
            ><a
                :href="
                    route('planning.calendar', {
                        from: filters.from,
                        to: filters.to,
                    })
                "
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >دریافت فایل تقویم</a
            ><Link
                :href="route('planning.meetings.create')"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white"
                >جلسهٔ جدید</Link
            ></template
        >
        <section class="rounded-2xl border bg-white p-4 sm:p-5">
            <form
                class="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-5"
                @submit.prevent="apply"
            >
                <div>
                    <label for="meeting-q" class="mb-2 block text-sm"
                        >موضوع جلسه</label
                    ><input
                        id="meeting-q"
                        v-model="search"
                        type="search"
                        name="q"
                        autocomplete="off"
                        placeholder="جست‌وجوی موضوع…"
                        class="w-full rounded-xl border-slate-300 text-sm"
                    />
                </div>
                <div>
                    <label
                        for="meeting-filter-status"
                        class="mb-2 block text-sm"
                        >وضعیت</label
                    ><select
                        id="meeting-filter-status"
                        v-model="status"
                        class="w-full rounded-xl border-slate-300 text-sm"
                    >
                        <option value="">همه</option>
                        <option
                            v-for="(label, key) in meetingStatus"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                </div>
                <div role="group" aria-label="ابتدای بازه">
                    <p class="mb-2 text-sm">از تاریخ</p>
                    <JalaliDatePicker v-model="from" />
                </div>
                <div role="group" aria-label="انتهای بازه">
                    <p class="mb-2 text-sm">تا تاریخ</p>
                    <JalaliDatePicker v-model="to" />
                </div>
                <button
                    class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-medium text-white"
                    type="submit"
                >
                    نمایش
                </button>
            </form>
        </section>
        <section class="min-w-0 rounded-2xl border bg-white p-4 sm:p-6">
            <header
                class="mb-5 flex flex-wrap items-center justify-between gap-4"
            >
                <h2 class="font-bold text-slate-900">برنامهٔ من</h2>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="v in [
                            { id: 'calendar', label: 'تقویم' },
                            { id: 'list', label: 'فهرست' },
                        ]"
                        :key="v.id"
                        type="button"
                        :aria-pressed="view === v.id"
                        class="rounded-xl px-4 py-2 text-sm"
                        :class="
                            view === v.id
                                ? 'bg-indigo-100 font-semibold text-indigo-800'
                                : 'bg-slate-50 text-slate-600'
                        "
                        @click="changeView(v.id)"
                    >
                        {{ v.label }}</button
                    ><button
                        type="button"
                        class="rounded-xl border px-3 py-2 text-sm"
                        @click="shift(-1)"
                    >
                        بازهٔ قبل</button
                    ><button
                        type="button"
                        class="rounded-xl border px-3 py-2 text-sm"
                        @click="shift(1)"
                    >
                        بازهٔ بعد
                    </button>
                </div>
            </header>
            <p
                v-if="calendarTruncated"
                role="status"
                class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900"
            >
                بازه را کوچک‌تر کنید؛ ۵۰۰ جلسهٔ نخست نمایش داده می‌شود.
            </p>
            <div
                v-if="view === 'calendar'"
                role="region"
                aria-label="تقویم جلسات؛ برای مشاهده روزهای بیشتر پیمایش کنید"
                tabindex="0"
                class="overflow-x-auto focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                <div class="min-w-[700px]">
                    <div class="grid grid-cols-7 border-b">
                        <div
                            v-for="day in [
                                'شنبه',
                                'یکشنبه',
                                'دوشنبه',
                                'سه‌شنبه',
                                'چهارشنبه',
                                'پنجشنبه',
                                'جمعه',
                            ]"
                            :key="day"
                            class="px-2 py-3 text-center text-xs font-semibold text-slate-500"
                        >
                            {{ day }}
                        </div>
                    </div>
                    <div class="grid grid-cols-7">
                        <div
                            v-for="(day, i) in days"
                            :key="i"
                            class="min-h-28 border-b border-l border-slate-100 p-2"
                            :class="!day ? 'bg-slate-50' : ''"
                        >
                            <template v-if="day"
                                ><p class="mb-2 text-xs text-slate-500">
                                    {{ day.label }}
                                </p>
                                <Link
                                    v-for="event in day.events"
                                    :key="event.id"
                                    :href="
                                        route(
                                            'planning.meetings.show',
                                            event.id,
                                        )
                                    "
                                    class="mb-1 block break-words rounded-lg bg-indigo-50 px-2 py-2 text-xs leading-5 text-indigo-900"
                                    :class="
                                        event.status === 'cancelled'
                                            ? 'line-through opacity-60'
                                            : ''
                                    "
                                    >{{ event.title
                                    }}<span
                                        class="mt-1 block text-[11px] text-indigo-500"
                                        >{{
                                            new Intl.DateTimeFormat("fa-IR", {
                                                timeZone: "Asia/Tehran",
                                                hour: "2-digit",
                                                minute: "2-digit",
                                            }).format(new Date(event.starts_at))
                                        }}</span
                                    ></Link
                                ></template
                            >
                        </div>
                    </div>
                </div>
            </div>
            <div v-else class="space-y-3">
                <Link
                    v-for="m in meetings.data"
                    :key="m.id"
                    :href="route('planning.meetings.show', m.id)"
                    class="flex flex-wrap items-start justify-between gap-3 rounded-xl border p-4 hover:bg-slate-50"
                    ><div class="min-w-0">
                        <h3 class="break-words font-semibold text-slate-900">
                            {{ m.title }}
                        </h3>
                        <p class="mt-2 text-sm text-slate-500">
                            {{ meetingDate(m.starts_at) }}
                        </p>
                        <p class="mt-1 text-xs text-slate-400">
                            برگزارکننده: {{ m.organizer?.name }}
                        </p>
                    </div>
                    <span
                        class="rounded-lg bg-slate-100 px-3 py-1 text-xs text-slate-600"
                        >{{ meetingStatus[m.status] }}</span
                    ></Link
                >
                <p
                    v-if="!meetings.data.length"
                    class="py-12 text-center text-sm text-slate-500"
                >
                    جلسه‌ای در این بازه ندارید.
                </p>
                <Pagination :data="meetings" />
            </div></section
    ></PlanningLayout>
</template>
