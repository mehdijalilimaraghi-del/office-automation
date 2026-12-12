<script setup lang="ts">
import OperationsResources from "@/Components/OperationsResources.vue";
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import JalaliDatePicker from "@/Components/JalaliDatePicker.vue";
import { createRequestKey } from "@/Utils/requestKey";
import {
    assetStates,
    assetActions,
    operationsDate,
    type OperationsPage,
} from "@/types/operations";
const props = defineProps<{
    asset: {
        id: number;
        revision: number;
        code: string;
        name: string;
        state: string;
        serial_number: string | null;
        purchased_on: string | null;
        warranty_until: string | null;
        next_service_on: string | null;
        description: string | null;
        category: { name: string };
        assignee: { name: string } | null;
        department: { name: string } | null;
    };
    events: OperationsPage<{
        id: number;
        action: string;
        reason: string;
        created_at: string;
        actor: { name: string } | null;
    }>;
    canManage: boolean;
    canRetire: boolean;
    requests: Array<{
        id: number;
        title: string;
        kind: string;
        requester: string;
    }>;
}>();
const open = ref(false);
const confirm = ref(false);
const form = useForm({
    revision: props.asset.revision,
    request_key: createRequestKey(),
    action: "",
    request_id: null as number | null,
    next_service_on: null as string | null,
    reason: "",
});
const actions = computed(() =>
    props.asset.state === "available"
        ? [
              "assign",
              "maintenance_start",
              ...(props.canRetire ? ["retire"] : []),
          ]
        : props.asset.state === "assigned"
          ? ["return", "maintenance_start"]
          : props.asset.state === "maintenance"
            ? ["maintenance_complete"]
            : [],
);
const requests = computed(() =>
    props.requests.filter(
        (r) => r.kind === (form.action === "assign" ? "asset" : "maintenance"),
    ),
);
function begin(action: string) {
    form.reset();
    form.clearErrors();
    form.action = action;
    form.revision = props.asset.revision;
    form.request_key = createRequestKey();
    open.value = true;
    confirm.value = false;
}
function save() {
    form.revision = props.asset.revision;
    form.post(route("operations.assets.act", props.asset.id), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            confirm.value = false;
        },
    });
}
const date = (v: string | null) =>
    v
        ? new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "medium",
              timeZone: "UTC",
          }).format(new Date(v + "T12:00:00Z"))
        : "—";
