<script setup lang="ts">
import OperationsResources from "@/Components/OperationsResources.vue";
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
type Line = {
    name: string;
    quantity: string;
    unit_price: string;
    discount_bps: number;
    tax_bps: number;
};
type Quote = {
    id: number;
    revision: number;
    external_organization_id: number | null;
    external_contact_id: number | null;
    supplier_snapshot: { organization: string | null; contact: string | null };
    reference: string;
    currency: string;
    lines: Line[];
    total_rial: string;
    valid_until: string;
    delivery_days: number;
    terms: string | null;
};
const props = defineProps<{
    record: {
        id: number;
        title: string;
        revision: number;
        status: string;
        description: string | null;
        order_request_id: number | null;
    };
    request: { id: number; title: string };
    requestPayload: { items: Array<{ name: string; quantity: string }> };
    quotes: Quote[];
    organizations: Array<{ id: number; name: string }>;
    contacts: Array<{
        id: number;
        name: string;
        external_organization_id: number | null;
    }>;
}>();
const open = ref(false);
const selected = ref<number | null>(null);
const expanded = ref<number | null>(null);
const choosing = ref<number | null>(null);
const form = useForm({
    case_revision: props.record.revision,
    revision: 1,
    external_organization_id: null as number | null,
    external_contact_id: null as number | null,
    reference: "",
    currency: "IRR",
    valid_until: null as string | null,
    delivery_days: 0,
    terms: "",
    lines: [
        {
            name: "",
            quantity: "1",
            unit_price: "",
            discount_bps: 0,
            tax_bps: 0,
        },
    ] as Line[],
});
const award = useForm({ revision: props.record.revision, reason: "" });
const contacts = computed(() =>
    props.contacts.filter(
        (person) =>
            !form.external_organization_id ||
            person.external_organization_id ===
                Number(form.external_organization_id),
    ),
);
useSalesDraftGuard(() => open.value && form.isDirty && !form.processing);
function edit(quote: Quote | null) {
    selected.value = quote?.id ?? null;
    form.defaults({
        case_revision: props.record.revision,
        revision: quote?.revision ?? 1,
        external_organization_id: quote?.external_organization_id ?? null,
        external_contact_id: quote?.external_contact_id ?? null,
        reference: quote?.reference ?? "",
        currency: quote?.currency ?? "IRR",
        valid_until: quote?.valid_until ?? null,
        delivery_days: quote?.delivery_days ?? 0,
        terms: quote?.terms ?? "",
        lines: quote
            ? quote.lines.map((line) => ({ ...line }))
            : props.requestPayload.items.map((line) => ({
                  name: line.name,
                  quantity: line.quantity,
                  unit_price: "",
                  discount_bps: 0,
                  tax_bps: 0,
              })),
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}
function save() {
    form.case_revision = props.record.revision;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.defaults();
        },
    };
    if (selected.value)
        form.put(
            route("operations.procurement.quotes.update", [
                props.record.id,
                selected.value,
            ]),
            options,
        );
    else
        form.post(
            route("operations.procurement.quotes.store", props.record.id),
            options,
        );
}
function order() {
    award.revision = props.record.revision;
    award.post(
        route("operations.procurement.order", [
            props.record.id,
            choosing.value,
        ]),
    );
}
const money = (value: string) => BigInt(value).toLocaleString("fa-IR");
const date = (value: string) =>
    new Intl.DateTimeFormat("fa-IR", {
        dateStyle: "medium",
        timeZone: "UTC",
    }).format(new Date(value + "T12:00:00Z"));
