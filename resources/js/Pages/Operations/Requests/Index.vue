<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import {
    requestKinds,
    requestStatuses,
    operationsDate,
    type BusinessRequest,
    type OperationsPage,
} from "@/types/operations";
const props = defineProps<{
    requests: OperationsPage<BusinessRequest>;
    filters: { kind?: string; status?: string; q?: string };
}>();
const filters = ref({ ...props.filters });
function search() {
    router.get(route("operations.requests.index"), filters.value, {
        preserveState: true,
        replace: true,
    });
}
</script>
<template>
    <OperationsLayout
        title="درخواست‌های سازمانی"
        subtitle="درخواست‌های خود و مواردی را که اجازهٔ بررسی آن‌ها دارید، با سابقهٔ مراحل پیگیری کنید."
        ><template #actions
            ><Link
                :href="route('operations.requests.create')"
                class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white"
                >درخواست جدید</Link
            ></template
        >
        <form
            class="grid gap-4 rounded-2xl border bg-white p-5 sm:grid-cols-4"
            @submit.prevent="search"
        >
            <label class="text-sm"
                >عنوان درخواست<input
                    v-model="filters.q"
                    type="search"
                    maxlength="150"
                    class="mt-2 w-full"
                    placeholder="جست‌وجو در عنوان" /></label
            ><label class="text-sm"
                >نوع درخواست<select v-model="filters.kind" class="mt-2 w-full">
                    <option value="">همهٔ انواع</option>
                    <option
                        v-for="(label, key) in requestKinds"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select></label
            ><label class="text-sm"
                >وضعیت<select v-model="filters.status" class="mt-2 w-full">
                    <option value="">همهٔ وضعیت‌ها</option>
                    <option
                        v-for="(label, key) in requestStatuses"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select></label
            ><button
                class="self-end rounded-xl bg-slate-900 px-4 py-3 text-sm text-white"
            >
                اعمال فیلتر
            </button>
        </form>
        <section class="overflow-hidden rounded-2xl border bg-white">
            <div class="border-b p-5">
                <h2 class="font-semibold">فهرست درخواست‌ها</h2>
                <p class="mt-2 text-sm text-slate-500">
                    اطلاعات محرمانه فقط برای افراد مجاز نمایش داده می‌شود.
                </p>
            </div>
            <div v-if="!requests.data.length" class="p-12 text-center">
                <h3 class="font-semibold text-slate-700">درخواستی یافت نشد</h3>
                <p class="mt-3 text-sm text-slate-500">
                    فیلترها را تغییر دهید یا نخستین درخواست خود را ثبت کنید.
                </p>
            </div>
            <div v-else class="divide-y">
                <Link
                    v-for="record in requests.data"
                    :key="record.id"
                    :href="route('operations.requests.show', record.id)"
                    class="flex flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-50"
                    ><div class="min-w-0">
                        <p class="break-words font-semibold text-slate-900">
                            {{ record.title }}
                        </p>
                        <p class="mt-2 text-sm text-slate-500">
                            {{ requestKinds[record.kind] }} ·
                            {{ record.requester?.name }} ·
                            {{ operationsDate(record.updated_at) }}
                        </p>
                    </div>
                    <span
                        class="rounded-full px-3 py-1 text-xs"
                        :class="
                            record.status === 'submitted'
                                ? 'bg-amber-50 text-amber-800'
                                : record.status === 'approved'
                                  ? 'bg-emerald-50 text-emerald-800'
                                  : 'bg-slate-100 text-slate-700'
                        "
                        >{{ requestStatuses[record.status] }}</span
                    ></Link
                >
            </div>
            <div class="px-5 pb-5">
                <Pagination :data="requests" />
            </div></section
    ></OperationsLayout>
</template>
