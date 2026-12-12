<script setup lang="ts">
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
type Category = {
    id: number;
    revision: number;
    name: string;
    is_active: boolean;
};
defineProps<{ categories: Category[]; canManage: boolean }>();
const editing = ref(false);
const selected = ref<number | null>(null);
const form = useForm({ revision: 1, name: "", is_active: true });
function edit(row: Category | null) {
    selected.value = row?.id ?? null;
    form.defaults({
        revision: row?.revision ?? 1,
        name: row?.name ?? "",
        is_active: row?.is_active ?? true,
    });
    form.reset();
    form.clearErrors();
    editing.value = true;
}
function save() {
    const options = { onSuccess: () => (editing.value = false) };
    if (selected.value)
        form.put(
            route("operations.assets.categories.update", selected.value),
            options,
        );
    else form.post(route("operations.assets.categories.store"), options);
}
</script>
<template>
    <OperationsLayout
        title="دسته‌های دارایی"
        subtitle="دسته‌ها مبنای درخواست و انتخاب تجهیز هنگام تحویل هستند."
        ><template #actions
            ><Link
                :href="route('operations.assets.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >دارایی‌ها</Link
            ><button
                v-if="canManage"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="edit(null)"
            >
                دستهٔ جدید
            </button></template
        >
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border bg-white p-5">
                <p
                    v-if="!categories.length"
                    class="py-10 text-center text-sm text-slate-500"
                >
                    دسته‌ای تعریف نشده است.
                </p>
                <article
                    v-for="category in categories"
                    :key="category.id"
                    class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                >
                    <div>
                        <h2 class="font-semibold">{{ category.name }}</h2>
                        <p class="mt-2 text-xs text-slate-500">
                            {{ category.is_active ? "فعال" : "غیرفعال" }}
                        </p>
                    </div>
                    <button
                        v-if="canManage"
                        class="rounded-xl border px-4 py-2 text-sm"
                        @click="edit(category)"
                    >
                        ویرایش
                    </button>
                </article>
            </section>
            <form
                v-if="editing && canManage"
                class="space-y-5 rounded-2xl border bg-white p-5"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">
                    {{ selected ? "ویرایش دسته" : "دستهٔ جدید" }}
                </h2>
                <Errors :errors="form.errors" /><label class="block text-sm"
                    >نام دسته<input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label class="flex items-center gap-3 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="rounded"
                    />برای انتخاب جدید فعال باشد</label
                >
                <div class="flex gap-3">
                    <button
                        :disabled="form.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                    >
                        ذخیره</button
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
