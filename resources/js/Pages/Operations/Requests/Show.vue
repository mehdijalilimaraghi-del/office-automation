<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import {
    requestKinds,
    requestStatuses,
    operationsDate,
    type BusinessRequest,
} from "@/types/operations";
const props = defineProps<{
    record: BusinessRequest;
    payload: Record<string, unknown>;
    assetLabel: string | null;
    stockWarehouse: string | null;
    stockItems: Array<{ id: number; name: string; unit: string }>;
    events: Array<{
        id: number;
        generation: number;
        action: string;
        note: string | null;
        actor: { name: string } | null;
        created_at: string;
    }>;
    documents: Array<{ id: number; title: string; purpose: string }>;
    canEdit: boolean;
    canSubmit: boolean;
    canDecide: boolean;
    canWithdraw: boolean;
    canRevokeLeave: boolean;
    canRespond: boolean;
    canFulfillPersonnel: boolean;
}>();
const supplier = computed(
    () =>
        props.payload.supplier as
            | { organization?: string; contact?: string }
            | undefined,
);
const action = ref("");
const review = useForm({
    revision: props.record.revision,
    decision: "approve",
    note: "",
    reason: "",
});
const upload = useForm<{
    revision: number;
    title: string;
    purpose: string;
    file: File | null;
}>({
    revision: props.record.revision,
    title: "",
    purpose: props.canRespond ? "response" : "request",
    file: null,
});
const eventNames: Record<string, string> = {
    saved: "ذخیرهٔ پیش‌نویس",
    submitted: "ارسال برای تأیید",
    approved_step: "تأیید مرحله",
    approved: "تأیید نهایی",
    returned: "برگشت برای اصلاح",
    rejected: "رد درخواست",
    withdrawn: "پس‌گرفتن درخواست",
    cancelled: "لغو مرخصی",
    fulfilled: "انجام درخواست",
    fulfillment_reversed: "برگشت تحویل و بازگشایی درخواست",
};
const subjects: Record<string, string> = {
    employment_letter: "گواهی اشتغال",
    record_correction: "اصلاح پرونده",
    other: "سایر",
};
function execute() {
    review.revision = props.record.revision;
    if (action.value === "decision")
        review.post(route("operations.requests.decide", props.record.id), {
            onSuccess: () => (action.value = ""),
        });
    else
        review.post(
            route(`operations.requests.${action.value}`, props.record.id),
            { onSuccess: () => (action.value = "") },
        );
}
function addFile() {
    upload.revision = props.record.revision;
    upload.post(route("operations.requests.documents", props.record.id), {
        forceFormData: true,
        onSuccess: () => upload.reset("title", "file"),
    });
}
function selectFile(e: Event) {
    upload.file = (e.target as HTMLInputElement).files?.[0] ?? null;
}
const stockLines = () =>
    props.payload.items as
        | Array<{ item_id: number; quantity: string }>
        | undefined;
const purchaseItems = () =>
    props.payload.items as
        | Array<{
              name: string;
              quantity: string;
              unit_price: string;
              discount_bps?: number;
              tax_bps?: number;
          }>
        | undefined;
const localDate = (value: unknown) =>
    value ? operationsDate(String(value) + "+03:30") : "—";