</script>
<template>
    <OperationsLayout
        :title="record.title"
        subtitle="پیشنهادها بر اساس مبلغ کل ریالی مرتب شده‌اند؛ زمان تحویل، اعتبار و شرایط را نیز پیش از انتخاب بررسی کنید."
        ><template #actions
            ><Link
                :href="route('operations.procurement.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >پرونده‌ها</Link
            ><button
                v-if="!record.order_request_id && record.status === 'open'"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="edit(null)"
            >
                ثبت پیشنهاد تأمین‌کننده</button
            ><Link
                v-if="record.order_request_id"
                :href="
                    route('operations.requests.show', record.order_request_id)
                "
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >مشاهدهٔ سفارش و تأییدها</Link
            ></template
        >
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">درخواست مبنا</h2>
            <Link
                :href="route('operations.requests.show', request.id)"
                class="mt-3 inline-block text-sm text-indigo-700"
                >{{ request.title }}</Link
            >
            <p
                v-if="record.description"
                class="mt-4 whitespace-pre-wrap text-sm leading-7 text-slate-600"
            >
                {{ record.description }}
            </p>
            <div class="mt-4 flex flex-wrap gap-3">
                <span
                    v-for="(line, index) in requestPayload.items"
                    :key="index"
                    class="rounded-xl bg-slate-50 px-4 py-3 text-sm"
                    >{{ line.name }} · تعداد {{ line.quantity }}</span
                >
            </div>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">مقایسهٔ پیشنهادها</h2>
            <p
                v-if="!quotes.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                پیشنهادی ثبت نشده است. نخستین پیشنهاد را با مشخصات و اعتبار آن
                ثبت کنید.
            </p>
            <article
                v-for="quote in quotes"
                :key="quote.id"
                class="mt-5 rounded-xl border p-5"
            >
                <div class="flex flex-wrap justify-between gap-4">
                    <div>
                        <h3 class="font-semibold">
                            {{ quote.supplier_snapshot.organization }}
                            {{ quote.supplier_snapshot.contact }}
                        </h3>
                        <p class="mt-2 text-xs text-slate-500">
                            مرجع پیشنهاد: {{ quote.reference }}
                        </p>
                    </div>
                    <p class="font-bold text-indigo-800">
                        {{ money(quote.total_rial) }} ریال
                    </p>
                </div>
                <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-slate-500">زمان تحویل</dt>
                        <dd class="mt-2">
                            {{ quote.delivery_days.toLocaleString("fa-IR") }}
                            روز
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">اعتبار تا</dt>
                        <dd class="mt-2">{{ date(quote.valid_until) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">واحد مبلغ ردیف‌ها</dt>
                        <dd class="mt-2">
                            {{ quote.currency === "IRT" ? "تومان" : "ریال" }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="quote.terms"
                    class="mt-4 whitespace-pre-wrap text-sm leading-7"
                >
                    {{ quote.terms }}
                </p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <button
                        class="rounded-xl border px-4 py-2 text-sm"
                        :aria-expanded="expanded === quote.id"
                        @click="
                            expanded = expanded === quote.id ? null : quote.id
                        "
                    >
                        جزئیات اقلام</button
                    ><template
                        v-if="
                            !record.order_request_id && record.status === 'open'
                        "
                        ><button
                            class="rounded-xl border px-4 py-2 text-sm"
                            @click="edit(quote)"
                        >
                            ویرایش پیشنهاد</button
                        ><button
                            class="rounded-xl bg-indigo-600 px-4 py-2 text-sm text-white"
                            @click="choosing = quote.id"
                        >
                            انتخاب و ساخت سفارش
                        </button></template
                    >
                </div>
                <div v-if="expanded === quote.id" class="mt-5 space-y-3">
                    <p
                        v-for="(line, index) in quote.lines"
                        :key="index"
                        class="rounded-xl bg-slate-50 p-4 text-sm leading-7"
                    >
                        {{ line.name }} · تعداد {{ line.quantity }} · بهای واحد
                        {{ line.unit_price }} · تخفیف
                        {{ line.discount_bps / 100 }}٪ · مالیات
                        {{ line.tax_bps / 100 }}٪
                    </p>
                </div>
            </article>
        </section>
        <form
            v-if="choosing"
            class="space-y-4 rounded-2xl border border-indigo-200 bg-white p-5"
            @submit.prevent="order"
        >
            <h2 class="font-semibold">دلیل انتخاب پیشنهاد</h2>
            <Errors :errors="award.errors" />
            <p class="text-sm leading-7 text-slate-600">
                ساخت سفارش به معنی تأیید خرید نیست؛ سفارش با مبلغ واقعی از مسیر
                تأیید تنظیم‌شده عبور می‌کند.
            </p>
            <label class="block text-sm"
                >مبنای انتخاب<textarea
                    v-model="award.reason"
                    required
                    rows="4"
                    maxlength="4000"
                    class="mt-2 w-full"
                />
            </label>
            <div class="flex gap-3">
                <button
                    :disabled="award.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    ساخت پیش‌نویس سفارش</button
                ><button
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="choosing = null"
                >
                    انصراف
                </button>
            </div>
        </form>
        <form
            v-if="open"
            class="space-y-5 rounded-2xl border bg-white p-5 sm:p-6"
            @submit.prevent="save"
        >
            <h2 class="font-semibold">
                {{ selected ? "ویرایش پیشنهاد" : "پیشنهاد جدید" }}
            </h2>
            <Errors :errors="form.errors" />
            <div class="grid gap-5 sm:grid-cols-2">
                <label class="text-sm"
                    >سازمان تأمین‌کننده<select
                        v-model="form.external_organization_id"
                        class="mt-2 w-full"
                        @change="form.external_contact_id = null"
                    >
                        <option :value="null">شخص مستقل یا بدون سازمان</option>
                        <option
                            v-for="organization in organizations"
                            :key="organization.id"
                            :value="organization.id"
                        >
                            {{ organization.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >شخص رابط<select
                        v-model="form.external_contact_id"
                        class="mt-2 w-full"
                    >
                        <option :value="null">بدون شخص رابط</option>
                        <option
                            v-for="contact in contacts"
                            :key="contact.id"
                            :value="contact.id"
                        >
                            {{ contact.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >شماره یا مرجع پیشنهاد<input
                        v-model="form.reference"
                        required
                        maxlength="100"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >واحد مبلغ<select
                        v-model="form.currency"
                        class="mt-2 w-full"
                    >
                        <option value="IRR">ریال</option>
                        <option value="IRT">تومان</option>
                    </select></label
                ><label class="text-sm"
                    >اعتبار پیشنهاد<JalaliDatePicker
                        v-model="form.valid_until"
                        required
                        class="mt-2 block" /></label
                ><label class="text-sm"
                    >روز تا تحویل<input
                        v-model.number="form.delivery_days"
                        type="number"
                        min="0"
                        max="3650"
                        required
                        class="mt-2 w-full"
                /></label>
            </div>
            <fieldset
                v-for="(line, index) in form.lines"
                :key="index"
                class="grid gap-4 rounded-xl border p-4 sm:grid-cols-3"
            >
                <legend class="px-2 text-sm">ردیف {{ index + 1 }}</legend>
                <label class="text-sm"
                    >شرح<input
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
                        inputmode="decimal"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >تخفیف (درصد)<input
                        :value="line.discount_bps / 100"
                        @input="
                            line.discount_bps = Math.round(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) * 100,
                            )
                        "
                        type="number"
                        required
                        min="0"
                        max="100"
                        step="0.01"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >مالیات (درصد)<input
                        :value="line.tax_bps / 100"
                        @input="
                            line.tax_bps = Math.round(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) * 100,
                            )
                        "
                        type="number"
                        required
                        min="0"
                        max="100"
                        step="0.01"
                        class="mt-2 w-full"
                    /><span class="mt-2 block text-xs text-slate-500"
                        >درصد مصوب برای همین ردیف</span
                    ></label
                ><button
                    type="button"
                    :disabled="form.lines.length < 2"
                    class="self-end rounded-xl border px-4 py-2 text-sm text-rose-700"
                    @click="form.lines.splice(index, 1)"
                >
                    حذف ردیف
                </button>
            </fieldset>
            <button
                type="button"
                :disabled="form.lines.length >= 100"
                class="rounded-xl border px-4 py-2 text-sm"
                @click="
                    form.lines.push({
                        name: '',
                        quantity: '1',
                        unit_price: '',
                        discount_bps: 0,
                        tax_bps: 0,
                    })
                "
            >
                افزودن ردیف</button
            ><label class="block text-sm"
                >شرایط پرداخت و تحویل<textarea
                    v-model="form.terms"
                    rows="4"
                    maxlength="10000"
                    class="mt-2 w-full"
                />
            </label>
            <div class="flex gap-3">
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{
                        form.processing ? "در حال ذخیره…" : "ذخیرهٔ پیشنهاد"
                    }}</button
                ><button
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="open = false"
                >
                    انصراف
                </button>
            </div>
        </form>
        <OperationsResources
            kind="procurement"
            :target-id="record.id"
            :can-manage="true"
    /></OperationsLayout>
</template>
