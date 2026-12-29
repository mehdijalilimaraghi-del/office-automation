<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
type Policy = {
    id: number;
    name: string;
    deducts_balance: boolean;
    day_minutes: number;
    is_active: boolean;
};
defineProps<{ policies: Policy[]; canManage: boolean }>();
const selected = ref<number | null>(null);
const editing = ref(false);
const form = useForm({
    name: "",
    deducts_balance: true,
    day_minutes: 480,
    is_active: true,
});
function edit(policy: Policy | null) {
    selected.value = policy?.id ?? null;
    form.defaults({
        name: policy?.name ?? "",
        deducts_balance: policy?.deducts_balance ?? true,
        day_minutes: policy?.day_minutes ?? 480,
        is_active: policy?.is_active ?? true,
    });
    form.reset();
    form.clearErrors();
    editing.value = true;
}
function save() {
    const options = {
        onSuccess: () => {
            editing.value = false;
            form.reset();
        },
    };
    if (selected.value)
        form.put(
            route("operations.hr.policies.update", selected.value),
            options,
        );
    else form.post(route("operations.hr.policies.store"), options);
}
</script>
<template>
    <OperationsLayout
        title="سیاست‌های مرخصی"
        subtitle="مدت روز کاری و نحوهٔ کسر مانده را طبق رویهٔ مصوب سازمان تعیین کنید؛ ایجاد نوع مرخصی، خودکار مانده‌ای به افراد اختصاص نمی‌دهد."
        ><template #actions
            ><button
                v-if="canManage"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="edit(null)"
            >
                نوع مرخصی جدید
            </button></template
        >
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-semibold">انواع مرخصی</h2>
                <p
                    v-if="!policies.length"
                    class="py-10 text-center text-sm text-slate-500"
                >
                    هنوز نوع مرخصی تعریف نشده است.
                </p>
                <article
                    v-for="policy in policies"
                    :key="policy.id"
                    class="mt-4 rounded-xl border p-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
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
                        {{
                            policy.deducts_balance
                                ? "با کسر مانده"
                                : "بدون کسر مانده"
                        }}
                        · هر روز
                        {{ policy.day_minutes.toLocaleString("fa-IR") }} دقیقه
                    </p>
                    <button
                        v-if="canManage"
                        class="mt-3 rounded-xl border px-4 py-2 text-sm"
                        @click="edit(policy)"
                    >
                        ویرایش سیاست
                    </button>
                </article>
            </section>
            <form
                v-if="editing && canManage"
                class="space-y-5 rounded-2xl border bg-white p-5"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">
                    {{ selected ? "ویرایش سیاست" : "سیاست جدید" }}
                </h2>
                <Errors :errors="form.errors" /><label class="block text-sm"
                    >نام<input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label class="block text-sm"
                    >دقیقه در هر روز کاری<PersianNumberInput
                        v-model="form.day_minutes"
                        required
                        :min="1"
                        :max="1440"
                        class="mt-2 w-full" /></label
                ><label class="flex items-center gap-3 text-sm"
                    ><input
                        v-model="form.deducts_balance"
                        type="checkbox"
                        class="rounded"
                    />از مانده کسر شود</label
                ><label class="flex items-center gap-3 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="rounded"
                    />برای درخواست‌های جدید فعال باشد</label
                >
                <p class="text-xs leading-7 text-slate-500">
                    تغییر این سیاست، اسناد مانده و رزروهای قبلی را بازنویسی
                    نمی‌کند. برای توقف درخواست جدید، سیاست را غیرفعال کنید.
                </p>
                <div class="flex gap-3">
                    <button
                        :disabled="form.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                    >
                        {{
                            form.processing ? "در حال ذخیره…" : "ذخیره"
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
        </div></OperationsLayout
    >
</template>
