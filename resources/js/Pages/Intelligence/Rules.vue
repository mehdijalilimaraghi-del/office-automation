<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, useForm, router } from "@inertiajs/vue3";
import axios from "axios";
import IntelligenceLayout from "@/Components/IntelligenceLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { useSalesDraftGuard } from "@/Utils/useSalesDraftGuard";
import {
    sourceLabels,
    eventLabels,
    recipientLabels,
    runStatuses,
    errorLabels,
    intelligenceDate,
    type SourceOption,
} from "@/types/intelligence";
import type { OperationsPage } from "@/types/operations";
type Config = {
    recipient?: string;
    template_task_id?: number | null;
    provider_id?: number | null;
};
type Rule = {
    id: number;
    revision: number;
    name: string;
    event_name: string;
    source_type: string;
    action: string;
    department_id: number | null;
    is_active: boolean;
    configuration: Config;
    template_name: string | null;
};
type Run = {
    id: number;
    rule_id: number;
    rule_revision: number;
    status: string;
    attempts: number;
    error_code: string | null;
    next_at: string;
    finished_at: string | null;
    created_at: string;
    source_title?: string;
    source_url?: string | null;
    event_name?: string;
    output_url?: string | null;
};
const props = defineProps<{
    rules: Rule[];
    runs: OperationsPage<Run>;
    events: Record<string, string | null>;
    sources: SourceOption[];
    departments: Array<{ id: number; name: string }>;
    filters: { rule_id?: number; status?: string };
    canManage: boolean;
    canIntegrate: boolean;
    providers?: Array<{ id: number; name: string }>;
}>();
const filters = ref({
    rule_id: props.filters.rule_id ?? "",
    status: props.filters.status ?? "all",
});
const editing = ref(false);
const selected = ref<number | null>(null);
const templates = ref<Array<{ id: number; title: string }>>([]);
const templateQuery = ref("");
const lookupError = ref("");
const form = useForm({
    revision: 1,
    name: "",
    event_name: "task.completed",
    source_type: "task",
    action: "notify",
    department_id: null as number | null,
    is_active: false,
    configuration: { recipient: "owner" } as Config,
});
const previousAction = ref("notify");
const actionDrafts: Record<string, Config> = {};
const actions: Record<string, string> = {
    notify: "ارسال اعلان در سامانه",
    create_task: "ایجاد دستورکار بعدی از الگو",
    integration: "ارسال رویداد به اتصال خارجی",
};
const retry = useForm({});
useSalesDraftGuard(() => editing.value && form.isDirty && !form.processing);
function edit(rule: Rule | null) {
    selected.value = rule?.id ?? null;
    form.defaults({
        revision: rule?.revision ?? 1,
        name: rule?.name ?? "",
        event_name: rule?.event_name ?? "task.completed",
        source_type: rule?.source_type ?? "task",
        action: rule?.action ?? "notify",
        department_id: rule?.department_id ?? null,
        is_active: rule?.is_active ?? false,
        configuration: { ...(rule?.configuration ?? { recipient: "owner" }) },
    });
    form.reset();
    form.clearErrors();
    previousAction.value = form.action;
    for (const key of Object.keys(actionDrafts)) delete actionDrafts[key];
    templates.value =
        rule?.configuration.template_task_id && rule.template_name
            ? [
                  {
                      id: rule.configuration.template_task_id,
                      title: rule.template_name,
                  },
              ]
            : [];
    templateQuery.value = "";
    lookupError.value = "";
    editing.value = true;
}
function changeEvent() {
    const type = props.events[form.event_name];
    if (type) form.source_type = type;
}
function changeAction() {
    actionDrafts[previousAction.value] = { ...form.configuration };
    form.configuration =
        actionDrafts[form.action] ??
        (form.action === "notify"
            ? { recipient: "owner" }
            : form.action === "create_task"
              ? { template_task_id: null }
              : { provider_id: null });
    previousAction.value = form.action;
}
async function findTemplate() {
    if (templateQuery.value.trim().length < 2) return;
    lookupError.value = "";
    try {
        const response = await axios.get(route("intelligence.templates"), {
            params: { q: templateQuery.value },
        });
        templates.value = response.data.templates;
        if (!templates.value.length)
            lookupError.value =
                "الگوی فعال و قابل استفاده‌ای با این عنوان پیدا نشد.";
    } catch {
        lookupError.value =
            "دریافت الگوها ممکن نشد؛ دسترسی و اتصال را بررسی کنید.";
    }
}
function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
            form.defaults();
        },
    };
    if (selected.value)
        form.put(route("intelligence.rules.update", selected.value), options);
    else form.post(route("intelligence.rules.store"), options);
}
const ruleName = (id: number) =>
    props.rules.find((rule) => rule.id === id)?.name ?? "قاعده";
const canRetry = (run: Run) =>
    props.canManage &&
    ["failed", "retry"].includes(run.status) &&
    run.attempts < 10 &&
    props.rules.some(
        (rule) =>
            rule.id === run.rule_id &&
            rule.is_active &&
            rule.revision === run.rule_revision,
    );
