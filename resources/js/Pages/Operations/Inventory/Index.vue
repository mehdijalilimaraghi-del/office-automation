<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { inventoryQuantity, type OperationsPage } from "@/types/operations";
const props = defineProps<{
    balances: OperationsPage<{
        id: number;
        quantity_milli: number;
        item_name: string;
        code: string;
        unit: string;
        minimum_milli: number;
        warehouse_name: string;
    }>;
    warehouses: Array<{ id: number; name: string }>;
    filters: { warehouse_id?: number; q?: string; low?: boolean };
    canManage: boolean;
}>();
const filter = ref({ ...props.filters });
</script>
<template>
    <OperationsLayout
        title="موجودی انبارها"
        subtitle="موجودی از اسناد قطعی ورود، خروج، انتقال و برگشت محاسبه می‌شود."
        ><template #actions
            ><Link
                :href="route('operations.inventory.masters')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >انبارها و کالاها</Link
            ><Link
                :href="route('operations.inventory.movements')"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >اسناد گردش انبار</Link
            ></template
        >
        <form
            class="grid gap-4 rounded-2xl border bg-white p-5 sm:grid-cols-4"
            @submit.prevent="
                router.get(
                    route('operations.inventory.index'),
                    { ...filter, low: filter.low ? 1 : 0 },
                    { preserveState: true, replace: true },
                )
            "
        >
            <label class="text-sm"
                >انبار<select v-model="filter.warehouse_id" class="mt-2 w-full">
                    <option :value="undefined">همهٔ انبارها</option>
                    <option
                        v-for="warehouse in warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select></label
            ><label class="text-sm"
                >نام کالا<input
                    v-model="filter.q"
                    type="search"
                    maxlength="150"
                    class="mt-2 w-full" /></label
            ><label class="flex items-center gap-3 text-sm"
                ><input
                    v-model="filter.low"
                    type="checkbox"
                    class="rounded"
                />در حد سفارش یا کمتر</label
            ><button
                class="self-end rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
            >
                اعمال فیلتر
            </button>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <p
                v-if="!balances.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                موجودی مطابق فیلتر پیدا نشد. برای کالای جدید ابتدا سند ورود ثبت
                کنید.
            </p>
            <article
                v-for="balance in balances.data"
                :key="balance.id"
                class="flex flex-wrap justify-between gap-4 border-b py-5"
            >
                <div>
                    <h2 class="font-semibold">{{ balance.item_name }}</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ balance.warehouse_name }} · کد {{ balance.code }}
                    </p>
                </div>
                <div class="text-end">
                    <p
                        class="font-semibold"
                        :class="
                            balance.quantity_milli <= balance.minimum_milli
                                ? 'text-amber-800'
                                : 'text-slate-900'
                        "
                    >
                        {{ inventoryQuantity(balance.quantity_milli) }}
                        {{ balance.unit }}
                    </p>
                    <p class="mt-2 text-xs text-slate-500">
                        حد سفارش: {{ inventoryQuantity(balance.minimum_milli) }}
                    </p>
                </div>
            </article>
            <Pagination :data="balances" /></section
    ></OperationsLayout>
</template>
