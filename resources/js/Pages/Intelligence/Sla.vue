<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { computed, ref } from "vue";
import { Link, useForm, router } from "@inertiajs/vue3";
import IntelligenceLayout from "@/Components/IntelligenceLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import {
    sourceLabels,
    statusLabels,
    basisLabels,
    recipientLabels,
    slaStatuses,
    errorLabels,
    intelligenceDate,
    type SourceOption,
} from "@/types/intelligence";
import type { OperationsPage } from "@/types/operations";
type Policy = {
    id: number;
    revision: number;
    name: string;
    source_type: string;
    statuses: string[];
    basis: string;
    duration_minutes: number;
    escalation_minutes: number;
    warning_recipient: string;
    escalation_recipient: string;
    department_id: number | null;
    is_active: boolean;
};
const props = defineProps<{
    policies: Policy[];
    cases: OperationsPage<{
        id: number;
        policy_id: number;
        status: string;
        due_at: string;
        warned_at: string | null;
        escalated_at: string | null;
        error_code: string | null;
        title: string;
        url: string | null;
    }>;
    sources: SourceOption[];
    departments: Array<{ id: number; name: string }>;
    filters: { policy_id?: number; status?: string };
    canManage: boolean;
}>();
const filters = ref({
    policy_id: props.filters.policy_id ?? "",
    status: props.filters.status ?? "active",
});
const editing = ref(false);
const selected = ref<number | null>(null);
const form = useForm({
    revision: 1,
    name: "",
    source_type: "task",
    statuses: ["todo", "observed", "in_progress", "submitted"],
    basis: "created_at",
    duration_minutes: 1440,
    escalation_minutes: 1440,
    warning_recipient: "owner",
    escalation_recipient: "manager",
    department_id: null as number | null,
    is_active: false,
});
const source = computed(() =>
    props.sources.find((source) => source.type === form.source_type),
);
useSalesDraftGuard(() => editing.value && form.isDirty && !form.processing);
function edit(policy: Policy | null) {
    selected.value = policy?.id ?? null;
    form.defaults({
        revision: policy?.revision ?? 1,
        name: policy?.name ?? "",
        source_type: policy?.source_type ?? "task",
        statuses: [
            ...(policy?.statuses ?? [
                "todo",
                "observed",
                "in_progress",
                "submitted",
            ]),
        ],
        basis: policy?.basis ?? "created_at",
        duration_minutes: policy?.duration_minutes ?? 1440,
        escalation_minutes: policy?.escalation_minutes ?? 1440,
        warning_recipient: policy?.warning_recipient ?? "owner",
        escalation_recipient: policy?.escalation_recipient ?? "manager",
        department_id: policy?.department_id ?? null,
        is_active: policy?.is_active ?? false,
    });
    form.reset();
    form.clearErrors();
    editing.value = true;
}
function changeSource() {
    form.statuses = [...(source.value?.statuses ?? [])];
    form.basis = source.value?.bases[0] ?? "created_at";
}
function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
            form.defaults();
        },
    };
    if (selected.value)
        form.put(route("intelligence.sla.update", selected.value), options);
    else form.post(route("intelligence.sla.store"), options);
}
const duration = (minutes: number) =>
    minutes >= 1440
        ? `${(minutes / 1440).toLocaleString("fa-IR")} روز تقویمی`
        : minutes >= 60
          ? `${(minutes / 60).toLocaleString("fa-IR")} ساعت`
          : `${minutes.toLocaleString("fa-IR")} دقیقه`;
