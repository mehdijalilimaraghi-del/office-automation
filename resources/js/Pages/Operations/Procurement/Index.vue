<script setup lang="ts">
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { operationsDate, type OperationsPage } from "@/types/operations";
const props = defineProps<{
    cases: OperationsPage<{
        id: number;
        title: string;
        status: string;
        updated_at: string;
        request: { requester: { name: string } };
    }>;
    filters: { q?: string; status?: string };
    approvedRequests: Array<{ id: number; title: string }>;
}>();
const filter = ref({ ...props.filters });
const open = ref(false);
const form = useForm({
    request_id: "",
    description: "",
    due_on: null as string | null,
});
</script>
<template>
    <OperationsLayout
        title="تدارکات و تأمین"
        subtitle="برای هر درخواست خرید تأییدشده، پیشنهاد تأمین‌کنندگان را ثبت و سفارش منتخب را از مسیر تأیید مستقل صادر کنید."
        ><template #actions
            ><button
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="open = !open"
            >
                پروندهٔ تأمین جدید
            </button></template
        >
        <form
            v-if="open"
            class="space-y-5 rounded-2xl border bg-white p-5"
            @submit.prevent="form.post(route('operations.procurement.store'))"
        >
            <h2 class="font-semibold">انتخاب درخواست مبنا</h2>
            <Errors :errors="form.errors" /><label class="block text-sm"
                >درخواست خرید تأییدشده<select
                    v-model="form.request_id"
                    required
                    class="mt-2 w-full"
                >
                    <option value="" disabled>انتخاب درخواست</option>
                    <option
                        v-for="request in approvedRequests"
                        :key="request.id"
                        :value="request.id"
                    >
                        {{ request.title }}
                    </option>
                </select></label
            >
            <p
                v-if="!approvedRequests.length"
                class="text-sm leading-7 text-amber-800"
            >
                درخواست خرید تأییدشدهٔ بدون پرونده وجود ندارد.
            </p>
            <label class="block text-sm"
                >مهلت دریافت پیشنهادها<JalaliDatePicker
                    v-model="form.due_on"
                    class="mt-2 block" /></label
            ><label class="block text-sm"
                >توضیحات استعلام<textarea
                    v-model="form.description"
                    rows="4"
                    maxlength="10000"
                    class="mt-2 w-full"
                /></label
            ><button
                :disabled="form.processing || !approvedRequests.length"
                class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
            >
                {{ form.processing ? "در حال ایجاد…" : "ایجاد پرونده" }}
            </button>
        </form>
        <form
            class="flex flex-wrap gap-4 rounded-2xl border bg-white p-5"
            @submit.prevent="
                router.get(route('operations.procurement.index'), filter, {
                    preserveState: true,
                    replace: true,
                })
            "
        >
            <label class="min-w-0 flex-1 text-sm"
                >عنوان<input
                    v-model="filter.q"
                    type="search"
                    maxlength="150"
                    class="mt-2 w-full" /></label
            ><label class="text-sm"
                >وضعیت<select v-model="filter.status" class="mt-2 w-full">
                    <option value="">همه</option>
                    <option value="open">در حال تأمین</option>
                    <option value="ordered">سفارش تأییدشده</option>
                </select></label
            ><button
                class="self-end rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
            >
                اعمال فیلتر
            </button>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <p
                v-if="!cases.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                پروندهٔ تأمینی یافت نشد.
            </p>
            <Link
                v-for="record in cases.data"
                :key="record.id"
                :href="route('operations.procurement.show', record.id)"
                class="mt-4 flex flex-wrap justify-between gap-4 rounded-xl border p-4 hover:bg-slate-50"
                ><div>
                    <h2 class="font-semibold">{{ record.title }}</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ record.request?.requester?.name }} ·
                        {{ operationsDate(record.updated_at) }}
                    </p>
                </div>
                <span
                    class="self-center rounded-full bg-indigo-50 px-3 py-1 text-xs text-indigo-800"
                    >{{
                        record.status === "ordered"
                            ? "سفارش تأییدشده"
                            : "در حال تأمین"
                    }}</span
                ></Link
            ><Pagination :data="cases" /></section
    ></OperationsLayout>
</template>
