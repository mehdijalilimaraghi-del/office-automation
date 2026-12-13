<script setup lang="ts">
import IntelligenceLayout from "@/Components/IntelligenceLayout.vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
interface Provider {
    id: number;
    name: string;
    driver: string;
    revision: number;
    configuration: {
        email_account_id?: number;
        email_to?: string[];
        email_subject?: string;
        email_body?: string;
        disk?: string;
        endpoint: string;
        allow_lan: boolean;
        recipient?: string;
        recipient_field?: string;
        message_field?: string;
        message?: string;
    };
    is_active: boolean;
    supports_idempotency: boolean;
    has_secret: boolean;
}
defineProps<{
    storageDisks: string[];
    emailAccounts: Array<{ id: number; address: string }>;
    crmEnabled: boolean;
    providers: Provider[];
    jobs: {
        links: Array<{ url: string | null; label: string; active: boolean }>;
        data: Array<{
            id: number;
            provider_id: number;
            status: string;
            attempts: number;
            error_code: string | null;
        }>;
    };
}>();
const emailRecipients = ref("");
const editing = ref<number | null>(null);
const form = useForm({
    email_account_id: 0,
    email_to: [] as string[],
    email_subject: "پیگیری رویداد سازمانی",
    email_body: "یک رویداد نیازمند پیگیری شماست؛ وارد اتوماسیون شوید.",
    disk: "local",
    driver: "webhook",
    recipient: "",
    recipient_field: "to",
    message_field: "text",
    message: "یک رویداد سازمانی نیازمند پیگیری شماست.",
    name: "",
    revision: 1,
    endpoint: "",
    allow_lan: false,
    supports_idempotency: false,
    is_active: false,
    bearer_token: "",
    clear_secret: false,
});
function edit(row?: Provider) {
    editing.value = row?.id ?? null;
    emailRecipients.value = row?.configuration.email_to?.join(", ") ?? "";
    form.clearErrors();
    form.defaults({
        disk: row?.configuration.disk ?? "local",
        driver: row?.driver ?? "webhook",
        recipient: row?.configuration.recipient ?? "",
        recipient_field: row?.configuration.recipient_field ?? "to",
        message_field: row?.configuration.message_field ?? "text",
        message:
            row?.configuration.message ??
            "یک رویداد سازمانی نیازمند پیگیری شماست.",
        email_account_id: row?.configuration.email_account_id ?? 0,
        email_to: row?.configuration.email_to ?? [],
        email_subject:
            row?.configuration.email_subject ?? "پیگیری رویداد سازمانی",
        email_body:
            row?.configuration.email_body ??
            "یک رویداد نیازمند پیگیری شماست؛ وارد اتوماسیون شوید.",
        name: row?.name ?? "",
        revision: row?.revision ?? 1,
        endpoint: row?.configuration.endpoint ?? "",
        allow_lan: row?.configuration.allow_lan ?? false,
        supports_idempotency: row?.supports_idempotency ?? false,
        is_active: row?.is_active ?? false,
        bearer_token: "",
        clear_secret: false,
    });
    form.reset();
}
function save() {
    form.email_to = emailRecipients.value.split(/[,\s]+/).filter(Boolean);
    const options = { preserveScroll: true, onSuccess: () => edit() };
    if (editing.value)
        form.put(
            route("intelligence.integrations.update", editing.value),
            options,
        );
    else form.post(route("intelligence.integrations.store"), options);
}
const states: Record<string, string> = {
    queued: "در صف",
    delivering: "در حال ارسال",
    confirmed: "تأیید دریافت",
    unknown: "نیازمند بررسی دریافت",
    retry: "در انتظار تلاش مجدد",
    failed: "رد شده",
    cancelled: "لغو شده",
};
</script>
<template>
    <IntelligenceLayout
        title="اتصال‌های بیرونی"
        subtitle="رویدادهای مجاز سازمان را به مقصد HTTPS مورد تأیید خودتان ارسال کنید. رمز اتصال در خروجی یا گزارش نمایش داده نمی‌شود."
        ><section class="rounded-2xl border bg-white p-6">
            <h2 class="font-bold">اتصال سوابق تماس به پروندهٔ مشتری</h2>
            <p class="my-3 text-sm leading-7 text-slate-500">
                در صورت تطبیق یکتای شماره، لینک پروندهٔ مشتری کنار تماس نمایش
                داده می‌شود. مشاهدهٔ آن به دسترسی هم‌زمان تلفن و فروش نیاز دارد.
                تماس و پاسخ‌گویی مستقل از این گزینه کار می‌کنند.
            </p>
            <button
                class="min-h-11 rounded-xl border px-4 text-indigo-700"
                @click="
                    router.post(
                        route('intelligence.crm'),
                        { enabled: !crmEnabled },
                        { preserveScroll: true },
                    )
                "
            >
                {{ crmEnabled ? "غیرفعال‌کردن اتصال" : "فعال‌کردن اتصال" }}
            </button>
        </section>
        <div class="grid gap-6 lg:grid-cols-2">
            <form
                class="space-y-5 rounded-2xl border bg-white p-6"
                @submit.prevent="save"
            >
                <div class="flex justify-between">
                    <h2 class="font-bold">
                        {{ editing ? "ویرایش اتصال" : "اتصال جدید" }}
                    </h2>
                    <button v-if="editing" type="button" @click="edit()">
                        انصراف از ویرایش
                    </button>
                </div>
                <label class="block"
                    >نوع اتصال<select v-model="form.driver" class="mt-2 w-full">
                        <option value="email">ارسال ایمیل از حساب واحد</option>
                        <option value="storage">ذخیرهٔ خصوصی رویداد</option>
                        <option value="webhook">
                            ارسال رویداد به API خارجی
                        </option>
                        <option value="sms">
                            درگاه پیامک با JSON و توکن دسترسی
                        </option>
                    </select></label
                >
                <div
                    v-if="form.driver === 'email'"
                    class="space-y-4 rounded-xl bg-slate-50 p-4"
                >
                    <label class="block"
                        >حساب مجاز واحد<select
                            v-model.number="form.email_account_id"
                            required
                            class="mt-2 w-full"
                        >
                            <option :value="0" disabled>انتخاب حساب</option>
                            <option
                                v-for="account in emailAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.address }}
                            </option>
                        </select></label
                    ><label class="block"
                        >گیرندگان، جداشده با کاما<input
                            v-model="emailRecipients"
                            required
                            dir="ltr"
                            class="mt-2 w-full" /></label
                    ><label class="block"
                        >موضوع<input
                            v-model="form.email_subject"
                            required
                            class="mt-2 w-full" /></label
                    ><label class="block"
                        >متن پیام<textarea
                            v-model="form.email_body"
                            required
                            maxlength="4000"
                            class="mt-2 w-full"
                        />
                    </label>
                    <p class="text-sm leading-7">
                        مجوز صندوق واحد هنگام ارسال دوباره بررسی می‌شود. ارسال
                        نامشخص SMTP خودکار تکرار نمی‌شود.
                    </p>
                </div>
                <div
                    v-if="form.driver === 'sms'"
                    class="space-y-4 rounded-xl bg-slate-50 p-4"
                >
                    <p class="text-sm leading-7">
                        پیام ثابت برای گیرندهٔ تعیین‌شده ارسال می‌شود. نام
                        فیلدهای JSON را مطابق مستندات سرویس پیامکی وارد کنید.
                        پذیرش درخواست توسط درگاه، تأیید تحویل پیام به گوشی نیست.
                    </p>
                    <label class="block"
                        >شماره یا گیرنده<input
                            v-model="form.recipient"
                            required
                            dir="ltr"
                            class="mt-2 w-full" /></label
                    ><label class="block"
                        >نام فیلد گیرنده<input
                            v-model="form.recipient_field"
                            required
                            dir="ltr"
                            class="mt-2 w-full" /></label
                    ><label class="block"
                        >نام فیلد متن<input
                            v-model="form.message_field"
                            required
                            dir="ltr"
                            class="mt-2 w-full" /></label
                    ><label class="block"
                        >متن پیام<textarea
                            v-model="form.message"
                            required
                            maxlength="1000"
                            class="mt-2 w-full"
                        />
                    </label>
                </div>
                <label class="block"
                    >نام اتصال<input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label
                    v-if="form.driver !== 'storage' && form.driver !== 'email'"
                    class="block"
                    >نشانی دریافت رویداد<input
                        v-model="form.endpoint"
                        required
                        type="url"
                        dir="ltr"
                        placeholder="https://service.example/events"
                        class="mt-2 w-full" /></label
                ><label v-if="form.driver === 'storage'" class="block"
                    >فضای ذخیره‌سازی خصوصی<select
                        v-model="form.disk"
                        class="mt-2 w-full"
                    >
                        <option
                            v-for="disk in storageDisks"
                            :key="disk"
                            :value="disk"
                        >
                            {{ disk }}
                        </option></select
                    ><span class="text-xs text-slate-500"
                        >رویداد با شناسهٔ یکتا به صورت JSON ذخیره و صحت محتوا
                        بررسی می‌شود؛ اصل فایل‌های مدارک تغییری نمی‌کند.</span
                    ></label
                ><label class="block"
                    >توکن دسترسی<input
                        v-model="form.bearer_token"
                        type="password"
                        autocomplete="new-password"
                        dir="ltr"
                        class="mt-2 w-full"
                    /><span class="text-xs text-slate-500"
                        >در ویرایش، خالی بگذارید تا رمز قبلی حفظ شود.</span
                    ></label
                ><label class="flex gap-2"
                    ><input v-model="form.clear_secret" type="checkbox" />حذف
                    توکن ذخیره‌شده</label
                ><label class="flex gap-2"
                    ><input v-model="form.allow_lan" type="checkbox" />مقصد در
                    شبکهٔ داخلی مورد تأیید است</label
                ><label class="flex gap-2"
                    ><input
                        v-model="form.supports_idempotency"
                        type="checkbox"
                    />سرویس مقصد از Idempotency-Key پشتیبانی می‌کند</label
                >
                <p class="rounded-xl bg-amber-50 p-4 text-sm leading-7">
                    بدون پشتیبانی مقصد از شناسهٔ یکتای ارسال، نتیجهٔ نامشخص
                    دوباره ارسال نمی‌شود تا رویداد تکراری ایجاد نشود. اعتبار
                    گواهی HTTPS در همهٔ حالت‌ها بررسی می‌شود.
                </p>
                <label class="flex gap-2"
                    ><input v-model="form.is_active" type="checkbox" />اتصال
                    فعال باشد</label
                >
                <div
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="text-sm text-red-700"
                >
                    <p v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </p>
                </div>
                <button
                    :disabled="form.processing"
                    class="rounded-xl bg-indigo-600 px-5 py-3 text-white"
                >
                    {{ form.processing ? "در حال ذخیره…" : "ذخیرهٔ اتصال" }}
                </button>
            </form>
            <section class="space-y-4">
                <h2 class="font-bold">اتصال‌های تعریف‌شده</h2>
                <p
                    v-if="!providers.length"
                    class="rounded-2xl border bg-white p-6 text-slate-500"
                >
                    هنوز اتصالی تعریف نشده است. ابتدا مقصد را ثبت و سپس در قواعد
                    خودکارسازی انتخاب کنید.
                </p>
                <article
                    v-for="row in providers"
                    :key="row.id"
                    class="rounded-2xl border bg-white p-5"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-bold">{{ row.name }}</h3>
                        <span class="text-sm">{{
                            row.is_active ? "فعال" : "غیرفعال"
                        }}</span>
                    </div>
                    <p dir="ltr" class="my-3 break-all text-sm text-slate-500">
                        {{ row.configuration.endpoint }}
                    </p>
                    <p class="mb-3 text-xs">
                        {{
                            row.has_secret
                                ? "توکن ذخیره شده است"
                                : "بدون توکن دسترسی"
                        }}
                    </p>
                    <button class="text-indigo-700" @click="edit(row)">
                        ویرایش تنظیمات
                    </button>
                </article>
            </section>
        </div>
        <section class="rounded-2xl border bg-white p-6">
            <h2 class="mb-4 font-bold">آخرین ارسال‌ها</h2>
            <p v-if="!jobs.data.length" class="text-slate-500">
                ارسالی ثبت نشده است.
            </p>
            <ul class="divide-y">
                <li
                    v-for="job in jobs.data"
                    :key="job.id"
                    class="flex flex-wrap justify-between gap-3 py-4"
                >
                    <span
                        >ارسال {{ job.id }} ·
                        {{
                            providers.find((p) => p.id === job.provider_id)
                                ?.name ?? "اتصال قبلی"
                        }}</span
                    ><span
                        >{{ states[job.status] ?? job.status }} ·
                        {{ job.attempts }} تلاش</span
                    >
                </li>
            </ul>
            <nav
                v-if="jobs.links.length > 3"
                aria-label="صفحه‌های ارسال"
                class="mt-5 flex flex-wrap justify-center gap-2"
            >
                <template v-for="(link, index) in jobs.links" :key="index"
                    ><Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="min-h-11 rounded-xl border px-4 py-3 text-sm"
                        :class="
                            link.active
                                ? 'bg-indigo-600 text-white'
                                : 'text-slate-600'
                        "
                        :aria-current="link.active ? 'page' : undefined"
                        >{{
                            index === 0
                                ? "قبلی"
                                : index === jobs.links.length - 1
                                  ? "بعدی"
                                  : link.label
                        }}</Link
                    ><span v-else class="px-4 py-3 text-sm text-slate-400">{{
                        index === 0 ? "قبلی" : "بعدی"
                    }}</span></template
                >
            </nav>
        </section></IntelligenceLayout
    >
</template>
