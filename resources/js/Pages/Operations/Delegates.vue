<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
const props = defineProps<{
    domain: string;
    revision: number;
    selected: number[];
    users: Array<{ id: number; name: string }>;
}>();
const labels: Record<string, string> = {
    hr: "منابع انسانی",
    procurement: "تدارکات",
    inventory: "انبار",
    assets: "دارایی‌ها",
};
const form = useForm({
    revision: props.revision,
    delegates: [...props.selected],
});
useSalesDraftGuard(() => form.isDirty && !form.processing);
</script>
<template>
    <OperationsLayout
        :title="`مسئولان ${labels[domain]}`"
        subtitle="فقط اعضای فعال واحد خود را برای انجام کارهای این حوزه انتخاب کنید."
        ><Errors :errors="form.errors" />
        <form
            class="max-w-3xl space-y-5 rounded-2xl border bg-white p-6"
            @submit.prevent="
                form.put(route('operations.delegates.save', domain), {
                    onSuccess: () => form.defaults(),
                })
            "
        >
            <fieldset>
                <legend class="font-semibold">اعضای مجاز</legend>
                <div class="mt-5 max-h-[55vh] space-y-4 overflow-y-auto">
                    <label
                        v-for="person in users"
                        :key="person.id"
                        class="flex items-center gap-3 rounded-xl border p-4 text-sm"
                        ><input
                            v-model="form.delegates"
                            type="checkbox"
                            :value="person.id"
                            class="rounded"
                        />{{ person.name }}</label
                    >
                    <p
                        v-if="!users.length"
                        class="py-8 text-center text-sm text-slate-500"
                    >
                        عضو فعالی در این واحد ثبت نشده است.
                    </p>
                </div>
            </fieldset>
            <p class="text-sm leading-7 text-amber-800">
                اعطای مسئولیت منابع انسانی، دسترسی به اطلاعات خصوصی کارکنان را
                فراهم می‌کند؛ فقط افراد مسئول را انتخاب کنید.
            </p>
            <button
                :disabled="form.processing"
                class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
            >
                {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ مسئولان" }}
            </button>
        </form></OperationsLayout
    >
</template>
