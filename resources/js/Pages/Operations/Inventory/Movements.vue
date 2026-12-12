<script setup lang="ts">
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { createRequestKey } from "@/Utils/requestKey";
import {
    inventoryQuantity,
    operationsDate,
    type OperationsPage,
} from "@/types/operations";
type Line = { item_id: number | string; quantity: string };
type Approved = {
    id: number;
    title: string;
    requester: string;
    payload: { warehouse_id: number; items: Line[] };
};
type Movement = {
    id: number;
    kind: string;
    reason: string;
    created_at: string;
    reversal_of: number | null;
    actor: { name: string };
    entries: Array<{
        id: number;
        delta_milli: number;
        balance_after_milli: number;
        balance: {
            item: { name: string; unit: string };
            warehouse: { name: string };
        };
    }>;
};
const props = defineProps<{
    movements: OperationsPage<Movement>;
    warehouses: Array<{ id: number; name: string }>;
    items: Array<{ id: number; name: string; code: string; unit: string }>;
    approved: Approved[];
}>();
const open = ref(false);
const confirmation = ref(false);
const expanded = ref<number | null>(null);
const form = useForm({
    request_key: createRequestKey(),
    kind: "receipt",
    warehouse_id: props.warehouses[0]?.id ?? "",
    target_warehouse_id: "" as number | string,
    request_id: "" as number | string,
    reversal_of: null as number | null,
    reason: "",
    items: [{ item_id: props.items[0]?.id ?? "", quantity: "1" }] as Line[],
});
const labels: Record<string, string> = {
    receipt: "ورود کالا",
    issue: "تحویل درخواست تأییدشده",
    transfer: "انتقال بین انبارها",
    reversal: "سند برگشتی",
};
function begin() {
    form.reset();
    form.clearErrors();
    form.request_key = createRequestKey();
    open.value = true;
    confirmation.value = false;
}
function reverse(id: number) {
    begin();
    form.kind = "reversal";
    form.reversal_of = id;
}
function selectRequest() {
    const row = props.approved.find((r) => r.id === Number(form.request_id));
    if (row) {
        form.warehouse_id = row.payload.warehouse_id;
        form.items = row.payload.items.map((line) => ({ ...line }));
    }
}
function save() {
    form.post(route("operations.inventory.movements.store"), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            confirmation.value = false;
            form.reset();
        },
    });
}
</script>
<template>
    <OperationsLayout
        title="اسناد گردش انبار"
        subtitle="هر سند قطعی، موجودی و سابقهٔ تحویل را هم‌زمان ثبت می‌کند. سند ثبت‌شده قابل ویرایش یا حذف نیست."
        ><template #actions
            ><Link
                :href="route('operations.inventory.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >موجودی</Link
            ><button
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="begin"
            >
                سند جدید
            </button></template
        >
        <form
            v-if="open"
            class="space-y-5 rounded-2xl border bg-white p-5 sm:p-6"
            @submit.prevent="confirmation ? save() : (confirmation = true)"
        >
            <h2 class="font-semibold">
                {{
                    form.kind === "reversal"
                        ? `برگشت سند شمارهٔ ${form.reversal_of}`
                        : "ثبت گردش جدید"
                }}
            </h2>
            <Errors :errors="form.errors" />
            <fieldset
                :disabled="form.processing || confirmation"
                class="space-y-5"
            >
                <label v-if="form.kind !== 'reversal'" class="block text-sm"
                    >نوع سند<select
                        v-model="form.kind"
                        class="mt-2 w-full"
                        @change="
                            form.request_id = '';
                            form.items = [
                                { item_id: items[0]?.id ?? '', quantity: '1' },
                            ];
                        "
                    >
                        <option value="receipt">ورود کالا</option>
                        <option value="issue">تحویل درخواست تأییدشده</option>
                        <option value="transfer">انتقال بین انبارها</option>
                    </select></label
                ><label v-if="form.kind === 'issue'" class="block text-sm"
                    >درخواست تأییدشده<select
                        v-model="form.request_id"
                        required
                        class="mt-2 w-full"
                        @change="selectRequest"
                    >
                        <option value="" disabled>انتخاب درخواست</option>
                        <option
                            v-for="request in approved"
                            :key="request.id"
                            :value="request.id"
                        >
                            {{ request.title }} · {{ request.requester }}
                        </option>
                    </select></label
                >
                <div
                    v-if="form.kind !== 'reversal'"
                    class="grid gap-5 sm:grid-cols-2"
                >
                    <label class="text-sm"
                        >{{
                            form.kind === "receipt"
                                ? "انبار ورود"
                                : "انبار مبدأ"
                        }}<select
                            v-model="form.warehouse_id"
                            required
                            :disabled="form.kind === 'issue'"
                            class="mt-2 w-full"
                        >
                            <option
                                v-for="warehouse in warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select></label
                    ><label v-if="form.kind === 'transfer'" class="text-sm"
                        >انبار مقصد<select
                            v-model="form.target_warehouse_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option value="" disabled>انتخاب انبار مقصد</option>
                            <option
                                v-for="warehouse in warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                                :disabled="
                                    warehouse.id === Number(form.warehouse_id)
                                "
                            >
                                {{ warehouse.name }}
                            </option>
                        </select></label
                    >
                </div>
                <div v-if="form.kind !== 'reversal'" class="space-y-4">
                    <div
                        v-for="(line, index) in form.items"
                        :key="index"
                        class="grid gap-3 rounded-xl border p-4 sm:grid-cols-3"
                    >
                        <label class="text-sm"
                            >کالا<select
                                v-model="line.item_id"
                                required
                                :disabled="form.kind === 'issue'"
                                class="mt-2 w-full"
                            >
                                <option value="" disabled>انتخاب کالا</option>
                                <option
                                    v-for="item in items"
                                    :key="item.id"
                                    :value="item.id"
                                >
                                    {{ item.name }} · {{ item.code }} ·
                                    {{ item.unit }}
                                </option>
                            </select></label
                        ><label class="text-sm"
                            >مقدار<input
                                v-model="line.quantity"
                                required
                                :readonly="form.kind === 'issue'"
                                inputmode="decimal"
                                class="mt-2 w-full" /></label
                        ><button
                            v-if="form.kind !== 'issue'"
                            type="button"
                            :disabled="form.items.length < 2"
                            class="self-end rounded-xl border px-4 py-2 text-sm text-rose-700"
                            @click="form.items.splice(index, 1)"
                        >
                            حذف ردیف {{ index + 1 }}
                        </button>
                    </div>
                    <button
                        v-if="form.kind !== 'issue'"
                        type="button"
                        :disabled="form.items.length >= 100"
                        class="rounded-xl border px-4 py-2 text-sm"
                        @click="form.items.push({ item_id: '', quantity: '1' })"
                    >
                        افزودن کالا
                    </button>
                </div>
                <label class="block text-sm"
                    >شرح و مستند تحویل یا ورود<textarea
                        v-model="form.reason"
                        required
                        rows="3"
                        maxlength="2000"
                        class="mt-2 w-full"
                    />
                </label>
            </fieldset>
            <div
                v-if="confirmation"
                role="alert"
                class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900"
            >
                سند {{ labels[form.kind] }} قطعی می‌شود و موجودی تغییر خواهد
                کرد. برای اصلاح بعدی باید سند برگشتی ثبت کنید.
            </div>
            <div class="flex flex-wrap gap-3">
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{
                        form.processing
                            ? "در حال ثبت…"
                            : confirmation
                              ? "تأیید و ثبت قطعی"
                              : "بررسی سند"
                    }}</button
                ><button
                    v-if="confirmation"
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="confirmation = false"
                >
                    بازگشت به ویرایش</button
                ><button
                    type="button"
                    :disabled="form.processing"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="open = false"
                >
                    انصراف
                </button>
            </div>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">گردش ثبت‌شده</h2>
            <p
                v-if="!movements.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                سندی ثبت نشده است.
            </p>
            <article
                v-for="movement in movements.data"
                :key="movement.id"
                class="mt-5 rounded-xl border p-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="font-semibold">
                        {{ labels[movement.kind] }} ·
                        {{ movement.id.toLocaleString("fa-IR") }}
                    </h3>
                    <time class="text-xs text-slate-500">{{
                        operationsDate(movement.created_at)
                    }}</time>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    ثبت‌کننده: {{ movement.actor?.name }}
                </p>
                <p
                    class="mt-3 whitespace-pre-wrap break-words text-sm leading-7"
                >
                    {{ movement.reason }}
                </p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button
                        class="rounded-xl border px-3 py-2 text-xs"
                        :aria-expanded="expanded === movement.id"
                        @click="
                            expanded =
                                expanded === movement.id ? null : movement.id
                        "
                    >
                        ردیف‌های سند</button
                    ><button
                        v-if="movement.kind !== 'reversal'"
                        class="rounded-xl border px-3 py-2 text-xs text-rose-700"
                        @click="reverse(movement.id)"
                    >
                        ثبت سند برگشتی
                    </button>
                </div>
                <div v-if="expanded === movement.id" class="mt-4 space-y-3">
                    <div
                        v-for="entry in movement.entries"
                        :key="entry.id"
                        class="rounded-xl bg-slate-50 p-4 text-sm"
                    >
                        <p>
                            {{ entry.balance.item.name }} ·
                            {{ entry.balance.warehouse.name }}
                        </p>
                        <p class="mt-2 text-slate-600">
                            تغییر: {{ inventoryQuantity(entry.delta_milli) }}
                            {{ entry.balance.item.unit }} · موجودی پس از ثبت:
                            {{ inventoryQuantity(entry.balance_after_milli) }}
                        </p>
                    </div>
                </div>
            </article>
            <Pagination :data="movements" /></section
    ></OperationsLayout>
</template>
