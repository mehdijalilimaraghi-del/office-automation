<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
import { onMounted, onBeforeUnmount, ref, watch } from "vue";
import { PhoneIncoming, X } from "@lucide/vue";
import type { PageProps } from "@/types";
const page = usePage<PageProps>();
interface LiveCall {
    id: string;
    extension: string;
    number: string;
    state: string;
    customer: { id: number; name: string; url: string };
}
const calls = ref<LiveCall[]>([]),
    dismissed = ref<string[]>([]);
let timer: ReturnType<typeof setTimeout> | undefined;
let request: AbortController | undefined;
let stopped = false;
async function refresh() {
    if (stopped) return;
    if (!page.props.auth.abilities?.crm_live || document.hidden) {
        calls.value = [];
        timer = setTimeout(refresh, 8000);
        return;
    }
    request = new AbortController();
    const timeout = setTimeout(() => request?.abort(), 5000);
    try {
        const response = await fetch(route("intelligence.live-calls"), {
            headers: { Accept: "application/json" },
            credentials: "same-origin",
            signal: request.signal,
        });
        if (!response.ok) {
            calls.value = [];
        } else {
            const data = await response.json();
            calls.value = data.calls;
            dismissed.value = dismissed.value.filter((id) =>
                calls.value.some((c) => c.id === id),
            );
        }
    } catch {
        calls.value = [];
    } finally {
        clearTimeout(timeout);
        request = undefined;
        if (!stopped) timer = setTimeout(refresh, 8000);
    }
}
function dismiss(id: string) {
    dismissed.value.push(id);
}
watch(
    () => page.props.auth.abilities?.crm_live,
    () => {
        calls.value = [];
    },
);
onMounted(() => {
    void refresh();
});
onBeforeUnmount(() => {
    stopped = true;
    if (timer) clearTimeout(timer);
    request?.abort();
});
</script>
<template>
    <section
        v-if="calls.some((c) => !dismissed.includes(c.id))"
        aria-label="تماس‌های زندهٔ مشتری"
        aria-live="polite"
        class="fixed inset-x-4 top-20 z-50 mx-auto max-h-[45dvh] max-w-xl space-y-3 overflow-y-auto rounded-2xl border border-indigo-200 bg-white p-4 shadow-xl"
        dir="rtl"
    >
        <article
            v-for="call in calls.filter((c) => !dismissed.includes(c.id))"
            :key="call.id"
            class="flex items-start gap-3"
        >
            <PhoneIncoming class="mt-1 size-5 shrink-0 text-emerald-700" />
            <div class="min-w-0 flex-1">
                <p class="text-xs text-slate-500">
                    {{
                        call.state === "ringing"
                            ? "تماس ورودی مشتری"
                            : "مکالمهٔ مشتری"
                    }}
                    · داخلی {{ call.extension }}
                </p>
                <Link
                    :href="call.customer.url"
                    class="mt-2 inline-flex min-h-11 items-center break-words font-bold text-indigo-800"
                    >{{ call.customer.name }}</Link
                >
                <p class="text-sm text-slate-600">
                    <bdi dir="ltr">{{ call.number }}</bdi>
                </p>
                <p class="mt-2 text-xs text-slate-500">
                    برای مشاهدهٔ پرونده، نام مشتری را انتخاب کنید؛ اطلاعات فرم
                    فعلی خودکار تغییر نمی‌کند.
                </p>
            </div>
            <button
                type="button"
                class="rounded-xl p-3 text-slate-500 hover:bg-slate-50"
                aria-label="بستن اعلان تماس"
                @click="dismiss(call.id)"
            >
                <X class="size-4" />
            </button>
        </article>
    </section>
</template>