const providers = computed(() => props.providers ?? []);
</script>
<template>
    <IntelligenceLayout
        title="قواعد خودکارسازی"
        subtitle="برای یک رویداد مشخص، اقدام بعدی تعریف کنید. هر اجرا سابقه دارد و مجوزهای مسئول قاعده هنگام اجرا دوباره بررسی می‌شوند."
        ><template #actions
            ><button
                v-if="canManage"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="edit(null)"
            >
                قاعدهٔ جدید
            </button></template
        >
        <form
            v-if="editing && canManage"
            class="space-y-6 rounded-2xl border bg-white p-5 sm:p-6"
            @submit.prevent="save"
        >
            <h2 class="font-semibold">
                {{ selected ? "ویرایش قاعده" : "قاعدهٔ جدید" }}
            </h2>
            <Errors :errors="form.errors" /><label class="block text-sm"
                >نام قاعده<input
                    v-model="form.name"
                    required
                    maxlength="150"
                    placeholder="مثلاً پیگیری بعد از ثبت نامهٔ وارده"
                    class="mt-2 w-full"
            /></label>
            <fieldset class="grid gap-5 rounded-xl border p-4 sm:grid-cols-2">
                <legend class="px-2 text-sm font-semibold">
                    وقتی چه اتفاقی افتاد؟
                </legend>
                <label class="text-sm"
                    >رویداد<select
                        v-model="form.event_name"
                        class="mt-2 w-full"
                        @change="changeEvent"
                    >
                        <option
                            v-for="(type, event) in events"
                            :key="event"
                            :value="event"
                        >
                            {{ eventLabels[event] }}
                        </option>
                    </select></label
                ><label
                    v-if="form.event_name === 'sla.exceeded'"
                    class="text-sm"
                    >نوع کار دارای تأخیر<select
                        v-model="form.source_type"
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="source in sources"
                            :key="source.type"
                            :value="source.type"
                        >
                            {{ source.label }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >واحد مشمول<select
                        v-model="form.department_id"
                        class="mt-2 w-full"
                    >
                        <option :value="null">
                            همهٔ مواردی که اجازهٔ مشاهده دارم
                        </option>
                        <option
                            v-for="unit in departments"
                            :key="unit.id"
                            :value="unit.id"
                        >
                            {{ unit.name }}
                        </option>
                    </select></label
                >
            </fieldset>
            <fieldset class="space-y-5 rounded-xl border p-4">
                <legend class="px-2 text-sm font-semibold">
                    چه اقدامی انجام شود؟
                </legend>
                <label class="block text-sm"
                    >اقدام<select
                        v-model="form.action"
                        class="mt-2 w-full"
                        @change="changeAction"
                    >
                        <option value="notify">ارسال اعلان در سامانه</option>
                        <option value="create_task">
                            ایجاد دستورکار بعدی از الگو
                        </option>
                        <option
                            v-if="canIntegrate && providers.length"
                            value="integration"
                        >
                            ارسال رویداد به اتصال خارجی
                        </option>
                    </select></label
                ><label v-if="form.action === 'notify'" class="block text-sm"
                    >مخاطب اعلان<select
                        v-model="form.configuration.recipient"
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="(label, key) in recipientLabels"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
                <div v-if="form.action === 'create_task'" class="space-y-4">
                    <div class="flex flex-wrap gap-3">
                        <label class="min-w-0 flex-1 text-sm"
                            >عنوان دستورکار الگو<input
                                v-model="templateQuery"
                                type="search"
                                minlength="2"
                                maxlength="100"
                                class="mt-2 w-full" /></label
                        ><button
                            type="button"
                            :disabled="templateQuery.trim().length < 2"
                            class="self-end rounded-xl border px-4 py-3 text-sm"
                            @click="findTemplate"
                        >
                            یافتن الگو
                        </button>
                    </div>
                    <p
                        v-if="lookupError"
                        role="status"
                        class="text-sm leading-7 text-amber-900"
                    >
                        {{ lookupError }}
                    </p>
                    <label class="block text-sm"
                        >الگوی انتخابی<select
                            v-model="form.configuration.template_task_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option :value="null" disabled>
                                انتخاب دستورکار فعال
                            </option>
                            <option
                                v-for="template in templates"
                                :key="template.id"
                                :value="template.id"
                            >
                                {{ template.title }}
                            </option>
                        </select></label
                    >
                    <p class="text-xs leading-7 text-slate-500">
                        عنوان، شرح، واحد، مسئول و فیلدهای الگو در زمان ذخیرهٔ
                        قاعده ثبت می‌شوند. هنگام اجرا، دسترسی ایجاد در پروژه،
                        فعال‌بودن الگو و مسئول دوباره بررسی می‌شود. برای
                        به‌روزرسانی نسخهٔ الگو، قاعده را دوباره ذخیره کنید.
                    </p>
                </div>
                <label
                    v-if="form.action === 'integration'"
                    class="block text-sm"
                    >اتصال فعال<select
                        v-model="form.configuration.provider_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option :value="null" disabled>انتخاب اتصال</option>
                        <option
                            v-for="provider in providers"
                            :key="provider.id"
                            :value="provider.id"
                        >
                            {{ provider.name }}
                        </option>
                    </select></label
                >
            </fieldset>
            <p
                class="rounded-xl bg-indigo-50 p-4 text-sm leading-8 text-indigo-900"
            >
                هنگام «{{ eventLabels[form.event_name] }}» در
                {{ sourceLabels[form.source_type] }}، «{{
                    actions[form.action]
                }}» انجام می‌شود. قواعد تازه یا ویرایش‌شده فقط رویدادهای بعدی را
                پوشش می‌دهند و کارهای گذشته را دوباره اجرا نمی‌کنند.
            </p>
            <label class="flex items-center gap-3 text-sm"
                ><input
                    v-model="form.is_active"
                    type="checkbox"
                    class="rounded"
                />قاعده فعال باشد</label
            >
            <div class="flex gap-3">
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{
                        form.processing ? "در حال ذخیره…" : "ذخیرهٔ قاعده"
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
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">قواعد من</h2>
            <p
                v-if="!rules.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                قاعده‌ای تعریف نشده است. نخست یک قاعده بسازید و پس از بررسی فعال
                کنید.
            </p>
            <article
                v-for="rule in rules"
                :key="rule.id"
                class="mt-5 rounded-xl border p-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="font-semibold">{{ rule.name }}</h3>
                    <span
                        class="rounded-full px-3 py-1 text-xs"
                        :class="
                            rule.is_active
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-slate-100 text-slate-600'
                        "
                        >{{ rule.is_active ? "فعال" : "غیرفعال" }}</span
                    >
                </div>
                <p class="mt-3 text-sm leading-7 text-slate-500">
                    {{ eventLabels[rule.event_name] }} ←
                    {{ actions[rule.action] }}
                </p>
                <p
                    v-if="rule.template_name"
                    class="mt-2 text-xs text-slate-500"
                >
                    الگو: {{ rule.template_name }}
                </p>
                <button
                    v-if="canManage"
                    class="mt-4 rounded-xl border px-4 py-2 text-sm"
                    @click="edit(rule)"
                >
                    ویرایش قاعده
                </button>
            </article>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">سابقهٔ اجرای قواعد</h2>
            <form
                class="mt-5 grid gap-4 sm:grid-cols-3"
                @submit.prevent="
                    router.get(route('intelligence.rules'), filters, {
                        preserveState: true,
                        replace: true,
                    })
                "
            >
                <label class="text-sm"
                    >قاعده<select v-model="filters.rule_id" class="mt-2 w-full">
                        <option value="">همهٔ قواعد من</option>
                        <option
                            v-for="rule in rules"
                            :key="rule.id"
                            :value="rule.id"
                        >
                            {{ rule.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >نتیجهٔ اجرا<select
                        v-model="filters.status"
                        class="mt-2 w-full"
                    >
                        <option value="all">همهٔ نتیجه‌ها</option>
                        <option
                            v-for="(label, key) in runStatuses"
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
            <Errors class="mt-4" :errors="retry.errors" />
            <p
                v-if="!runs.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                اجرایی ثبت نشده است. رسیدن رویداد جدید و اجرای زمان‌بند لازم
                است.
            </p>
            <article
                v-for="run in runs.data"
                :key="run.id"
                class="mt-4 rounded-xl border p-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="text-sm font-semibold">
                        {{ ruleName(run.rule_id) }} · اجرای
                        {{ run.id.toLocaleString("fa-IR") }}
                    </h3>
                    <span
                        class="rounded-full bg-slate-50 px-3 py-1 text-xs text-slate-600"
                        >{{ runStatuses[run.status] }}</span
                    >
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    ثبت: {{ intelligenceDate(run.created_at) }} · تعداد تلاش:
                    {{ run.attempts.toLocaleString("fa-IR") }}
                </p>
                <Link
                    v-if="run.source_url"
                    :href="run.source_url"
                    class="mt-3 block text-sm text-indigo-700"
                    >{{ run.source_title }}</Link
                >
                <p
                    v-if="run.error_code"
                    class="mt-3 text-xs leading-7 text-amber-900"
                >
                    {{
                        errorLabels[run.error_code] ??
                        "اجرای این قاعده نیازمند بررسی تنظیمات است."
                    }}
                </p>
                <p
                    v-if="run.status === 'retry'"
                    class="mt-2 text-xs text-slate-500"
                >
                    تلاش بعدی: {{ intelligenceDate(run.next_at) }}
                </p>
                <Link
                    v-if="run.output_url"
                    :href="run.output_url"
                    class="mt-3 inline-block rounded-xl border px-3 py-2 text-xs text-indigo-700"
                    >مشاهدهٔ نتیجه</Link
                ><button
                    v-if="canRetry(run)"
                    :disabled="retry.processing"
                    class="mt-3 rounded-xl border px-3 py-2 text-xs text-indigo-700"
                    @click="
                        retry.post(route('intelligence.runs.retry', run.id), {
                            preserveScroll: true,
                        })
                    "
                >
                    درخواست تلاش مجدد
                </button>
            </article>
            <Pagination :data="runs" /></section
    ></IntelligenceLayout>
</template>