</script>
<template>
    <OperationsLayout
        :title="record.title"
        :subtitle="`${requestKinds[record.kind]} · ${record.department?.name ?? ''} · ${record.requester?.name ?? ''}`"
        ><template #actions
            ><Link
                :href="route('operations.requests.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >فهرست درخواست‌ها</Link
            ><Link
                v-if="canEdit"
                :href="route('operations.requests.edit', record.id)"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >ویرایش پیش‌نویس</Link
            ></template
        ><Errors :errors="review.errors" />
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <section class="rounded-2xl border bg-white p-6">
                    <div class="flex flex-wrap justify-between gap-3">
                        <h2 class="font-semibold">جزئیات درخواست</h2>
                        <span
                            class="rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-800"
                            >{{ requestStatuses[record.status] }}</span
                        >
                    </div>
                    <dl class="mt-6 grid gap-5 text-sm sm:grid-cols-2">
                        <template v-if="record.kind === 'personnel'"
                            ><div>
                                <dt class="text-slate-500">موضوع</dt>
                                <dd class="mt-2">
                                    {{
                                        subjects[String(payload.subject)] ?? "—"
                                    }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">شرح</dt>
                                <dd
                                    class="mt-2 whitespace-pre-wrap break-words leading-8"
                                >
                                    {{ payload.description }}
                                </dd>
                            </div></template
                        ><template v-if="record.kind === 'leave'"
                            ><div>
                                <dt class="text-slate-500">شروع (تهران)</dt>
                                <dd class="mt-2">
                                    {{ localDate(payload.starts_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">پایان (تهران)</dt>
                                <dd class="mt-2">
                                    {{ localDate(payload.ends_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">مدت قابل احتساب</dt>
                                <dd class="mt-2">
                                    {{
                                        Number(
                                            payload.requested_minutes,
                                        ).toLocaleString("fa-IR")
                                    }}
                                    دقیقه
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">توضیح</dt>
                                <dd
                                    class="mt-2 whitespace-pre-wrap break-words"
                                >
                                    {{ payload.reason || "—" }}
                                </dd>
                            </div></template
                        ><template
                            v-if="
                                ['asset', 'maintenance'].includes(record.kind)
                            "
                            ><div>
                                <dt class="text-slate-500">
                                    {{
                                        record.kind === "asset"
                                            ? "دستهٔ تجهیز"
                                            : "دارایی"
                                    }}
                                </dt>
                                <dd class="mt-2">{{ assetLabel }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">شرح درخواست</dt>
                                <dd class="mt-2 whitespace-pre-wrap leading-7">
                                    {{ payload.description }}
                                </dd>
                            </div></template
                        ><template v-if="record.kind === 'stock'"
                            ><div>
                                <dt class="text-slate-500">انبار</dt>
                                <dd class="mt-2">{{ stockWarehouse }}</dd>
                            </div>
                            <div
                                v-for="line in stockLines()"
                                :key="line.item_id"
                                class="rounded-xl border p-4 sm:col-span-2"
                            >
                                <dt>
                                    {{
                                        stockItems.find(
                                            (item) =>
                                                item.id ===
                                                Number(line.item_id),
                                        )?.name
                                    }}
                                </dt>
                                <dd class="mt-2">
                                    {{ line.quantity }}
                                    {{
                                        stockItems.find(
                                            (item) =>
                                                item.id ===
                                                Number(line.item_id),
                                        )?.unit
                                    }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">دلیل درخواست</dt>
                                <dd class="mt-2 whitespace-pre-wrap">
                                    {{ payload.description || "—" }}
                                </dd>
                            </div></template
                        ><template v-if="record.kind === 'purchase_order'"
                            ><div>
                                <dt class="text-slate-500">تأمین‌کننده</dt>
                                <dd class="mt-2">
                                    {{ supplier?.organization }}
                                    {{ supplier?.contact }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">زمان تحویل</dt>
                                <dd class="mt-2">
                                    {{ payload.delivery_days }} روز
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">
                                    دلیل انتخاب پیشنهاد
                                </dt>
                                <dd class="mt-2 whitespace-pre-wrap leading-7">
                                    {{ payload.selection_reason }}
                                </dd>
                            </div></template
                        ><template
                            v-if="
                                ['purchase', 'purchase_order'].includes(
                                    record.kind,
                                )
                            "
                            ><div>
                                <dt class="text-slate-500">
                                    {{
                                        record.kind === "purchase_order"
                                            ? "مبلغ سفارش (ریال)"
                                            : "برآورد کل (ریال)"
                                    }}
                                </dt>
                                <dd class="mt-2 font-semibold">
                                    {{
                                        String(
                                            payload.estimated_total_rial ??
                                                payload.total_rial ??
                                                "—",
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">
                                    واحد مبالغ ردیف‌ها
                                </dt>
                                <dd class="mt-2">
                                    {{
                                        payload.currency === "IRT"
                                            ? "تومان"
                                            : "ریال"
                                    }}
                                </dd>
                            </div>
                            <div
                                v-for="(line, index) in purchaseItems()"
                                :key="index"
                                class="rounded-xl border p-4 sm:col-span-2"
                            >
                                <dt class="font-medium">{{ line.name }}</dt>
                                <dd class="mt-3 text-slate-600">
                                    تعداد: {{ line.quantity }} · بهای واحد:
                                    {{ line.unit_price }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">توضیحات</dt>
                                <dd class="mt-2 whitespace-pre-wrap">
                                    {{ payload.description || "—" }}
                                </dd>
                            </div></template
                        >
                    </dl>
                </section>
                <section class="rounded-2xl border bg-white p-6">
                    <h2 class="font-semibold">پیوست‌های خصوصی</h2>
                    <p
                        v-if="!documents.length"
                        class="mt-4 text-sm text-slate-500"
                    >
                        پیوستی ثبت نشده است.
                    </p>
                    <a
                        v-for="document in documents"
                        :key="document.id"
                        :href="route('documents.download', document.id)"
                        class="mt-3 block rounded-xl border p-4 text-sm text-indigo-700"
                        >{{ document.title }}
                        <span class="text-xs text-slate-500"
                            >·
                            {{
                                document.purpose === "response"
                                    ? "پاسخ مسئول"
                                    : "مدرک درخواست"
                            }}</span
                        ></a
                    >
                    <form
                        v-if="canSubmit || canRespond"
                        class="mt-5 space-y-4 rounded-xl bg-slate-50 p-4"
                        @submit.prevent="addFile"
                    >
                        <Errors :errors="upload.errors" /><label
                            class="block text-sm"
                            >عنوان پیوست<input
                                v-model="upload.title"
                                required
                                maxlength="255"
                                class="mt-2 w-full" /></label
                        ><label class="block text-sm"
                            >فایل (حداکثر ۱۰ مگابایت)<input
                                type="file"
                                required
                                accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.txt"
                                class="mt-2 w-full text-sm"
                                @change="selectFile"
                        /></label>
                        <p class="text-xs leading-6 text-slate-500">
                            پیوست تابع دسترسی همین درخواست است و عمومی نمی‌شود.
                        </p>
                        <progress
                            v-if="upload.progress"
                            :value="upload.progress.percentage"
                            max="100"
                            class="w-full"
                            aria-label="پیشرفت بارگذاری"
                        /><button
                            :disabled="upload.processing"
                            class="rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
                        >
                            {{
                                upload.processing
                                    ? "در حال بارگذاری…"
                                    : "افزودن پیوست"
                            }}
                        </button>
                    </form>
                </section>
                <section class="rounded-2xl border bg-white p-6">
                    <h2 class="font-semibold">تاریخچهٔ درخواست</h2>
                    <ol class="mt-5 space-y-5">
                        <li
                            v-for="event in events"
                            :key="event.id"
                            class="border-r-2 border-indigo-100 pr-4"
                        >
                            <div
                                class="flex flex-wrap justify-between gap-2 text-sm"
                            >
                                <span class="font-semibold">{{
                                    eventNames[event.action] ?? event.action
                                }}</span
                                ><time class="text-xs text-slate-500">{{
                                    operationsDate(event.created_at)
                                }}</time>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">
                                {{ event.actor?.name ?? "سامانه" }} · نوبت
                                {{ event.generation.toLocaleString("fa-IR") }}
                            </p>
                            <p
                                v-if="event.note"
                                class="mt-3 whitespace-pre-wrap break-words text-sm leading-7"
                            >
                                {{ event.note }}
                            </p>
                        </li>
                    </ol>
                </section>
            </div>
            <aside class="space-y-5">
                <section class="rounded-2xl border bg-white p-5">
                    <h2 class="font-semibold">مسیر تأیید</h2>
                    <p
                        v-if="!record.approval_policy?.length"
                        class="mt-4 text-sm leading-7 text-slate-500"
                    >
                        مسیر تأیید هنگام ارسال، از تنظیمات سازمان خوانده و ثبت
                        می‌شود.
                    </p>
                    <ol v-else class="mt-4 space-y-3">
                        <li
                            v-for="(step, index) in record.approval_policy"
                            :key="index"
                            class="rounded-xl p-3 text-sm"
                            :class="
                                index === record.approval_step &&
                                record.status === 'submitted'
                                    ? 'bg-amber-50 text-amber-900'
                                    : 'bg-slate-50 text-slate-600'
                            "
                        >
                            {{ index + 1 }}. {{ step.label }}
                            <span v-if="index < record.approval_step"
                                >· تأیید شد</span
                            ><span
                                v-else-if="
                                    index === record.approval_step &&
                                    record.status === 'submitted'
                                "
                                >· در انتظار بررسی</span
                            >
                        </li>
                    </ol>
                </section>
                <section class="space-y-3 rounded-2xl border bg-white p-5">
                    <h2 class="mb-4 font-semibold">اقدام روی درخواست</h2>
                    <button
                        v-if="canSubmit"
                        class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                        @click="action = 'submit'"
                    >
                        ارسال برای تأیید</button
                    ><button
                        v-if="canDecide"
                        class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                        @click="action = 'decision'"
                    >
                        ثبت نتیجهٔ بررسی</button
                    ><button
                        v-if="canFulfillPersonnel"
                        class="w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm text-white"
                        @click="action = 'fulfill-personnel'"
                    >
                        ثبت انجام درخواست پرسنلی</button
                    ><button
                        v-if="canWithdraw"
                        class="w-full rounded-xl border px-4 py-3 text-sm text-rose-700"
                        @click="action = 'withdraw'"
                    >
                        پس‌گرفتن درخواست</button
                    ><button
                        v-if="canRevokeLeave"
                        class="w-full rounded-xl border px-4 py-3 text-sm text-rose-700"
                        @click="action = 'revoke-leave'"
                    >
                        لغو مرخصی تأییدشده
                    </button>
                    <p
                        v-if="
                            !canFulfillPersonnel &&
                            !canSubmit &&
                            !canDecide &&
                            !canWithdraw &&
                            !canRevokeLeave
                        "
                        class="text-sm leading-7 text-slate-500"
                    >
                        در این مرحله اقدامی برای شما وجود ندارد.
                    </p>
                </section>
                <form
                    v-if="action"
                    class="space-y-4 rounded-2xl border border-indigo-200 bg-white p-5"
                    @submit.prevent="execute"
                >
                    <h2 class="font-semibold">تأیید اقدام</h2>
                    <template v-if="action === 'decision'"
                        ><label class="block text-sm"
                            >نتیجه<select
                                v-model="review.decision"
                                class="mt-2 w-full"
                            >
                                <option value="approve">تأیید این مرحله</option>
                                <option value="return">برگشت برای اصلاح</option>
                                <option value="reject">رد درخواست</option>
                            </select></label
                        ><label class="block text-sm"
                            >توضیح بررسی<textarea
                                v-model="review.note"
                                :required="review.decision !== 'approve'"
                                maxlength="4000"
                                rows="4"
                                class="mt-2 w-full"
                            /></label></template
                    ><label
                        v-else-if="action !== 'submit'"
                        class="block text-sm"
                        >دلیل اقدام<textarea
                            v-model="review.reason"
                            required
                            maxlength="2000"
                            rows="4"
                            class="mt-2 w-full"
                        />
                    </label>
                    <p v-else class="text-sm leading-7 text-slate-600">
                        پس از ارسال، ویرایش تا زمان برگشت درخواست امکان‌پذیر
                        نیست. رزرو ماندهٔ مرخصی نیز در این مرحله انجام می‌شود.
                    </p>
                    <div class="flex gap-3">
                        <button
                            :disabled="review.processing"
                            class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                        >
                            {{
                                review.processing ? "در حال ثبت…" : "ثبت اقدام"
                            }}</button
                        ><button
                            type="button"
                            :disabled="review.processing"
                            class="rounded-xl border px-4 py-3 text-sm"
                            @click="action = ''"
                        >
                            انصراف
                        </button>
                    </div>
                </form>
            </aside>
        </div></OperationsLayout
    >
</template>
