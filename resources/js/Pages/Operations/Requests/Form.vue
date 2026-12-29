<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";
import PersianTimeInput from "@/Components/PersianTimeInput.vue";

import { ref, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import { requestKinds, type BusinessRequest } from "@/types/operations";
type Payload = {
    warehouse_id?: number | string;
    asset_category_id?: number | string;
    asset_id?: number | string;
    subject?: string;
    description?: string;
    policy_id?: number | string;
    starts_at?: string;
    ends_at?: string;
    requested_minutes?: number;
    reason?: string;
    currency?: string;
    items?: Array<{
        name?: string;
        item_id?: number | string;
        quantity: string;
        unit_price?: string;
    }>;
};
const props = defineProps<{
    record: BusinessRequest | null;
    payload: Payload | null;
    departments: Array<{ id: number; name: string }>;
    leavePolicies: Array<{
        id: number;
        name: string;
        day_minutes: number;
        deducts_balance: boolean;
    }>;
    warehouses: Array<{ id: number; name: string }>;
    inventoryItems: Array<{ id: number; name: string; unit: string }>;
    assetCategories: Array<{ id: number; name: string }>;
    assets: Array<{ id: number; name: string; code: string }>;
    configuration: Record<string, unknown>;
}>();
const defaults = (kind: string): Payload =>
    kind === "leave"
        ? {
              policy_id: "",
              starts_at: "",
              ends_at: "",
              requested_minutes: 60,
              reason: "",
          }
        : kind === "asset"
          ? { asset_category_id: "", description: "" }
          : kind === "maintenance"
            ? { asset_id: "", description: "" }
            : kind === "stock"
              ? {
                    warehouse_id: "",
                    items: [{ item_id: "", quantity: "1" }],
                    description: "",
                }
              : kind === "purchase"
                ? {
                      currency: "IRR",
                      items: [{ name: "", quantity: "1", unit_price: "" }],
                      description: "",
                  }
                : { subject: "employment_letter", description: "" };
const record = props.record;
const form = useForm({
    revision: record?.revision ?? 1,
    kind: record?.kind ?? "personnel",
    title: record?.title ?? "",
    department_id:
        record?.department?.id ??
        (record as (BusinessRequest & { department_id?: number }) | null)
            ?.department_id ??
        props.departments[0]?.id ??
        "",
    payload: props.payload ?? defaults(record?.kind ?? "personnel"),
});
const drafts: Record<string, Payload> = {};
watch(
    () => form.kind,
    (kind, old) => {
        drafts[old] = structuredClone(JSON.parse(JSON.stringify(form.payload)));
        form.payload = drafts[kind] ?? defaults(kind);
    },
);
const startDate = ref<string | null>(
    form.payload.starts_at?.slice(0, 10) ?? null,
);
const endDate = ref<string | null>(form.payload.ends_at?.slice(0, 10) ?? null);
const startTime = ref(form.payload.starts_at?.slice(11, 16) ?? "08:00");
const endTime = ref(form.payload.ends_at?.slice(11, 16) ?? "09:00");
useSalesDraftGuard(() => form.isDirty && !form.processing);
function save() {
    if (form.kind === "leave") {
        form.payload.starts_at = startDate.value
            ? `${startDate.value}T${startTime.value}:00`
            : "";
        form.payload.ends_at = endDate.value
            ? `${endDate.value}T${endTime.value}:00`
            : "";
    }
    const options = { onSuccess: () => form.defaults() };
    if (record)
        form.put(route("operations.requests.update", record.id), options);
    else form.post(route("operations.requests.store"), options);
}
</script>
<template>
    <OperationsLayout
        :title="record ? 'ویرایش درخواست' : 'درخواست جدید'"
        subtitle="ابتدا پیش‌نویس را ذخیره کنید؛ ارسال برای تأیید پس از بررسی جزئیات و افزودن پیوست انجام می‌شود."
        ><template #actions
            ><Link
                :href="
                    record
                        ? route('operations.requests.show', record.id)
                        : route('operations.requests.index')
                "
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت</Link
            ></template
        ><Errors :errors="form.errors" />
        <form class="space-y-6" @submit.prevent="save">
            <section class="rounded-2xl border bg-white p-5 sm:p-6">
                <h2 class="font-semibold">مشخصات درخواست</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <label class="text-sm"
                        >نوع درخواست<select
                            v-model="form.kind"
                            :disabled="!!record"
                            class="mt-2 w-full"
                        >
                            <option
                                v-for="kind in [
                                    'personnel',
                                    'leave',
                                    'purchase',
                                    'stock',
                                    'asset',
                                    'maintenance',
                                ]"
                                :key="kind"
                                :value="kind"
                            >
                                {{ requestKinds[kind] }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >واحد درخواست‌کننده<select
                            v-model="form.department_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option value="" disabled>انتخاب واحد</option>
                            <option
                                v-for="department in departments"
                                :key="department.id"
                                :value="department.id"
                            >
                                {{ department.name }}
                            </option>
                        </select></label
                    ><label class="text-sm sm:col-span-2"
                        >عنوان<input
                            v-model="form.title"
                            required
                            maxlength="255"
                            class="mt-2 w-full"
                    /></label>
                </div>
                <p
                    v-if="!departments.length"
                    role="alert"
                    class="mt-4 text-sm text-amber-800"
                >
                    عضویت شما در واحد فعالی ثبت نشده است؛ مسئول سازمان باید
                    عضویت را مشخص کند.
                </p>
            </section>
            <section class="rounded-2xl border bg-white p-5 sm:p-6">
                <h2 class="mb-5 font-semibold">
                    جزئیات {{ requestKinds[form.kind] }}
                </h2>
                <template v-if="form.kind === 'personnel'"
                    ><label class="block text-sm"
                        >موضوع<select
                            v-model="form.payload.subject"
                            class="mt-2 w-full"
                        >
                            <option value="employment_letter">
                                گواهی اشتغال
                            </option>
                            <option value="record_correction">
                                اصلاح اطلاعات پرونده
                            </option>
                            <option value="other">
                                سایر درخواست‌های پرسنلی
                            </option>
                        </select></label
                    ><label class="mt-5 block text-sm"
                        >شرح درخواست<textarea
                            v-model="form.payload.description"
                            required
                            rows="6"
                            maxlength="10000"
                            class="mt-2 w-full"
                        /></label></template
                ><template v-else-if="form.kind === 'leave'"
                    ><label class="block text-sm"
                        >نوع مرخصی<select
                            v-model="form.payload.policy_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option disabled value="">
                                انتخاب سیاست مرخصی
                            </option>
                            <option
                                v-for="policy in leavePolicies"
                                :key="policy.id"
                                :value="policy.id"
                            >
                                {{ policy.name }} ·
                                {{
                                    policy.deducts_balance
                                        ? "با کسر مانده"
                                        : "بدون کسر مانده"
                                }}
                            </option>
                        </select></label
                    >
                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <fieldset class="space-y-3 rounded-xl border p-4">
                            <legend class="px-2 text-sm">شروع مرخصی</legend>
                            <JalaliDatePicker
                                v-model="startDate"
                                required
                            /><label class="block text-sm"
                                >ساعت شروع<PersianTimeInput
                                    v-model="startTime"
                                    required
                                    class="mt-2 w-full"
                            /></label>
                        </fieldset>
                        <fieldset class="space-y-3 rounded-xl border p-4">
                            <legend class="px-2 text-sm">پایان مرخصی</legend>
                            <JalaliDatePicker
                                v-model="endDate"
                                required
                            /><label class="block text-sm"
                                >ساعت پایان<PersianTimeInput
                                    v-model="endTime"
                                    required
                                    class="mt-2 w-full"
                            /></label>
                        </fieldset>
                        <label class="text-sm"
                            >مدت قابل احتساب (دقیقه)<PersianNumberInput
                                v-model="form.payload.requested_minutes"
                                required
                                :min="1"
                                :max="100000"
                                class="mt-2 w-full"
                            /><span
                                class="mt-2 block text-xs leading-6 text-slate-500"
                                >مدت کاری مورد درخواست؛ باید در بازهٔ انتخابی جا
                                بگیرد. تمام ساعت‌ها به وقت تهران هستند.</span
                            ></label
                        ><label class="text-sm"
                            >توضیح<textarea
                                v-model="form.payload.reason"
                                rows="3"
                                maxlength="2000"
                                class="mt-2 w-full"
                            />
                        </label>
                    </div>
                    <p
                        class="mt-4 rounded-xl bg-indigo-50 p-4 text-sm leading-7 text-indigo-800"
                    >
                        مانده در زمان ارسال رزرو می‌شود و پس از تأیید نهایی مصرف
                        خواهد شد. رد یا پس‌گرفتن درخواست، رزرو را آزاد می‌کند.
                    </p></template
                ><template
                    v-else-if="['asset', 'maintenance'].includes(form.kind)"
                    ><label v-if="form.kind === 'asset'" class="block text-sm"
                        >دستهٔ تجهیز مورد نیاز<select
                            v-model="form.payload.asset_category_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option value="" disabled>انتخاب دسته</option>
                            <option
                                v-for="category in assetCategories"
                                :key="category.id"
                                :value="category.id"
                            >
                                {{ category.name }}
                            </option>
                        </select></label
                    ><label v-else class="block text-sm"
                        >دارایی نیازمند تعمیر<select
                            v-model="form.payload.asset_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option value="" disabled>انتخاب دارایی</option>
                            <option
                                v-for="asset in assets"
                                :key="asset.id"
                                :value="asset.id"
                            >
                                {{ asset.name }} · {{ asset.code }}
                            </option>
                        </select></label
                    ><label class="mt-5 block text-sm"
                        >شرح نیاز یا اشکال<textarea
                            v-model="form.payload.description"
                            required
                            rows="5"
                            maxlength="10000"
                            class="mt-2 w-full"
                        />
                    </label>
                    <p
                        class="mt-4 rounded-xl bg-indigo-50 p-4 text-sm leading-7 text-indigo-800"
                    >
                        پس از تأیید، مسئول دارایی‌ها تحویل تجهیز یا انجام تعمیر
                        را با سابقه ثبت می‌کند.
                    </p></template
                ><template v-else-if="form.kind === 'stock'"
                    ><label class="block text-sm"
                        >انبار<select
                            v-model="form.payload.warehouse_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option value="" disabled>انتخاب انبار</option>
                            <option
                                v-for="warehouse in warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select></label
                    >
                    <div
                        v-for="(line, index) in form.payload.items"
                        :key="index"
                        class="mt-5 grid gap-3 rounded-xl border p-4 sm:grid-cols-3"
                    >
                        <label class="text-sm"
                            >کالا<select
                                v-model="line.item_id"
                                required
                                class="mt-2 w-full"
                            >
                                <option value="" disabled>انتخاب کالا</option>
                                <option
                                    v-for="item in inventoryItems"
                                    :key="item.id"
                                    :value="item.id"
                                >
                                    {{ item.name }} · {{ item.unit }}
                                </option>
                            </select></label
                        ><label class="text-sm"
                            >مقدار<input
                                v-model="line.quantity"
                                required
                                inputmode="decimal"
                                class="mt-2 w-full" /></label
                        ><button
                            type="button"
                            class="self-end rounded-xl border px-4 py-2 text-sm text-rose-700"
                            :disabled="(form.payload.items?.length ?? 0) < 2"
                            @click="form.payload.items?.splice(index, 1)"
                        >
                            حذف ردیف
                        </button>
                    </div>
                    <button
                        type="button"
                        :disabled="(form.payload.items?.length ?? 0) >= 100"
                        class="mt-4 rounded-xl border px-4 py-2 text-sm"
                        @click="
                            form.payload.items?.push({
                                item_id: '',
                                quantity: '1',
                            })
                        "
                    >
                        افزودن کالا</button
                    ><label class="mt-5 block text-sm"
                        >دلیل درخواست<textarea
                            v-model="form.payload.description"
                            rows="4"
                            maxlength="10000"
                            class="mt-2 w-full"
                        />
                    </label>
                    <p
                        class="mt-4 rounded-xl bg-indigo-50 p-4 text-sm leading-7 text-indigo-800"
                    >
                        تأیید درخواست موجودی را تغییر نمی‌دهد. تحویل واقعی توسط
                        مسئول انبار با سند خروج ثبت می‌شود.
                    </p></template
                ><template v-else-if="form.kind === 'purchase'"
                    ><label class="block text-sm"
                        >واحد مبلغ<select
                            v-model="form.payload.currency"
                            class="mt-2 w-full sm:max-w-xs"
                        >
                            <option value="IRR">ریال</option>
                            <option value="IRT">تومان</option>
                        </select></label
                    >
                    <div
                        v-for="(line, index) in form.payload.items"
                        :key="index"
                        class="mt-5 grid gap-3 rounded-xl border p-4 sm:grid-cols-4"
                    >
                        <label class="text-sm"
                            >شرح کالا یا خدمت<input
                                v-model="line.name"
                                required
                                maxlength="255"
                                class="mt-2 w-full" /></label
                        ><label class="text-sm"
                            >تعداد<input
                                v-model="line.quantity"
                                required
                                inputmode="decimal"
                                class="mt-2 w-full" /></label
                        ><label class="text-sm"
                            >بهای واحد<input
                                v-model="line.unit_price"
                                required
                                inputmode="numeric"
                                class="mt-2 w-full" /></label
                        ><button
                            type="button"
                            class="self-end rounded-xl border px-3 py-2 text-sm text-rose-700"
                            :disabled="(form.payload.items?.length ?? 0) < 2"
                            @click="form.payload.items?.splice(index, 1)"
                        >
                            حذف ردیف {{ index + 1 }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="mt-4 rounded-xl border px-4 py-2 text-sm"
                        :disabled="(form.payload.items?.length ?? 0) >= 100"
                        @click="
                            form.payload.items?.push({
                                name: '',
                                quantity: '1',
                                unit_price: '',
                            })
                        "
                    >
                        افزودن ردیف
                    </button>
                    <p class="mt-3 text-xs leading-6 text-slate-500">
                        تعداد تا ۱۰۰۰ با سه رقم اعشار و بهای واحد تا ۱۰۰ میلیارد
                        ریال؛ مبلغ برآورد است و به معنی سفارش خرید نیست.
                    </p>
                    <label class="mt-5 block text-sm"
                        >توضیحات<textarea
                            v-model="form.payload.description"
                            rows="4"
                            maxlength="10000"
                            class="mt-2 w-full"
                        /></label
                ></template>
            </section>
            <footer
                class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-5"
            >
                <p class="text-sm text-slate-500">
                    ذخیرهٔ پیش‌نویس، درخواست را برای تأیید ارسال نمی‌کند.
                </p>
                <button
                    :disabled="form.processing || !departments.length"
                    class="rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white"
                >
                    {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ پیش‌نویس" }}
                </button>
            </footer>
        </form></OperationsLayout
    >
</template>