</script>
<template>
    <OperationsLayout
        :title="asset.name"
        :subtitle="`${asset.code} · ${asset.category.name} · ${assetStates[asset.state]}`"
        ><template #actions
            ><Link
                :href="route('operations.assets.index')"
                class="rounded-xl border bg-white px-4 py-3 text-sm"
                >دارایی‌ها</Link
            ><Link
                v-if="canManage && asset.state !== 'retired'"
                :href="route('operations.assets.edit', asset.id)"
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                >ویرایش مشخصات</Link
            ></template
        >
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border bg-white p-6 lg:col-span-2">
                <h2 class="font-semibold">مشخصات و وضعیت نگهداری</h2>
                <dl class="mt-6 grid gap-5 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">تحویل‌گیرنده</dt>
                        <dd class="mt-2">
                            {{ asset.assignee?.name ?? "تحویل نشده" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">واحد</dt>
                        <dd class="mt-2">
                            {{ asset.department?.name ?? "—" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">شمارهٔ سریال</dt>
                        <dd class="mt-2">{{ asset.serial_number || "—" }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">خرید</dt>
                        <dd class="mt-2">{{ date(asset.purchased_on) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">پایان ضمانت</dt>
                        <dd class="mt-2">{{ date(asset.warranty_until) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">موعد سرویس بعدی</dt>
                        <dd class="mt-2">{{ date(asset.next_service_on) }}</dd>
                    </div>
                    <div v-if="asset.description" class="sm:col-span-2">
                        <dt class="text-slate-500">توضیحات</dt>
                        <dd
                            class="mt-2 whitespace-pre-wrap break-words leading-7"
                        >
                            {{ asset.description }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section
                v-if="canManage"
                class="space-y-3 rounded-2xl border bg-white p-5"
            >
                <h2 class="mb-4 font-semibold">گردش دارایی</h2>
                <button
                    v-for="action in actions"
                    :key="action"
                    class="w-full rounded-xl border px-4 py-3 text-sm"
                    :class="
                        action === 'retire'
                            ? 'text-rose-700'
                            : 'text-indigo-700'
                    "
                    @click="begin(action)"
                >
                    {{ assetActions[action] }}
                </button>
                <p
                    v-if="!actions.length"
                    class="text-sm leading-7 text-slate-500"
                >
                    دارایی از خدمت خارج شده و سابقهٔ آن حفظ می‌شود.
                </p>
            </section>
        </div>
        <form
            v-if="open && canManage"
            class="space-y-5 rounded-2xl border border-indigo-200 bg-white p-5"
            @submit.prevent="confirm ? save() : (confirm = true)"
        >
            <h2 class="font-semibold">{{ assetActions[form.action] }}</h2>
            <Errors :errors="form.errors" />
            <fieldset :disabled="form.processing || confirm" class="space-y-5">
                <label
                    v-if="['assign', 'maintenance_start'].includes(form.action)"
                    class="block text-sm"
                    >{{
                        form.action === "assign"
                            ? "درخواست تخصیص تأییدشده"
                            : "درخواست تعمیر (اختیاری)"
                    }}<select
                        v-model="form.request_id"
                        :required="form.action === 'assign'"
                        class="mt-2 w-full"
                    >
                        <option :value="null">انتخاب درخواست</option>
                        <option
                            v-for="request in requests"
                            :key="request.id"
                            :value="request.id"
                        >
                            {{ request.title }} · {{ request.requester }}
                        </option>
                    </select></label
                ><label
                    v-if="form.action === 'maintenance_complete'"
                    class="block text-sm"
                    >موعد سرویس بعدی<JalaliDatePicker
                        v-model="form.next_service_on"
                        class="mt-2 block" /></label
                ><label class="block text-sm"
                    >شرح و دلیل اقدام<textarea
                        v-model="form.reason"
                        required
                        rows="4"
                        maxlength="2000"
                        class="mt-2 w-full"
                    />
                </label>
            </fieldset>
            <p
                v-if="confirm"
                role="alert"
                class="rounded-xl bg-amber-50 p-4 text-sm leading-7 text-amber-900"
            >
                {{ assetActions[form.action] }} ثبت می‌شود و وضعیت دارایی تغییر
                می‌کند. سابقهٔ این اقدام باقی می‌ماند.
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
                >
                    {{
                        form.processing
                            ? "در حال ثبت…"
                            : confirm
                              ? "تأیید و ثبت"
                              : "بررسی اقدام"
                    }}</button
                ><button
                    v-if="confirm"
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="confirm = false"
                >
                    ویرایش</button
                ><button
                    type="button"
                    class="rounded-xl border px-5 py-3 text-sm"
                    @click="open = false"
                >
                    انصراف
                </button>
            </div>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">تاریخچهٔ تحویل و نگهداری</h2>
            <p
                v-if="!events.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                گردشی برای این دارایی ثبت نشده است.
            </p>
            <article
                v-for="event in events.data"
                :key="event.id"
                class="mt-5 border-r-2 border-indigo-100 pr-4"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="text-sm font-semibold">
                        {{ assetActions[event.action] }}
                    </h3>
                    <time class="text-xs text-slate-500">{{
                        operationsDate(event.created_at)
                    }}</time>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    {{ event.actor?.name }}
                </p>
                <p class="mt-3 whitespace-pre-wrap text-sm leading-7">
                    {{ event.reason }}
                </p>
            </article>
            <Pagination :data="events" />
        </section>
        <OperationsResources
            kind="asset"
            :target-id="asset.id"
            :can-manage="canManage"
    /></OperationsLayout>
</template>
