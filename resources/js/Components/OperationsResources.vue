<script setup lang="ts">
import { onMounted, ref } from "vue";
import axios from "axios";
import { Link, router } from "@inertiajs/vue3";
import Errors from "@/Components/SalesErrors.vue";
const props = defineProps<{
    kind: "procurement" | "asset";
    targetId: number;
    canManage: boolean;
}>();
const revision = ref(0);
const documents = ref<Array<{ id: number; title: string }>>([]);
const tasks = ref<Array<{ id: number; title: string; url: string }>>([]);
const candidates = ref<Array<{ id: number; title: string }>>([]);
const loading = ref(false);
const busy = ref(false);
const error = ref("");
const success = ref("");
const errors = ref<Record<string, string>>({});
const title = ref("");
const file = ref<File | null>(null);
const picker = ref<HTMLInputElement | null>(null);
const query = ref("");
const selected = ref<number | null>(null);
const args = () => [props.kind, props.targetId];
async function load() {
    loading.value = true;
    try {
        const response = await axios.get(
            route("operations.resources.index", args()),
        );
        revision.value = response.data.revision;
        documents.value = response.data.documents;
        tasks.value = response.data.tasks;
    } catch {
        error.value = "دریافت مدارک و پیگیری‌ها ممکن نشد.";
    } finally {
        loading.value = false;
    }
}
function failure(e: unknown) {
    if (axios.isAxiosError(e) && e.response?.status === 422)
        errors.value = Object.fromEntries(
            Object.entries(e.response.data.errors ?? {}).map(([k, v]) => [
                k,
                Array.isArray(v) ? String(v[0]) : String(v),
            ]),
        );
    else
        error.value =
            "ثبت تأیید نشد؛ ممکن است پرونده تغییر کرده باشد. اطلاعات را تازه‌سازی و دوباره تلاش کنید.";
}
async function upload() {
    if (!file.value || busy.value) return;
    busy.value = true;
    error.value = "";
    success.value = "";
    errors.value = {};
    const data = new FormData();
    data.append("revision", String(revision.value));
    data.append("title", title.value);
    data.append("file", file.value);
    try {
        await axios.post(route("operations.resources.documents", args()), data);
        title.value = "";
        file.value = null;
        if (picker.value) picker.value.value = "";
        success.value = "مدرک خصوصی ثبت شد.";
        await load();
        router.reload({
            only: [props.kind === "asset" ? "asset" : "record"],
        });
    } catch (e) {
        failure(e);
    } finally {
        busy.value = false;
    }
}
async function search() {
    if (query.value.trim().length < 2) return;
    error.value = "";
    try {
        const response = await axios.get(
            route("operations.resources.search", args()),
            { params: { q: query.value } },
        );
        candidates.value = response.data.tasks;
    } catch (e) {
        failure(e);
    }
}
async function link() {
    if (!selected.value || busy.value) return;
    busy.value = true;
    error.value = "";
    success.value = "";
    errors.value = {};
    try {
        await axios.post(route("operations.resources.link", args()), {
            revision: revision.value,
            task_id: selected.value,
        });
        success.value = "دستورکار به پرونده پیوند داده شد.";
        selected.value = null;
        candidates.value = [];
        await load();
        router.reload({
            only: [props.kind === "asset" ? "asset" : "record"],
        });
    } catch (e) {
        failure(e);
    } finally {
        busy.value = false;
    }
}
function selectFile(e: Event) {
    file.value = (e.target as HTMLInputElement).files?.[0] ?? null;
}
onMounted(load);
</script>
<template>
    <section class="space-y-5 rounded-2xl border bg-white p-5">
        <div class="flex flex-wrap justify-between gap-3">
            <h2 class="font-semibold">مدارک و پیگیری‌های مرتبط</h2>
            <button
                type="button"
                :disabled="loading"
                class="rounded-xl border px-3 py-2 text-xs"
                @click="load"
            >
                {{ loading ? "در حال دریافت…" : "تازه‌سازی" }}
            </button>
        </div>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl bg-rose-50 p-4 text-sm leading-7 text-rose-800"
        >
            {{ error }}
        </p>
        <p
            v-if="success"
            role="status"
            class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800"
        >
            {{ success }}
        </p>
        <Errors :errors="errors" />
        <div class="grid gap-6 lg:grid-cols-2">
            <div>
                <h3 class="text-sm font-semibold">مدارک خصوصی پرونده</h3>
                <p
                    v-if="!documents.length && !loading"
                    class="mt-4 text-sm text-slate-500"
                >
                    مدرکی ثبت نشده است.
                </p>
                <a
                    v-for="document in documents"
                    :key="document.id"
                    :href="route('documents.download', document.id)"
                    class="mt-3 block rounded-xl border p-4 text-sm text-indigo-700"
                    >{{ document.title }}</a
                >
                <form
                    v-if="canManage"
                    class="mt-5 space-y-4 rounded-xl bg-slate-50 p-4"
                    @submit.prevent="upload"
                >
                    <label class="block text-sm"
                        >عنوان مدرک<input
                            v-model="title"
                            required
                            maxlength="255"
                            class="mt-2 w-full" /></label
                    ><label class="block text-sm"
                        >فایل (حداکثر ۱۰ مگابایت)<input
                            ref="picker"
                            type="file"
                            required
                            accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.txt"
                            class="mt-2 block max-w-full"
                            @change="selectFile"
                    /></label>
                    <p class="text-xs leading-7 text-slate-500">
                        دسترسی فایل از همین پرونده پیروی می‌کند.
                    </p>
                    <button
                        :disabled="busy || !revision"
                        class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                    >
                        افزودن مدرک
                    </button>
                </form>
            </div>
            <div>
                <h3 class="text-sm font-semibold">دستورکارهای مرتبط</h3>
                <p
                    v-if="!tasks.length && !loading"
                    class="mt-4 text-sm text-slate-500"
                >
                    دستورکار قابل مشاهده‌ای پیوند داده نشده است.
                </p>
                <Link
                    v-for="task in tasks"
                    :key="task.id"
                    :href="task.url"
                    class="mt-3 block rounded-xl border p-4 text-sm text-indigo-700"
                    >{{ task.title }}</Link
                >
                <div
                    v-if="canManage"
                    class="mt-5 space-y-4 rounded-xl bg-slate-50 p-4"
                >
                    <form class="flex flex-wrap gap-3" @submit.prevent="search">
                        <label class="min-w-0 flex-1 text-sm"
                            >یافتن دستورکار قابل مدیریت<input
                                v-model="query"
                                type="search"
                                minlength="2"
                                maxlength="100"
                                required
                                class="mt-2 w-full" /></label
                        ><button
                            class="self-end rounded-xl border bg-white px-4 py-3 text-sm"
                        >
                            جست‌وجو
                        </button>
                    </form>
                    <form
                        v-if="candidates.length"
                        class="space-y-4"
                        @submit.prevent="link"
                    >
                        <label class="block text-sm"
                            >دستورکار<select
                                v-model="selected"
                                required
                                class="mt-2 w-full"
                            >
                                <option :value="null" disabled>
                                    انتخاب کنید
                                </option>
                                <option
                                    v-for="task in candidates"
                                    :key="task.id"
                                    :value="task.id"
                                >
                                    {{ task.title }}
                                </option>
                            </select></label
                        ><button
                            :disabled="busy || !revision"
                            class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                        >
                            ثبت پیوند
                        </button>
                    </form>
                    <p class="text-xs leading-7 text-slate-500">
                        فقط دستورکارهایی که اجازهٔ مشاهده و ویرایش آن‌ها را
                        دارید قابل پیوند هستند. این پیوند دسترسی جدیدی ایجاد
                        نمی‌کند.
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
