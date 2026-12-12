<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
type Asset = {
    id: number;
    revision: number;
    code: string;
    name: string;
    category_id: number;
    serial_number: string | null;
    purchased_on: string | null;
    warranty_until: string | null;
    next_service_on: string | null;
    description: string | null;
};
const props = defineProps<{
    asset: Asset | null;
    categories: Array<{ id: number; name: string }>;
}>();
const a = props.asset;
const form = useForm({
    revision: a?.revision ?? 1,
    code: a?.code ?? "",
    name: a?.name ?? "",
    category_id: a?.category_id ?? props.categories[0]?.id ?? "",
    serial_number: a?.serial_number ?? "",
    purchased_on: a?.purchased_on ?? null,
    warranty_until: a?.warranty_until ?? null,
    next_service_on: a?.next_service_on ?? null,
    description: a?.description ?? "",
});
useSalesDraftGuard(() => form.isDirty && !form.processing);
function save() {
    const options = { onSuccess: () => form.defaults() };
    if (a) form.put(route("operations.assets.update", a.id), options);
    else form.post(route("operations.assets.store"), options);
}
</script>
<template>
    <OperationsLayout
        :title="asset ? 'ویرایش دارایی' : 'دارایی جدید'"
        subtitle="کد، دسته و مشخصات تجهیز را ثبت کنید؛ تحویل و بازگشت از صفحهٔ گردش دارایی انجام می‌شود."
        ><template #actions
            ><Link
                :href="
                    asset
                        ? route('operations.assets.show', asset.id)
                        : route('operations.assets.index')
                "
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >بازگشت</Link
            ></template
        ><Errors :errors="form.errors" />
        <form
            class="space-y-6 rounded-2xl border bg-white p-5 sm:p-6"
            @submit.prevent="save"
        >
            <div class="grid gap-5 sm:grid-cols-2">
                <label class="text-sm"
                    >کد یکتای دارایی<input
                        v-model="form.code"
                        required
                        maxlength="60"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >نام دارایی<input
                        v-model="form.name"
                        required
                        maxlength="255"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >دسته<select
                        v-model="form.category_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option value="" disabled>انتخاب دسته</option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="category.id"
                        >
                            {{ category.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >شمارهٔ سریال<input
                        v-model="form.serial_number"
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label class="text-sm"
                    >تاریخ خرید<JalaliDatePicker
                        v-model="form.purchased_on"
                        class="mt-2 block" /></label
                ><label class="text-sm"
                    >پایان ضمانت<JalaliDatePicker
                        v-model="form.warranty_until"
                        class="mt-2 block" /></label
                ><label class="text-sm"
                    >سرویس بعدی<JalaliDatePicker
                        v-model="form.next_service_on"
                        class="mt-2 block" /></label
                ><label class="text-sm sm:col-span-2"
                    >مشخصات و توضیحات<textarea
                        v-model="form.description"
                        rows="5"
                        maxlength="10000"
                        class="mt-2 w-full"
                    />
                </label>
            </div>
            <p v-if="!categories.length" class="text-sm text-amber-800">
                ابتدا مدیر حوزهٔ دارایی‌ها باید دستهٔ فعال تعریف کند.
            </p>
            <button
                :disabled="form.processing || !categories.length"
                class="rounded-xl bg-indigo-600 px-6 py-3 text-sm text-white"
            >
                {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ دارایی" }}
            </button>
        </form></OperationsLayout
    >
</template>
