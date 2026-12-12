<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import { requestKinds } from "@/types/operations";
type Domain = { department_id: number | null; delegates: number[] };
type Step = { type: string; id: number | null };
type Config = Record<"hr" | "procurement" | "inventory" | "assets", Domain> & {
    approval_policies: Record<string, Step[]>;
};
const props = defineProps<{
    settings: { revision: number; configuration: Config };
    departments: Array<{
        id: number;
        name: string;
        manager: { name: string } | null;
    }>;
    users: Array<{
        id: number;
        name: string;
        departments: Array<{ id: number }>;
    }>;
}>();
const form = useForm({
    revision: props.settings.revision,
    ...(structuredClone(
        JSON.parse(JSON.stringify(props.settings.configuration)),
    ) as Config),
});
const domains = [
    {
        key: "hr" as const,
        label: "منابع انسانی",
        description: "پرونده‌های محرمانه، حضور و ماندهٔ مرخصی",
    },
    {
        key: "procurement" as const,
        label: "تدارکات",
        description: "درخواست خرید و تأمین کالا و خدمات",
    },
    {
        key: "inventory" as const,
        label: "انبار",
        description: "ورود، خروج و تحویل کالا",
    },
    {
        key: "assets" as const,
        label: "دارایی‌ها",
        description: "تخصیص، بازگشت و نگهداری تجهیزات",
    },
];
useSalesDraftGuard(() => form.isDirty && !form.processing);
function save() {
    form.put(route("operations.settings.save"), {
        onSuccess: () => form.defaults(),
    });
}
function members(unit: number | null) {
    return props.users.filter((u) =>
        u.departments.some((d) => d.id === Number(unit)),
    );
}
</script>
<template>
    <OperationsLayout
        title="تنظیم مسئولیت‌ها و تأیید درخواست‌ها"
        subtitle="واحد مسئول هر حوزه و مسیر بررسی هر درخواست را جداگانه تعیین کنید. دسترسی مدیریت تنظیمات به معنی دسترسی به محتوای پرونده‌های پرسنلی نیست."
        ><Errors :errors="form.errors" />
        <form class="space-y-6" @submit.prevent="save">
            <section class="grid gap-5 md:grid-cols-2">
                <fieldset
                    v-for="domain in domains"
                    :key="domain.key"
                    class="rounded-2xl border bg-white p-5"
                >
                    <legend class="px-2 font-semibold">
                        {{ domain.label }}
                    </legend>
                    <p class="mb-4 text-sm leading-7 text-slate-500">
                        {{ domain.description }}
                    </p>
                    <label class="block text-sm"
                        >واحد مسئول<select
                            v-model="form[domain.key].department_id"
                            class="mt-2 w-full"
                            @change="form[domain.key].delegates = []"
                        >
                            <option :value="null">هنوز تعیین نشده</option>
                            <option
                                v-for="unit in departments"
                                :key="unit.id"
                                :value="unit.id"
                                :disabled="!unit.manager"
                            >
                                {{ unit.name }} ·
                                {{ unit.manager?.name ?? "بدون مدیر فعال" }}
                            </option>
                        </select></label
                    >
                    <p class="mt-4 text-sm font-medium">
                        مسئولان منتخب از همین واحد
                    </p>
                    <div
                        class="mt-3 max-h-52 space-y-3 overflow-y-auto rounded-xl border p-3"
                    >
                        <label
                            v-for="person in members(
                                form[domain.key].department_id,
                            )"
                            :key="person.id"
                            class="flex items-center gap-3 text-sm"
                            ><input
                                v-model="form[domain.key].delegates"
                                type="checkbox"
                                :value="person.id"
                                class="rounded"
                            />{{ person.name }}</label
                        >
                        <p
                            v-if="
                                !members(form[domain.key].department_id).length
                            "
                            class="text-sm text-slate-500"
                        >
                            ابتدا واحد دارای اعضای فعال را انتخاب کنید.
                        </p>
                    </div>
                    <p class="mt-3 text-xs leading-6 text-slate-500">
                        مدیر واحد به صورت خودکار مسئول است و می‌تواند مسئولان
                        همان حوزه را تغییر دهد.
                    </p>
                </fieldset>
            </section>
            <section class="rounded-2xl border bg-white p-5">
                <h2 class="font-semibold">مسیر تأیید درخواست‌ها</h2>
                <p class="mt-2 text-sm leading-7 text-slate-500">
                    مراحل به ترتیب اجرا می‌شوند. انتخاب «مدیر واحد
                    درخواست‌کننده» بر اساس واحد هر درخواست انجام می‌شود.
                    درخواست‌کننده نمی‌تواند درخواست خود را تأیید کند.
                </p>
                <fieldset
                    v-for="(label, kind) in requestKinds"
                    :key="kind"
                    class="mt-6 rounded-xl border p-4"
                >
                    <legend class="px-2 text-sm font-semibold">
                        {{ label }}
                    </legend>
                    <p
                        v-if="!form.approval_policies[kind]?.length"
                        class="text-sm text-amber-800"
                    >
                        ارسال این نوع درخواست تا تعیین مسیر تأیید امکان‌پذیر
                        نیست.
                    </p>
                    <div
                        v-for="(step, index) in form.approval_policies[kind]"
                        :key="index"
                        class="mt-3 grid items-end gap-3 sm:grid-cols-3"
                    >
                        <label class="text-sm"
                            >مرحلهٔ {{ index + 1
                            }}<select
                                v-model="step.type"
                                class="mt-2 w-full"
                                @change="step.id = null"
                            >
                                <option value="requester_manager">
                                    مدیر واحد درخواست‌کننده
                                </option>
                                <option value="department">
                                    مدیر واحد مشخص
                                </option>
                                <option value="user">فرد مشخص</option>
                            </select></label
                        ><label
                            v-if="step.type !== 'requester_manager'"
                            class="text-sm"
                            >تأییدکننده<select
                                v-model="step.id"
                                required
                                class="mt-2 w-full"
                            >
                                <option :value="null" disabled>
                                    انتخاب کنید
                                </option>
                                <template v-if="step.type === 'department'"
                                    ><option
                                        v-for="unit in departments"
                                        :key="unit.id"
                                        :value="unit.id"
                                        :disabled="!unit.manager"
                                    >
                                        {{ unit.name }} ·
                                        {{ unit.manager?.name }}
                                    </option></template
                                ><template v-else
                                    ><option
                                        v-for="person in users"
                                        :key="person.id"
                                        :value="person.id"
                                    >
                                        {{ person.name }}
                                    </option></template
                                >
                            </select></label
                        ><button
                            type="button"
                            class="rounded-xl border px-4 py-2 text-sm text-rose-700"
                            @click="
                                form.approval_policies[kind].splice(index, 1)
                            "
                        >
                            حذف مرحله
                        </button>
                    </div>
                    <button
                        type="button"
                        :disabled="
                            (form.approval_policies[kind]?.length ?? 0) >= 20
                        "
                        class="mt-4 rounded-xl border px-4 py-2 text-sm"
                        @click="
                            (form.approval_policies[kind] ??= []).push({
                                type: 'requester_manager',
                                id: null,
                            })
                        "
                    >
                        افزودن مرحله
                    </button>
                </fieldset>
            </section>
            <footer
                class="flex flex-wrap justify-between gap-4 rounded-2xl border bg-white p-5"
            >
                <p class="max-w-2xl text-sm leading-7 text-slate-500">
                    تغییر مسیر، درخواست‌های قبلاً ارسال‌شده را بازنویسی نمی‌کند.
                    تغییر مدیر واحد در مراحل باز، به مدیر فعلی اعمال می‌شود.
                </p>
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-6 py-3 text-sm text-white"
                >
                    {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ تنظیمات" }}
                </button>
            </footer>
        </form></OperationsLayout
    >
</template>