</script>
<template>
    <IntelligenceLayout
        title="مهلت پاسخ و ارجاع تأخیر"
        subtitle="تعیین کنید هر کار از چه زمانی مهلت دارد و اگر انجام نشد، چه کسی برای پیگیری اعلان بگیرد. این سیاست‌ها کاری را خودکار تأیید نمی‌کنند."
        ><template #actions
            ><button
                v-if="canManage"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="edit(null)"
            >
                سیاست جدید
            </button></template
        >
        <p
            v-if="!canManage"
            class="rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-600"
        >
            تنظیم سیاست در اختیار مدیران واحد و مسئولان دارای مجوز گردش کار است؛
            محتوای موارد همچنان تابع دسترسی ماژول اصلی است.
        </p>
        <form
            v-if="editing && canManage"
            class="space-y-6 rounded-2xl border bg-white p-5 sm:p-6"
            @submit.prevent="save"
        >
            <h2 class="font-semibold">
                {{ selected ? "ویرایش سیاست" : "سیاست زمان پاسخ جدید" }}
            </h2>
            <Errors :errors="form.errors" /><label class="block text-sm"
                >نام قابل تشخیص سیاست<input
                    v-model="form.name"
                    required
                    maxlength="150"
                    placeholder="مثلاً بررسی اولیهٔ درخواست خرید"
                    class="mt-2 w-full"
            /></label>
            <fieldset class="space-y-5 rounded-xl border p-4">
                <legend class="px-2 text-sm font-semibold">
                    کدام کارها بررسی شوند؟
                </legend>
                <div class="grid gap-5 sm:grid-cols-2">
                    <label class="text-sm"
                        >نوع کار<select
                            v-model="form.source_type"
                            class="mt-2 w-full"
                            @change="changeSource"
                        >
                            <option
                                v-for="source in sources"
                                :key="source.type"
                                :value="source.type"
                            >
                                {{ source.label }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >محدودکردن به واحد<select
                            v-model="form.department_id"
                            class="mt-2 w-full"
                        >
                            <option :value="null">
                                همهٔ مواردی که اجازهٔ مشاهده دارم
                            </option>
                            <option
                                v-for="unit in departments"
                                :key="unit.id"
                                :value="unit.id"
                            >
                                {{ unit.name }}
                            </option>
                        </select></label
                    >
                </div>
                <div>
                    <p class="text-sm">وضعیت‌های مشمول</p>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <label
                            v-for="status in source?.statuses"
                            :key="status"
                            class="flex items-center gap-2 rounded-xl border p-3 text-xs"
                            ><input
                                v-model="form.statuses"
                                type="checkbox"
                                :value="status"
                                class="rounded"
                            />{{ statusLabels[status] ?? status }}</label
                        >
                    </div>
                </div>
            </fieldset>
            <fieldset class="rounded-xl border p-4">
                <legend class="px-2 text-sm font-semibold">
                    چه مهلتی در نظر گرفته شود؟
                </legend>
                <div class="grid gap-5 sm:grid-cols-3">
                    <label class="text-sm"
                        >مبدأ محاسبه<select
                            v-model="form.basis"
                            class="mt-2 w-full"
                        >
                            <option
                                v-for="basis in source?.bases"
                                :key="basis"
                                :value="basis"
                            >
                                {{ basisLabels[basis] }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >مهلت پس از مبدأ (دقیقه)<PersianNumberInput
                            v-model="form.duration_minutes"
                            required
                            :min="1"
                            :max="525600"
                            class="mt-2 w-full"
                        /><span class="mt-2 block text-xs text-slate-500">{{
                            duration(form.duration_minutes)
                        }}</span></label
                    ><label class="text-sm"
                        >فاصله تا ارجاع تأخیر (دقیقه)<PersianNumberInput
                            v-model="form.escalation_minutes"
                            required
                            :min="0"
                            :max="525600"
                            class="mt-2 w-full"
                        /><span class="mt-2 block text-xs text-slate-500"
                            >پس از پایان مهلت؛ صفر یعنی ارجاع فوری</span
                        ></label
                    >
                </div>
                <p class="mt-4 text-xs leading-7 text-slate-500">
                    زمان به صورت پیوستهٔ تقویمی محاسبه می‌شود؛ تعطیلی و ساعت
                    کاری از این مدت کم نمی‌شوند. مبنای تاریخ سررسید، ابتدای آن
                    روز به وقت تهران است.
                </p>
            </fieldset>
            <fieldset class="grid gap-5 rounded-xl border p-4 sm:grid-cols-2">
                <legend class="px-2 text-sm font-semibold">
                    اعلان به چه کسی برسد؟
                </legend>
                <label class="text-sm"
                    >پس از پایان مهلت<select
                        v-model="form.warning_recipient"
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="(label, key) in recipientLabels"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >هنگام ارجاع تأخیر<select
                        v-model="form.escalation_recipient"
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="(label, key) in recipientLabels"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
            </fieldset>
            <p
                class="rounded-xl bg-indigo-50 p-4 text-sm leading-8 text-indigo-900"
            >
                برای {{ sourceLabels[form.source_type] }}، از
                {{ basisLabels[form.basis] }} مهلت
                {{ duration(form.duration_minutes) }} در نظر گرفته می‌شود. در
                صورت تأخیر، ابتدا به
                {{ recipientLabels[form.warning_recipient] }} و پس از
                {{ duration(form.escalation_minutes) }} دیگر به
                {{ recipientLabels[form.escalation_recipient] }} اعلان داده
                می‌شود. هر مخاطب باید اجازهٔ مشاهدهٔ خود مورد را داشته باشد.
            </p>
            <label class="flex items-center gap-3 text-sm"
                ><input
                    v-model="form.is_active"
                    type="checkbox"
                    class="rounded"
                />این سیاست فعال باشد</label
            >
            <div class="flex gap-3">
                <button
                    :disabled="form.processing || !form.statuses.length"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{
                        form.processing ? "در حال ذخیره…" : "ذخیرهٔ سیاست"
                    }}</button
                ><button
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="editing = false"
                >
                    انصراف
                </button>
            </div>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">سیاست‌های من</h2>
            <p
                v-if="!policies.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                سیاستی تعریف نشده است. ابتدا یک سیاست غیرفعال بسازید، تنظیمات را
                بررسی و سپس فعال کنید.
            </p>
            <article
                v-for="policy in policies"
                :key="policy.id"
                class="mt-5 rounded-xl border p-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="font-semibold">{{ policy.name }}</h3>
                    <span
                        class="rounded-full px-3 py-1 text-xs"
                        :class="
                            policy.is_active
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-slate-100 text-slate-600'
                        "
                        >{{ policy.is_active ? "فعال" : "غیرفعال" }}</span
                    >
                </div>
                <p class="mt-3 text-sm leading-7 text-slate-500">
                    {{ sourceLabels[policy.source_type] }} ·
                    {{ basisLabels[policy.basis] }} · مهلت
                    {{ duration(policy.duration_minutes) }}
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span
                        v-for="status in policy.statuses"
                        :key="status"
                        class="rounded-full bg-slate-50 px-3 py-1 text-xs text-slate-600"
                        >{{ statusLabels[status] ?? status }}</span
                    >
                </div>
                <button
                    v-if="canManage"
                    class="mt-4 rounded-xl border px-4 py-2 text-sm"
                    @click="edit(policy)"
                >
                    ویرایش سیاست
                </button>
            </article>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">موارد پایش‌شده</h2>
            <form
                class="mt-5 grid gap-4 sm:grid-cols-3"
                @submit.prevent="
                    router.get(route('intelligence.sla'), filters, {
                        preserveState: true,
                        replace: true,
                    })
                "
            >
                <label class="text-sm"
                    >سیاست<select
                        v-model="filters.policy_id"
                        class="mt-2 w-full"
                    >
                        <option value="">همهٔ سیاست‌های من</option>
                        <option
                            v-for="policy in policies"
                            :key="policy.id"
                            :value="policy.id"
                        >
                            {{ policy.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >وضعیت پایش<select
                        v-model="filters.status"
                        class="mt-2 w-full"
                    >
                        <option value="active">
                            موارد باز و نیازمند پیگیری
                        </option>
                        <option value="all">همهٔ وضعیت‌ها</option>
                        <option
                            v-for="(label, key) in slaStatuses"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                ><button
                    class="self-end rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
                >
                    اعمال فیلتر
                </button>
            </form>
            <p class="mt-2 text-xs leading-7 text-slate-500">
                مدیر و تأییدکننده در زمان ارسال اعلان دوباره تشخیص داده می‌شوند.
                در صورت بسته‌شدن کار یا تغییر دسترسی، پایش قبلی بسته یا متوقف
                می‌شود.
            </p>
            <p
                v-if="!cases.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                هنوز موردی پایش نشده است. اجرای زمان‌بند و فعال‌بودن سیاست لازم
                است.
            </p>
            <article
                v-for="item in cases.data"
                :key="item.id"
                class="mt-4 rounded-xl border p-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <Link
                        v-if="item.url"
                        :href="item.url"
                        class="text-sm font-semibold text-indigo-700"
                        >{{ item.title }}</Link
                    >
                    <p v-else class="text-sm text-slate-500">
                        {{ item.title }}
                    </p>
                    <span
                        class="rounded-full bg-slate-50 px-3 py-1 text-xs text-slate-600"
                        >{{ slaStatuses[item.status] }}</span
                    >
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    مهلت: {{ intelligenceDate(item.due_at) }}
                </p>
                <p
                    v-if="item.error_code"
                    role="status"
                    class="mt-3 text-xs leading-7 text-amber-900"
                >
                    {{
                        errorLabels[item.error_code] ??
                        "پایش نیازمند بررسی مسئول سیاست است."
                    }}
                </p>
            </article>
            <Pagination :data="cases" /></section
    ></IntelligenceLayout>
</template>
