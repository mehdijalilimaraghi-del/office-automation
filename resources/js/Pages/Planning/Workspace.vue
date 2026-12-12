<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
import { meetingDate, type Meeting } from "@/types/planning";
interface WorkTask {
    id: number;
    title: string;
    status: string;
    due_date?: string | null;
}
interface Referral {
    id: number;
    task?: WorkTask;
}
defineProps<{
    cartable: {
        summary: Record<string, number>;
        myTasks: WorkTask[];
        pendingApprovals: WorkTask[];
        referrals: Referral[];
        correspondenceItems: Array<{ id: number; subject: string }>;
    };
    documents: Array<{
        id: number;
        title: string;
        archive_kind: string | null;
    }>;
    meetings: Meeting[];
    activity: Array<{ id: number; event: string; created_at: string }>;
}>();
const summaryLabels: Record<string, string> = {
    my_tasks: "دستورکارهای من",
    pending_approvals: "منتظر بررسی من",
    referrals: "ارجاع‌های من",
    correspondence_referrals: "مکاتبات قابل اقدام",
};
</script>
<template>
    <PlanningLayout
        title="کارهای من"
        subtitle="نمای شخصی کارها، بررسی‌ها، جلسات و اسناد شما؛ با همان مجوزهای ماژول‌های اصلی."
        ><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article
                v-for="(label, key) in summaryLabels"
                :key="key"
                class="rounded-2xl border bg-white p-5"
            >
                <p class="text-sm text-slate-500">{{ label }}</p>
                <p class="mt-4 text-3xl font-bold tabular-nums text-slate-900">
                    {{
                        new Intl.NumberFormat("fa-IR").format(
                            cartable.summary[key] ?? 0,
                        )
                    }}
                </p>
            </article>
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section
                v-for="section in [
                    { label: 'دستورکارهای من', items: cartable.myTasks },
                    {
                        label: 'بررسی‌های در انتظار من',
                        items: cartable.pendingApprovals,
                    },
                ]"
                :key="section.label"
                class="rounded-2xl border bg-white p-5"
            >
                <h2 class="font-bold text-slate-900">{{ section.label }}</h2>
                <ul v-if="section.items.length" class="mt-4 divide-y">
                    <li v-for="t in section.items" :key="t.id">
                        <Link
                            :href="route('tasks.show', t.id)"
                            class="block break-words py-3 text-sm leading-7 text-indigo-700"
                            >{{ t.title }}</Link
                        >
                    </li>
                </ul>
                <p v-else class="py-8 text-sm text-slate-500">
                    موردی در انتظار شما نیست.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">جلسات هفت روز آینده</h2>
                <ul v-if="meetings.length" class="mt-4 space-y-3">
                    <li v-for="m in meetings" :key="m.id">
                        <Link
                            :href="route('planning.meetings.show', m.id)"
                            class="block rounded-xl border p-3"
                            ><p
                                class="break-words text-sm font-semibold text-indigo-700"
                            >
                                {{ m.title }}
                            </p>
                            <p class="mt-2 text-xs leading-6 text-slate-500">
                                {{ meetingDate(m.starts_at) }}
                            </p></Link
                        >
                    </li>
                </ul>
                <p v-else class="py-8 text-sm text-slate-500">
                    جلسه‌ای در این بازه ندارید.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">ارجاع‌ها و مکاتبات</h2>
                <ul class="mt-4 divide-y">
                    <li
                        v-for="referral in cartable.referrals"
                        :key="'task-' + referral.id"
                    >
                        <Link
                            v-if="referral.task"
                            :href="route('tasks.show', referral.task.id)"
                            class="block break-words py-3 text-sm text-indigo-700"
                            >{{ referral.task.title }}</Link
                        >
                    </li>
                    <li
                        v-for="letter in cartable.correspondenceItems"
                        :key="'letter-' + letter.id"
                    >
                        <Link
                            :href="route('correspondence.show', letter.id)"
                            class="block break-words py-3 text-sm text-indigo-700"
                            >{{ letter.subject }}</Link
                        >
                    </li>
                </ul>
                <p
                    v-if="
                        !cartable.referrals.length &&
                        !cartable.correspondenceItems.length
                    "
                    class="py-8 text-sm text-slate-500"
                >
                    ارجاعی در انتظار اقدام ندارید.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">اسناد ثبت‌شدهٔ من</h2>
                <ul v-if="documents.length" class="mt-4 divide-y">
                    <li v-for="d in documents" :key="d.id">
                        <a
                            :href="
                                d.archive_kind
                                    ? route('archive.show', d.id)
                                    : route('documents.download', d.id)
                            "
                            class="block break-words py-3 text-sm text-indigo-700"
                            >{{ d.title }}</a
                        >
                    </li>
                </ul>
                <p v-else class="py-8 text-sm text-slate-500">
                    سند قابل مشاهده‌ای ثبت نکرده‌اید.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-bold text-slate-900">آخرین فعالیت‌های من</h2>
                <ul class="mt-4 space-y-4">
                    <li v-for="item in activity" :key="item.id">
                        <p class="text-sm text-slate-700">
                            {{
                                item.event.startsWith("planning.")
                                    ? "ثبت تغییر در برنامه‌ریزی"
                                    : item.event.startsWith("sales.")
                                      ? "ثبت تغییر در فروش"
                                      : "ثبت فعالیت در سامانه"
                            }}
                        </p>
                        <p class="mt-1 text-xs text-slate-400">
                            {{ meetingDate(item.created_at) }}
                        </p>
                    </li>
                </ul>
                <p v-if="!activity.length" class="py-8 text-sm text-slate-500">
                    فعالیتی برای نمایش ثبت نشده است.
                </p>
            </section>
        </div></PlanningLayout
    >
</template>
