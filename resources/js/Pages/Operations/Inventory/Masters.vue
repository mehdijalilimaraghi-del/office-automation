<script setup lang="ts">
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { inventoryQuantity, type OperationsPage } from "@/types/operations";
type Warehouse = {
    id: number;
    revision: number;
    code: string;
    name: string;
    department_id: number;
    is_active: boolean;
    department: { name: string };
};
type Item = {
    id: number;
    revision: number;
    code: string;
    name: string;
    unit: string;
    minimum_milli: number;
    is_active: boolean;
};
const props = defineProps<{
    warehouses: Warehouse[];
    items: OperationsPage<Item>;
    departments: Array<{ id: number; name: string }>;
    canManage: boolean;
}>();
const tab = ref("warehouses");
const editing = ref("");
const selected = ref<number | null>(null);
const warehouse = useForm({
    revision: 1,
    code: "",
    name: "",
    department_id: props.departments[0]?.id ?? "",
    is_active: true,
});
const item = useForm({
    revision: 1,
    code: "",
    name: "",
    unit: "",
    minimum: "0",
    is_active: true,
});
function editWarehouse(row: Warehouse | null) {
    selected.value = row?.id ?? null;
    warehouse.defaults({
        revision: row?.revision ?? 1,
        code: row?.code ?? "",
        name: row?.name ?? "",
        department_id: row?.department_id ?? props.departments[0]?.id ?? "",
        is_active: row?.is_active ?? true,
    });
    warehouse.reset();
    warehouse.clearErrors();
    editing.value = "warehouse";
}
function editItem(row: Item | null) {
    selected.value = row?.id ?? null;
    item.defaults({
        revision: row?.revision ?? 1,
        code: row?.code ?? "",
        name: row?.name ?? "",
        unit: row?.unit ?? "",
        minimum: row ? (row.minimum_milli / 1000).toString() : "0",
        is_active: row?.is_active ?? true,
    });
    item.reset();
    item.clearErrors();
    editing.value = "item";
}
function saveWarehouse() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = ""),
    };
    if (selected.value)
        warehouse.put(
            route("operations.inventory.warehouses.update", selected.value),
            options,
        );
    else
        warehouse.post(route("operations.inventory.warehouses.store"), options);
}
function saveItem() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = ""),
    };
    if (selected.value)
        item.put(
            route("operations.inventory.items.update", selected.value),
            options,
        );
    else item.post(route("operations.inventory.items.store"), options);
}
</script>
<template>
    <OperationsLayout
        title="انبارها و کالاها"
        subtitle="کد یکتا، واحد اندازه‌گیری و حد سفارش را یک بار تعریف کنید. اطلاعات دارای گردش حذف نمی‌شوند."
        ><template #actions
            ><Link
                :href="route('operations.inventory.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >موجودی</Link
            ></template
        >
        <div class="flex flex-wrap gap-3 rounded-2xl border bg-white p-2">
            <button
                class="rounded-xl px-5 py-3 text-sm"
                :class="
                    tab === 'warehouses' ? 'bg-indigo-50 text-indigo-800' : ''
                "
                :aria-pressed="tab === 'warehouses'"
                @click="tab = 'warehouses'"
            >
                انبارها</button
            ><button
                class="rounded-xl px-5 py-3 text-sm"
                :class="tab === 'items' ? 'bg-indigo-50 text-indigo-800' : ''"
                :aria-pressed="tab === 'items'"
                @click="tab = 'items'"
            >
                کالاها
            </button>
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section
                v-show="tab === 'warehouses'"
                class="rounded-2xl border bg-white p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold">انبارهای سازمان</h2>
                    <button
                        v-if="canManage"
                        class="rounded-xl bg-indigo-600 px-4 py-2 text-sm text-white"
                        @click="editWarehouse(null)"
                    >
                        انبار جدید
                    </button>
                </div>
                <p
                    v-if="!warehouses.length"
                    class="py-8 text-center text-sm text-slate-500"
                >
                    انباری تعریف نشده است.
                </p>
                <article
                    v-for="row in warehouses"
                    :key="row.id"
                    class="mt-4 rounded-xl border p-4"
                >
                    <h3 class="font-semibold">{{ row.name }}</h3>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ row.code }} · {{ row.department?.name }} ·
                        {{ row.is_active ? "فعال" : "غیرفعال" }}
                    </p>
                    <button
                        v-if="canManage"
                        class="mt-3 rounded-xl border px-4 py-2 text-sm"
                        @click="editWarehouse(row)"
                    >
                        ویرایش
                    </button>
                </article>
            </section>
            <section
                v-show="tab === 'items'"
                class="rounded-2xl border bg-white p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold">کالاهای سازمان</h2>
                    <button
                        v-if="canManage"
                        class="rounded-xl bg-indigo-600 px-4 py-2 text-sm text-white"
                        @click="editItem(null)"
                    >
                        کالای جدید
                    </button>
                </div>
                <p
                    v-if="!items.data.length"
                    class="py-8 text-center text-sm text-slate-500"
                >
                    کالایی تعریف نشده است.
                </p>
                <article
                    v-for="row in items.data"
                    :key="row.id"
                    class="mt-4 rounded-xl border p-4"
                >
                    <h3 class="font-semibold">{{ row.name }}</h3>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ row.code }} · {{ row.unit }} · حد سفارش
                        {{ inventoryQuantity(row.minimum_milli) }} ·
                        {{ row.is_active ? "فعال" : "غیرفعال" }}
                    </p>
                    <button
                        v-if="canManage"
                        class="mt-3 rounded-xl border px-4 py-2 text-sm"
                        @click="editItem(row)"
                    >
                        ویرایش
                    </button>
                </article>
                <Pagination :data="items" />
            </section>
            <form
                v-if="editing === 'warehouse' && canManage"
                class="space-y-5 rounded-2xl border bg-white p-5"
                @submit.prevent="saveWarehouse"
            >
                <h2 class="font-semibold">
                    {{ selected ? "ویرایش انبار" : "انبار جدید" }}
                </h2>
                <Errors :errors="warehouse.errors" /><label
                    class="block text-sm"
                    >کد انبار<input
                        v-model="warehouse.code"
                        required
                        maxlength="40"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >نام انبار<input
                        v-model="warehouse.name"
                        required
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >واحد محل استقرار<select
                        v-model="warehouse.department_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="unit in departments"
                            :key="unit.id"
                            :value="unit.id"
                        >
                            {{ unit.name }}
                        </option>
                    </select></label
                ><label class="flex gap-3 text-sm"
                    ><input
                        v-model="warehouse.is_active"
                        type="checkbox"
                        class="rounded"
                    />فعال</label
                >
                <div class="flex gap-3">
                    <button
                        :disabled="warehouse.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                    >
                        ذخیرهٔ انبار</button
                    ><button
                        type="button"
                        class="rounded-xl border px-5 py-3 text-sm"
                        @click="editing = ''"
                    >
                        انصراف
                    </button>
                </div>
            </form>
            <form
                v-if="editing === 'item' && canManage"
                class="space-y-5 rounded-2xl border bg-white p-5"
                @submit.prevent="saveItem"
            >
                <h2 class="font-semibold">
                    {{ selected ? "ویرایش کالا" : "کالای جدید" }}
                </h2>
                <Errors :errors="item.errors" /><label class="block text-sm"
                    >کد کالا<input
                        v-model="item.code"
                        required
                        maxlength="60"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >نام کالا<input
                        v-model="item.name"
                        required
                        maxlength="255"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >واحد اندازه‌گیری<input
                        v-model="item.unit"
                        required
                        maxlength="40"
                        placeholder="مثلاً عدد، متر یا کیلوگرم"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >حد سفارش<input
                        v-model="item.minimum"
                        required
                        inputmode="decimal"
                        class="mt-2 w-full" /></label
                ><label class="flex gap-3 text-sm"
                    ><input
                        v-model="item.is_active"
                        type="checkbox"
                        class="rounded"
                    />فعال</label
                >
                <p class="text-xs leading-7 text-slate-500">
                    واحد اندازه‌گیری پس از ایجاد موجودی قابل تغییر نیست.
                </p>
                <div class="flex gap-3">
                    <button
                        :disabled="item.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                    >
                        ذخیرهٔ کالا</button
                    ><button
                        type="button"
                        class="rounded-xl border px-5 py-3 text-sm"
                        @click="editing = ''"
                    >
                        انصراف
                    </button>
                </div>
            </form>
        </div></OperationsLayout
    >
</template>
