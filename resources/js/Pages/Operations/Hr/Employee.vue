<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { computed, ref } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import JalaliDateTimePicker from "@/Components/JalaliDateTimePicker.vue";
import { createRequestKey } from "@/Utils/requestKey";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import { operationsDate, type OperationsPage } from "@/types/operations";
type Attendance = {
    id: number;
    revision: number;
    checked_in_at: string;
    checked_out_at: string | null;
    source: string;
    correction_reason: string | null;
};
type RecordData = {
    id: number;
    revision: number;
    personnel_code: string;
    employment_type: string;
    employment_status: string;
    started_on: string | null;
    contract_ends_on: string | null;
};
type PrivateData = {
    national_id: string;
    birth_date: string | null;
    emergency_name: string;
    emergency_phone: string;
    address: string;
    notes: string;
};
type Policy = { id: number; name: string; day_minutes: number };
const props = defineProps<{
    employee: { id: number; name: string; status: string };
    departments: Array<{ id: number; name: string }>;
    positions: Array<{
        id: number;
        name: string;
        department: { name: string } | null;
    }>;
    record: RecordData | null;
    privateData: Partial<PrivateData> | null;
    canManage: boolean;
    attendance: OperationsPage<Attendance>;
    openAttendance: Attendance | null;
    leaveAccounts: Array<{
        id: number;
        balance_minutes: number;
        reserved_minutes: number;
        policy: Policy;
    }>;
    leavePolicies: Policy[];
    documents: Array<{ id: number; title: string }>;
    history: Array<{ id: number; event: string; created_at: string }>;
}>();
const page = usePage();
const own = computed(() => page.props.auth.user.id === props.employee.id);
const tab = ref("record");
const tabs = [
    { key: "record", label: "مشخصات و همکاری" },
    { key: "attendance", label: "حضور و کارکرد" },
    { key: "leave", label: "ماندهٔ مرخصی" },
    { key: "documents", label: "مدارک خصوصی" },
];
const record = props.record;
const form = useForm({
    revision: record?.revision ?? 1,
    personnel_code: record?.personnel_code ?? "",
    employment_type: record?.employment_type ?? "fixed_term",
    employment_status: record?.employment_status ?? "active",
    started_on: record?.started_on ?? null,
    contract_ends_on: record?.contract_ends_on ?? null,
    private_data: {
        national_id: "",
        birth_date: null,
        emergency_name: "",
        emergency_phone: "",
        address: "",
        notes: "",
        ...props.privateData,
    } as PrivateData,
});
useSalesDraftGuard(() => props.canManage && form.isDirty && !form.processing);
const punch = useForm({ direction: "in", request_key: createRequestKey() });
function punchTime() {
    punch.direction = props.openAttendance ? "out" : "in";
    punch.post(route("operations.hr.punch"), {
        preserveScroll: true,
        onSuccess: () => (punch.request_key = createRequestKey()),
    });
}
const balance = useForm({
    policy_id: props.leavePolicies[0]?.id ?? "",
    delta_minutes: 0,
    reason: "",
    request_key: createRequestKey(),
});
function adjustBalance() {
    balance.post(route("operations.hr.balance", props.employee.id), {
        preserveScroll: true,
        onSuccess: () => {
            balance.reset("delta_minutes", "reason");
            balance.request_key = createRequestKey();
        },
    });
}
const attachment = useForm<{
    revision: number;
    title: string;
    file: File | null;
}>({ revision: record?.revision ?? 1, title: "", file: null });
function upload() {
    attachment.revision = props.record?.revision ?? 1;
    attachment.post(route("operations.hr.documents", props.employee.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => attachment.reset("title", "file"),
    });
}
function selectFile(e: Event) {
    attachment.file = (e.target as HTMLInputElement).files?.[0] ?? null;
}
const correcting = ref(false);
const attendanceId = ref<number | null>(null);
const correction = useForm({
    revision: 1,
    request_key: createRequestKey(),
    checked_in_at: null as string | null,
    checked_out_at: null as string | null,
    reason: "",
});
function local(value: string | null) {
    if (!value) return null;
    return new Intl.DateTimeFormat("sv-SE", {
        timeZone: "Asia/Tehran",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hour12: false,
    })
        .format(new Date(value))
        .replace(" ", "T");
}
function editAttendance(row: Attendance | null) {
    attendanceId.value = row?.id ?? null;
    correction.defaults({
        revision: row?.revision ?? 1,
        request_key: createRequestKey(),
        checked_in_at: local(row?.checked_in_at ?? null),
        checked_out_at: local(row?.checked_out_at ?? null),
        reason: "",
    });
    correction.reset();
    correction.clearErrors();
    correcting.value = true;
    tab.value = "attendance";
}
function correct() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (correcting.value = false),
    };
    if (attendanceId.value)
        correction.put(
            route("operations.hr.attendance.update", [
                props.employee.id,
                attendanceId.value,
            ]),
            options,
        );
    else
        correction.post(
            route("operations.hr.attendance.store", props.employee.id),
            options,
        );
}
const employmentTypes: Record<string, string> = {
    permanent: "دائم",
    fixed_term: "مدت‌معین",
    contractor: "پیمانکار",
    intern: "کارآموز",
    other: "سایر",
};
const employmentStatuses: Record<string, string> = {
    prehire: "پیش از استخدام",
    active: "شاغل",
    suspended: "تعلیق",
    terminated: "پایان همکاری",
};
</script>
<template>
    <OperationsLayout
        :title="`پروندهٔ ${employee.name}`"
        subtitle="اطلاعات خصوصی این پرونده فقط برای خود فرد و مسئولان منابع انسانی قابل مشاهده است."
        ><template #actions
            ><Link
                :href="route('operations.requests.create')"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >درخواست پرسنلی یا مرخصی</Link
            ></template
        >
        <section class="rounded-2xl border bg-white p-5">
            <div class="flex flex-wrap justify-between gap-4">
                <div>
                    <h2 class="font-semibold">{{ employee.name }}</h2>
                    <p class="mt-3 text-sm text-slate-500">
                        {{
                            departments.map((d) => d.name).join("، ") ||
                            "بدون واحد"
                        }}
                        ·
                        {{
                            positions.map((p) => p.name).join("، ") ||
                            "سمت ثبت نشده"
                        }}
                    </p>
                </div>
                <div v-if="own" class="space-y-2">
                    <button
                        :disabled="punch.processing"
                        class="rounded-xl px-5 py-3 text-sm text-white"
                        :class="
                            openAttendance ? 'bg-rose-700' : 'bg-emerald-700'
                        "
                        @click="punchTime"
                    >
                        {{
                            punch.processing
                                ? "در حال ثبت…"
                                : openAttendance
                                  ? "ثبت خروج"
                                  : "ثبت ورود"
                        }}
                    </button>
                    <p v-if="openAttendance" class="text-xs text-slate-500">
                        ورود باز:
                        {{ operationsDate(openAttendance.checked_in_at) }}
                    </p>
                </div>
            </div>
            <Errors class="mt-4" :errors="punch.errors" />
        </section>
        <nav
            aria-label="بخش‌های پرونده"
            class="flex flex-wrap gap-2 rounded-2xl border bg-white p-2"
        >
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                :aria-pressed="tab === item.key"
                class="rounded-xl px-4 py-3 text-sm"
                :class="
                    tab === item.key
                        ? 'bg-indigo-50 text-indigo-800'
                        : 'text-slate-600'
                "
                @click="tab = item.key"
            >
                {{ item.label }}
            </button>
        </nav>
        <section
            v-show="tab === 'record'"
            class="rounded-2xl border bg-white p-5 sm:p-6"
        >
            <h2 class="font-semibold">مشخصات همکاری</h2>
            <p v-if="!record && !canManage" class="mt-5 text-sm text-slate-500">
                پروندهٔ پرسنلی هنوز توسط منابع انسانی تشکیل نشده است.
            </p>
            <form
                v-if="record || canManage"
                class="mt-6 space-y-5"
                @submit.prevent="
                    form.put(
                        route('operations.hr.employee.save', employee.id),
                        {
                            preserveScroll: true,
                            onSuccess: () => form.defaults(),
                        },
                    )
                "
            >
                <Errors :errors="form.errors" />
                <fieldset
                    :disabled="!canManage || form.processing"
                    class="grid gap-5 sm:grid-cols-2"
                >
                    <label class="text-sm"
                        >کد پرسنلی<input
                            v-model="form.personnel_code"
                            required
                            maxlength="50"
                            class="mt-2 w-full" /></label
                    ><label class="text-sm"
                        >نوع همکاری<select
                            v-model="form.employment_type"
                            class="mt-2 w-full"
                        >
                            <option
                                v-for="(label, key) in employmentTypes"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >وضعیت همکاری<select
                            v-model="form.employment_status"
                            class="mt-2 w-full"
                        >
                            <option
                                v-for="(label, key) in employmentStatuses"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >کد ملی<input
                            v-model="form.private_data.national_id"
                            inputmode="numeric"
                            maxlength="10"
                            class="mt-2 w-full" /></label
                    ><label class="text-sm"
                        >شروع همکاری<JalaliDatePicker
                            class="mt-2 block"
                            v-model="form.started_on"
                            :disabled="!canManage" /></label
                    ><label class="text-sm"
                        >پایان قرارداد<JalaliDatePicker
                            class="mt-2 block"
                            v-model="form.contract_ends_on"
                            :disabled="!canManage" /></label
                    ><label class="text-sm"
                        >تاریخ تولد<JalaliDatePicker
                            class="mt-2 block"
                            v-model="form.private_data.birth_date"
                            :disabled="!canManage" /></label
                    ><label class="text-sm"
                        >نام فرد تماس اضطراری<input
                            v-model="form.private_data.emergency_name"
                            maxlength="255"
                            class="mt-2 w-full" /></label
                    ><label class="text-sm"
                        >شمارهٔ تماس اضطراری<input
                            v-model="form.private_data.emergency_phone"
                            type="tel"
                            maxlength="30"
                            class="mt-2 w-full" /></label
                    ><label class="text-sm"
                        >نشانی<textarea
                            v-model="form.private_data.address"
                            rows="3"
                            maxlength="2000"
                            class="mt-2 w-full"
                        /></label
                    ><label class="text-sm sm:col-span-2"
                        >یادداشت پرونده<textarea
                            v-model="form.private_data.notes"
                            rows="4"
                            maxlength="10000"
                            class="mt-2 w-full"
                        />
                    </label>
                </fieldset>
                <button
                    v-if="canManage"
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ پرونده" }}
                </button>
            </form>
            <div v-if="history.length" class="mt-8 border-t pt-5">
                <h3 class="text-sm font-semibold">آخرین ثبت‌های پرونده</h3>
                <p
                    v-for="event in history"
                    :key="event.id"
                    class="mt-3 text-xs text-slate-500"
                >
                    به‌روزرسانی پرونده · {{ operationsDate(event.created_at) }}
                </p>
            </div>
        </section>
        <section
            v-show="tab === 'attendance'"
            class="space-y-5 rounded-2xl border bg-white p-5"
        >
            <div class="flex flex-wrap justify-between gap-3">
                <h2 class="font-semibold">حضور و کارکرد</h2>
                <button
                    v-if="canManage"
                    class="rounded-xl border px-4 py-2 text-sm"
                    @click="editAttendance(null)"
                >
                    ثبت اصلاحی حضور
                </button>
            </div>
            <p
                v-if="!attendance.data.length"
                class="py-8 text-center text-sm text-slate-500"
            >
                حضوری ثبت نشده است.
            </p>
            <article
                v-for="row in attendance.data"
                :key="row.id"
                class="rounded-xl border p-4"
            >
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <p>ورود: {{ operationsDate(row.checked_in_at) }}</p>
                    <p>
                        خروج:
                        {{
                            row.checked_out_at
                                ? operationsDate(row.checked_out_at)
                                : "هنوز ثبت نشده"
                        }}
                    </p>
                </div>
                <p
                    v-if="row.correction_reason"
                    class="mt-3 whitespace-pre-wrap text-xs leading-7 text-slate-500"
                >
                    دلیل اصلاح: {{ row.correction_reason }}
                </p>
                <button
                    v-if="canManage"
                    class="mt-3 rounded-xl border px-3 py-2 text-xs"
                    @click="editAttendance(row)"
                >
                    اصلاح با ثبت سابقه
                </button>
            </article>
            <Pagination :data="attendance" />
            <form
                v-if="correcting && canManage"
                class="space-y-4 rounded-xl bg-slate-50 p-5"
                @submit.prevent="correct"
            >
                <h3 class="font-semibold">اصلاح حضور — ساعت تهران</h3>
                <Errors :errors="correction.errors" /><label
                    class="block text-sm"
                    >ورود<JalaliDateTimePicker
                        v-model="correction.checked_in_at" /></label
                ><label class="block text-sm"
                    >خروج (برای نوبت باز خالی بماند)<JalaliDateTimePicker
                        v-model="correction.checked_out_at" /></label
                ><label class="block text-sm"
                    >دلیل اصلاح<textarea
                        v-model="correction.reason"
                        required
                        maxlength="2000"
                        rows="3"
                        class="mt-2 w-full"
                    />
                </label>
                <div class="flex gap-3">
                    <button
                        :disabled="correction.processing"
                        class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                    >
                        ثبت اصلاح</button
                    ><button
                        type="button"
                        class="rounded-xl border px-4 py-3 text-sm"
                        @click="correcting = false"
                    >
                        انصراف
                    </button>
                </div>
            </form>
        </section>
        <section
            v-show="tab === 'leave'"
            class="space-y-5 rounded-2xl border bg-white p-5"
        >
            <div class="flex flex-wrap justify-between gap-3">
                <h2 class="font-semibold">ماندهٔ مرخصی</h2>
                <Link
                    :href="route('operations.hr.ledger', employee.id)"
                    class="rounded-xl border px-4 py-2 text-sm"
                    >گردش کامل مانده</Link
                >
            </div>
            <p
                v-if="!leaveAccounts.length"
                class="py-8 text-center text-sm text-slate-500"
            >
                مانده‌ای ثبت نشده است. پیش‌فرض تمام حساب‌ها صفر است.
            </p>
            <article
                v-for="account in leaveAccounts"
                :key="account.id"
                class="rounded-xl border p-4"
            >
                <h3 class="font-semibold">{{ account.policy.name }}</h3>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-slate-500">مانده (دقیقه)</dt>
                        <dd class="mt-2">
                            {{
                                account.balance_minutes.toLocaleString("fa-IR")
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">رزروشده</dt>
                        <dd class="mt-2">
                            {{
                                account.reserved_minutes.toLocaleString("fa-IR")
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">قابل استفاده</dt>
                        <dd class="mt-2 font-semibold text-emerald-800">
                            {{
                                (
                                    account.balance_minutes -
                                    account.reserved_minutes
                                ).toLocaleString("fa-IR")
                            }}
                        </dd>
                    </div>
                </dl>
            </article>
            <form
                v-if="canManage"
                class="space-y-4 rounded-xl bg-slate-50 p-5"
                @submit.prevent="adjustBalance"
            >
                <h3 class="font-semibold">اصلاح مانده با سند مستقل</h3>
                <Errors :errors="balance.errors" /><label class="block text-sm"
                    >نوع مرخصی<select
                        v-model="balance.policy_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option value="" disabled>انتخاب کنید</option>
                        <option
                            v-for="policy in leavePolicies"
                            :key="policy.id"
                            :value="policy.id"
                        >
                            {{ policy.name }}
                        </option>
                    </select></label
                ><label class="block text-sm"
                    >تغییر مانده به دقیقه<PersianNumberInput
                        v-model="balance.delta_minutes"
                        required
                        :min="-1000000"
                        :max="1000000"
                        class="mt-2 w-full"
                    /><span class="mt-2 block text-xs text-slate-500"
                        >عدد مثبت برای افزایش و عدد منفی برای کاهش؛ صفر مجاز
                        نیست.</span
                    ></label
                ><label class="block text-sm"
                    >دلیل تغییر<textarea
                        v-model="balance.reason"
                        required
                        rows="3"
                        maxlength="2000"
                        class="mt-2 w-full"
                    /></label
                ><button
                    :disabled="balance.processing || !leavePolicies.length"
                    class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >
                    ثبت سند مانده
                </button>
            </form>
        </section>
        <section
            v-show="tab === 'documents'"
            class="space-y-5 rounded-2xl border bg-white p-5"
        >
            <h2 class="font-semibold">مدارک خصوصی پرونده</h2>
            <p
                v-if="!documents.length"
                class="py-8 text-center text-sm text-slate-500"
            >
                مدرکی ثبت نشده است.
            </p>
            <a
                v-for="document in documents"
                :key="document.id"
                :href="route('documents.download', document.id)"
                class="block rounded-xl border p-4 text-sm text-indigo-700"
                >{{ document.title }}</a
            >
            <form
                v-if="canManage && record"
                class="space-y-4 rounded-xl bg-slate-50 p-5"
                @submit.prevent="upload"
            >
                <Errors :errors="attachment.errors" /><label
                    class="block text-sm"
                    >عنوان مدرک<input
                        v-model="attachment.title"
                        required
                        maxlength="255"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >فایل (حداکثر ۱۰ مگابایت)<input
                        type="file"
                        required
                        accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx"
                        class="mt-2 w-full"
                        @change="selectFile" /></label
                ><button
                    :disabled="attachment.processing"
                    class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >
                    {{
                        attachment.processing
                            ? "در حال بارگذاری…"
                            : "افزودن مدرک"
                    }}
                </button>
            </form>
            <p v-else-if="canManage" class="text-sm text-amber-800">
                برای بارگذاری مدارک، ابتدا مشخصات پرونده را ذخیره کنید.
            </p>
        </section></OperationsLayout
    >
</template>
