<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
import JalaliDateTimePicker from "@/Components/JalaliDateTimePicker.vue";
import FormErrors from "@/Components/SalesErrors.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import { localMeetingInput, type Meeting } from "@/types/planning";
const props = defineProps<{
    meeting: Meeting | null;
    users: Array<{ id: number; name: string }>;
}>();
const m = props.meeting;
const search = ref("");
const users = computed(() =>
    props.users.filter((u) => u.name.includes(search.value)),
);
const form = useForm({
    revision: m?.revision ?? 1,
    title: m?.title ?? "",
    location: m?.location ?? "",
    starts_at: m ? localMeetingInput(m.starts_at) : (null as string | null),
    ends_at: m ? localMeetingInput(m.ends_at) : (null as string | null),
    status: m?.status === "scheduled" ? "scheduled" : "draft",
    agenda: m?.agenda.length ? [...m.agenda] : [""],
    participant_ids: m?.participants?.map((p) => p.user_id) ?? ([] as number[]),
    reminder_minutes: m?.reminder_minutes ?? 15,
});
useSalesDraftGuard(() => form.isDirty && !form.processing);
function save() {
    form.transform((v) => ({ ...v, agenda: v.agenda.filter((i) => i.trim()) }));
    if (m) form.put(route("planning.meetings.update", m.id));
    else form.post(route("planning.meetings.store"));
}
</script>
<template>
    <PlanningLayout
        :title="meeting ? 'ویرایش جلسه' : 'جلسهٔ جدید'"
        subtitle="جلسه و محتوای آن فقط برای شما و افراد دعوت‌شده قابل مشاهده است."
        ><template #actions
            ><Link
                :href="
                    meeting
                        ? route('planning.meetings.show', meeting.id)
                        : route('planning.index')
                "
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت</Link
            ></template
        >
        <form class="space-y-6" @submit.prevent="save">
            <FormErrors :errors="form.errors" />
            <div
                class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]"
            >
                <div class="min-w-0 space-y-6">
                    <section
                        class="space-y-5 rounded-2xl border bg-white p-5 sm:p-7"
                    >
                        <h2 class="text-lg font-bold text-slate-900">
                            مشخصات و زمان جلسه
                        </h2>
                        <div>
                            <label
                                for="meeting-title"
                                class="mb-2 block text-sm font-medium"
                                >موضوع جلسه</label
                            ><input
                                id="meeting-title"
                                v-model="form.title"
                                name="title"
                                required
                                maxlength="255"
                                autocomplete="off"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            />
                        </div>
                        <div>
                            <label
                                for="meeting-location"
                                class="mb-2 block text-sm font-medium"
                                >محل یا نشانی برگزاری آنلاین</label
                            ><input
                                id="meeting-location"
                                v-model="form.location"
                                name="location"
                                maxlength="500"
                                autocomplete="off"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            />
                        </div>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div
                                role="group"
                                aria-labelledby="meeting-start-label"
                            >
                                <p
                                    id="meeting-start-label"
                                    class="mb-2 text-sm font-medium"
                                >
                                    شروع جلسه — ساعت تهران
                                </p>
                                <JalaliDateTimePicker
                                    v-model="form.starts_at"
                                />
                            </div>
                            <div
                                role="group"
                                aria-labelledby="meeting-end-label"
                            >
                                <p
                                    id="meeting-end-label"
                                    class="mb-2 text-sm font-medium"
                                >
                                    پایان جلسه — ساعت تهران
                                </p>
                                <JalaliDateTimePicker v-model="form.ends_at" />
                            </div>
                        </div>
                        <p class="text-xs leading-6 text-slate-500">
                            با تغییر زمان جلسه، تأیید حضور قبلی دوباره درخواست
                            می‌شود.
                        </p>
                    </section>
                    <section
                        class="space-y-4 rounded-2xl border bg-white p-5 sm:p-7"
                    >
                        <h2 class="text-lg font-bold text-slate-900">
                            دستور جلسه
                        </h2>
                        <p class="text-sm leading-7 text-slate-500">
                            موضوع‌ها را به ترتیب بررسی وارد کنید.
                        </p>
                        <div
                            v-for="(_, i) in form.agenda"
                            :key="i"
                            class="flex items-start gap-3"
                        >
                            <label
                                :for="'agenda-' + i"
                                class="pt-3 text-sm text-slate-400"
                                >{{
                                    new Intl.NumberFormat("fa-IR").format(i + 1)
                                }}</label
                            ><textarea
                                :id="'agenda-' + i"
                                v-model="form.agenda[i]"
                                :aria-label="'موضوع ' + (i + 1)"
                                rows="2"
                                maxlength="1000"
                                class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm"
                            /><button
                                type="button"
                                class="rounded-lg px-2 py-3 text-xs text-rose-700"
                                :aria-label="'حذف موضوع ' + (i + 1)"
                                @click="form.agenda.splice(i, 1)"
                            >
                                حذف
                            </button>
                        </div>
                        <button
                            v-if="form.agenda.length < 50"
                            type="button"
                            class="rounded-xl border px-4 py-3 text-sm font-medium text-indigo-700"
                            @click="form.agenda.push('')"
                        >
                            افزودن موضوع
                        </button>
                    </section>
                </div>
                <aside class="min-w-0 space-y-6">
                    <section class="rounded-2xl border bg-white p-5">
                        <h2 class="font-bold text-slate-900">دعوت‌شده‌ها</h2>
                        <label for="participant-search" class="sr-only"
                            >جست‌وجوی همکار</label
                        ><input
                            id="participant-search"
                            v-model="search"
                            type="search"
                            name="participant_search"
                            autocomplete="off"
                            placeholder="نام همکار…"
                            class="mt-4 w-full rounded-xl border-slate-300 text-sm"
                        />
                        <p class="mt-3 text-xs text-slate-500">
                            {{
                                new Intl.NumberFormat("fa-IR").format(
                                    form.participant_ids.length,
                                )
                            }}
                            نفر انتخاب شده
                        </p>
                        <div
                            class="mt-3 max-h-80 space-y-1 overflow-y-auto overscroll-contain"
                        >
                            <label
                                v-for="user in users"
                                :key="user.id"
                                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-2 py-3 hover:bg-slate-50"
                                ><input
                                    v-model="form.participant_ids"
                                    type="checkbox"
                                    :value="user.id"
                                    class="rounded border-slate-300 text-indigo-600"
                                /><span class="break-words text-sm">{{
                                    user.name
                                }}</span></label
                            >
                            <p
                                v-if="!users.length"
                                class="py-5 text-sm text-slate-500"
                            >
                                همکاری با این نام پیدا نشد.
                            </p>
                        </div>
                    </section>
                    <section class="space-y-4 rounded-2xl border bg-white p-5">
                        <h2 class="font-bold text-slate-900">
                            انتشار و یادآوری
                        </h2>
                        <div>
                            <label
                                for="meeting-status"
                                class="mb-2 block text-sm"
                                >وضعیت</label
                            ><select
                                id="meeting-status"
                                v-model="form.status"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            >
                                <option
                                    v-if="meeting?.status !== 'scheduled'"
                                    value="draft"
                                >
                                    پیش‌نویس — بدون ارسال دعوت
                                </option>
                                <option value="scheduled">
                                    برنامه‌ریزی‌شده — ارسال دعوت
                                </option>
                            </select>
                        </div>
                        <div>
                            <label
                                for="meeting-reminder"
                                class="mb-2 block text-sm"
                                >یادآوری پیش از جلسه</label
                            ><select
                                id="meeting-reminder"
                                v-model.number="form.reminder_minutes"
                                class="w-full rounded-xl border-slate-300 text-sm"
                            >
                                <option :value="0">بدون یادآوری</option>
                                <option :value="5">۵ دقیقه</option>
                                <option :value="15">۱۵ دقیقه</option>
                                <option :value="30">۳۰ دقیقه</option>
                                <option :value="60">یک ساعت</option>
                                <option :value="1440">یک روز</option>
                            </select>
                        </div>
                        <p class="text-xs leading-6 text-slate-500">
                            دعوت و یادآوری در اعلان‌های سامانه نمایش داده
                            می‌شود. دعوت خارجی یا ایمیل خودکار ارسال نمی‌شود.
                        </p>
                        <button
                            :disabled="form.processing"
                            type="submit"
                            class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white disabled:opacity-50"
                        >
                            {{
                                form.processing
                                    ? "در حال ذخیره…"
                                    : "ذخیرهٔ جلسه"
                            }}
                        </button>
                    </section>
                </aside>
            </div>
        </form></PlanningLayout
    >
</template>
