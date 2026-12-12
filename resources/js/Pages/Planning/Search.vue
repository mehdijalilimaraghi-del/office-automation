<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import PlanningLayout from "@/Components/PlanningLayout.vue";
const props = defineProps<{
    query: string;
    groups: Record<string, Array<{ id: number; title: string; url: string }>>;
}>();
const q = ref(props.query);
const searching = ref(false);
const labels: Record<string, string> = {
    tasks: "دستورکارها",
    correspondence: "مکاتبات",
    projects: "پروژه‌ها",
    documents: "اسناد",
    meetings: "جلسات",
    employees: "همکاران",
    requests: "درخواست‌های سازمانی",
};
function search() {
    searching.value = true;
    router.get(
        route("planning.search"),
        { q: q.value },
        {
            preserveState: true,
            replace: true,
            onFinish: () => (searching.value = false),
        },
    );
}
</script>
<template>
    <PlanningLayout
        title="جست‌وجوی سراسری"
        subtitle="فقط نتایجی را می‌بینید که در ماژول اصلی اجازهٔ مشاهدهٔ آن‌ها را دارید."
        ><form
            class="flex flex-wrap gap-3 rounded-2xl border bg-white p-5"
            @submit.prevent="search"
        >
            <label for="global-search" class="sr-only">عبارت جست‌وجو</label
            ><input
                id="global-search"
                v-model="q"
                name="q"
                required
                minlength="2"
                maxlength="150"
                type="search"
                autocomplete="off"
                placeholder="موضوع، عنوان سند یا نام همکار…"
                class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm"
            /><button
                type="submit"
                :disabled="searching"
                class="rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white disabled:opacity-50"
            >
                {{ searching ? "در حال جست‌وجو…" : "جست‌وجو" }}
            </button>
        </form>
        <p
            v-if="!query"
            class="rounded-2xl border border-dashed bg-white p-12 text-center text-sm text-slate-500"
        >
            برای شروع، حداقل دو حرف از عنوان موردنظر را وارد کنید.
        </p>
        <template v-else
            ><p class="text-xs leading-6 text-slate-500">
                برای هر بخش حداکثر ۲۰ نتیجه نمایش داده می‌شود. برای ادامهٔ
                جست‌وجوی تخصصی از صفحهٔ همان بخش استفاده کنید.
            </p>
            <div class="grid items-start gap-5 md:grid-cols-2">
                <section
                    v-for="(items, key) in groups"
                    :key="key"
                    class="rounded-2xl border bg-white p-5"
                >
                    <h2 class="font-bold text-slate-900">
                        {{ labels[key] ?? key }}
                    </h2>
                    <ul
                        v-if="items.length"
                        class="mt-4 divide-y divide-slate-100"
                    >
                        <li v-for="item in items" :key="item.id">
                            <Link
                                :href="item.url"
                                class="block break-words rounded-lg py-3 text-sm leading-7 text-indigo-700 hover:bg-indigo-50"
                                >{{ item.title }}</Link
                            >
                        </li>
                    </ul>
                    <p v-else class="mt-5 text-sm text-slate-500">
                        نتیجهٔ قابل مشاهده‌ای پیدا نشد.
                    </p>
                </section>
            </div></template
        ></PlanningLayout
    >
</template>
