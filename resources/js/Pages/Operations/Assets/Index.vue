<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { assetStates, type OperationsPage } from "@/types/operations";
const props = defineProps<{
    assets: OperationsPage<{
        id: number;
        code: string;
        name: string;
        state: string;
        category: { name: string };
        assignee: { name: string } | null;
        department: { name: string } | null;
    }>;
    filters: { q?: string; state?: string };
    canManage: boolean;
}>();
const filter = ref({ ...props.filters });
</script>
<template>
    <OperationsLayout
        title="دارایی‌های سازمان"
        subtitle="دارایی‌های قابل مشاهده، تحویل‌گیرندگان و وضعیت نگهداری تجهیزات را پیگیری کنید."
        ><template #actions
            ><template v-if="canManage"
                ><Link
                    :href="route('operations.assets.categories')"
                    class="rounded-xl border bg-white px-4 py-3 text-sm"
                    >دسته‌های دارایی</Link
                ><Link
                    :href="route('operations.assets.create')"
                    class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                    >دارایی جدید</Link
                ></template
            ></template
        >
        <form
            class="flex flex-wrap gap-4 rounded-2xl border bg-white p-5"
            @submit.prevent="
                router.get(route('operations.assets.index'), filter, {
                    preserveState: true,
                    replace: true,
                })
            "
        >
            <label class="min-w-0 flex-1 text-sm"
                >نام یا کد دارایی<input
                    v-model="filter.q"
                    type="search"
                    maxlength="150"
                    class="mt-2 w-full" /></label
            ><label class="text-sm"
                >وضعیت<select v-model="filter.state" class="mt-2 w-full">
                    <option value="">همه</option>
                    <option
                        v-for="(label, key) in assetStates"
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
        <section class="rounded-2xl border bg-white p-5">
            <p
                v-if="!assets.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                دارایی قابل مشاهده‌ای با این مشخصات پیدا نشد.
            </p>
            <Link
                v-for="asset in assets.data"
                :key="asset.id"
                :href="route('operations.assets.show', asset.id)"
                class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5 hover:bg-slate-50"
                ><div>
                    <h2 class="font-semibold">{{ asset.name }}</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ asset.code }} · {{ asset.category.name }}
                    </p>
                    <p
                        v-if="asset.assignee || asset.department"
                        class="mt-2 text-xs text-slate-500"
                    >
                        {{ asset.assignee?.name }} ·
                        {{ asset.department?.name }}
                    </p>
                </div>
                <span
                    class="rounded-full bg-indigo-50 px-3 py-1 text-xs text-indigo-800"
                    >{{ assetStates[asset.state] }}</span
                ></Link
            ><Pagination :data="assets" /></section
    ></OperationsLayout>
</template>
