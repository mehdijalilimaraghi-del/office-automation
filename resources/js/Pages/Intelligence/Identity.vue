<script setup lang="ts">
import IntelligenceLayout from "@/Components/IntelligenceLayout.vue";
import { useForm } from "@inertiajs/vue3";
import { ref } from "vue";
interface Provider {
    id: number;
    name: string;
    revision: number;
    is_active: boolean;
    has_secret: boolean;
    configuration: {
        issuer: string;
        client_id: string;
        allowed_hosts: string[];
        allow_lan: boolean;
        token_auth_method: string;
    };
}
const props = defineProps<{
    providers: Provider[];
    links: Array<{
        id: number;
        provider_id: number;
        user_id: number;
        user_name: string;
        is_active: boolean;
    }>;
    users: Array<{ id: number; name: string; username: string }>;
    callback: string;
}>();
const editing = ref<number | null>(null);
const hosts = ref("");
const form = useForm({
    name: "",
    revision: 1,
    issuer: "",
    client_id: "",
    allowed_hosts: [] as string[],
    allow_lan: false,
    token_auth_method: "client_secret_basic",
    client_secret: "",
    clear_secret: false,
    is_active: false,
});
const mapping = useForm({
    provider_id: 0,
    user_id: 0,
    subject: "",
    is_active: true,
});
function edit(p?: Provider) {
    editing.value = p?.id ?? null;
    hosts.value = p?.configuration.allowed_hosts.join(", ") ?? "";
    form.defaults({
        name: p?.name ?? "",
        revision: p?.revision ?? 1,
        issuer: p?.configuration.issuer ?? "",
        client_id: p?.configuration.client_id ?? "",
        allowed_hosts: p?.configuration.allowed_hosts ?? [],
        allow_lan: p?.configuration.allow_lan ?? false,
        token_auth_method:
            p?.configuration.token_auth_method ?? "client_secret_basic",
        client_secret: "",
        clear_secret: false,
        is_active: p?.is_active ?? false,
    });
    form.reset();
    form.clearErrors();
}
function save() {
    form.allowed_hosts = hosts.value.split(/[,\s]+/).filter(Boolean);
    const options = { preserveScroll: true, onSuccess: () => edit() };
    if (editing.value)
        form.put(route("intelligence.identity.update", editing.value), options);
    else form.post(route("intelligence.identity.store"), options);
}
function link() {
    mapping.post(route("intelligence.identity.link", mapping.provider_id), {
        preserveScroll: true,
        onSuccess: () => mapping.reset("subject"),
    });
}
</script>
<template>
    <IntelligenceLayout
        title="ورود یکپارچهٔ سازمانی"
        subtitle="ورود اختیاری با OpenID Connect؛ فقط حساب‌های صریحاً مرتبط‌شده وارد می‌شوند و نقش‌ها از سامانهٔ محلی تعیین می‌شوند."
        ><section
            class="rounded-2xl border border-indigo-100 bg-indigo-50 p-5 text-sm leading-7"
        >
            <p>
                نشانی بازگشت زیر را در سرویس هویت ثبت کنید. سامانه باید از HTTPS
                در دسترس باشد. سرویس هویت باید کد مجوز، PKCE با S256 و امضای
                RS256 داشته باشد.
            </p>
            <p dir="ltr" class="mt-3 break-all font-mono">{{ callback }}</p>
        </section>
        <div class="grid gap-6 lg:grid-cols-2">
            <form
                class="space-y-5 rounded-2xl border bg-white p-6"
                @submit.prevent="save"
            >
                <h2 class="font-bold">
                    {{ editing ? "ویرایش سرویس هویت" : "تعریف سرویس هویت" }}
                </h2>
                <label class="block"
                    >نام نمایشی<input
                        v-model="form.name"
                        required
                        class="mt-2 w-full" /></label
                ><label class="block"
                    >Issuer<input
                        v-model="form.issuer"
                        type="url"
                        required
                        dir="ltr"
                        class="mt-2 w-full" /></label
                ><label class="block"
                    >شناسهٔ برنامه (Client ID)<input
                        v-model="form.client_id"
                        required
                        dir="ltr"
                        class="mt-2 w-full" /></label
                ><label class="block"
                    >میزبان‌های مجاز<input
                        v-model="hosts"
                        required
                        dir="ltr"
                        placeholder="identity.example, keys.example"
                        class="mt-2 w-full"
                    /><span class="text-xs text-slate-500"
                        >نام میزبان صادرکننده و مقصدهای معرفی‌شده توسط همان
                        سرویس، جداشده با کاما</span
                    ></label
                ><label class="block"
                    >روش احراز هویت برنامه<select
                        v-model="form.token_auth_method"
                        class="mt-2 w-full"
                    >
                        <option value="client_secret_basic">
                            Client secret basic
                        </option>
                        <option value="client_secret_post">
                            Client secret post
                        </option>
                        <option value="none">برنامهٔ عمومی با PKCE</option>
                    </select></label
                ><label class="block"
                    >رمز اتصال<input
                        v-model="form.client_secret"
                        type="password"
                        autocomplete="new-password"
                        dir="ltr"
                        class="mt-2 w-full"
                    /><span class="text-xs text-slate-500"
                        >در ویرایش خالی بگذارید تا رمز قبلی حفظ شود.</span
                    ></label
                ><label class="flex gap-2"
                    ><input v-model="form.clear_secret" type="checkbox" />حذف
                    رمز ذخیره‌شده</label
                ><label class="flex gap-2"
                    ><input v-model="form.allow_lan" type="checkbox" />سرویس در
                    شبکهٔ داخلی مورد تأیید است</label
                ><label class="flex gap-2"
                    ><input v-model="form.is_active" type="checkbox" />ورود با
                    این سرویس فعال باشد</label
                >
                <div role="alert" class="text-sm text-red-700">
                    <p v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </p>
                </div>
                <div class="flex gap-3">
                    <button
                        :disabled="form.processing"
                        class="rounded-xl bg-indigo-600 px-5 py-3 text-white"
                    >
                        ذخیرهٔ سرویس</button
                    ><button
                        v-if="editing"
                        type="button"
                        class="rounded-xl border px-4"
                        @click="edit()"
                    >
                        انصراف
                    </button>
                </div>
            </form>
            <section class="space-y-4">
                <h2 class="font-bold">سرویس‌ها</h2>
                <p
                    v-if="!providers.length"
                    class="rounded-2xl border bg-white p-6 text-slate-500"
                >
                    سرویس هویتی تعریف نشده است. ورود با نام کاربری محلی فعال
                    است.
                </p>
                <article
                    v-for="p in providers"
                    :key="p.id"
                    class="rounded-2xl border bg-white p-5"
                >
                    <div class="flex justify-between">
                        <h3 class="font-bold">{{ p.name }}</h3>
                        <span>{{ p.is_active ? "فعال" : "غیرفعال" }}</span>
                    </div>
                    <p dir="ltr" class="my-3 break-all text-sm text-slate-500">
                        {{ p.configuration.issuer }}
                    </p>
                    <button class="min-h-11 text-indigo-700" @click="edit(p)">
                        ویرایش تنظیمات
                    </button>
                </article>
            </section>
        </div>
        <form
            class="space-y-5 rounded-2xl border bg-white p-6"
            @submit.prevent="link"
        >
            <h2 class="font-bold">نگاشت حساب خارجی به کاربر موجود</h2>
            <p class="text-sm leading-7 text-slate-500">
                شناسهٔ ثابت sub را از سرویس هویت بگیرید. ایمیل یا نام نمایشی
                برای نگاشت خودکار استفاده نمی‌شود. برای غیرفعال‌کردن نگاشت، همان
                شناسه را با گزینهٔ غیرفعال ذخیره کنید.
            </p>
            <div class="grid gap-4 md:grid-cols-3">
                <label
                    >سرویس<select
                        v-model.number="mapping.provider_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option :value="0" disabled>انتخاب سرویس</option>
                        <option
                            v-for="p in providers"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.name }}
                        </option>
                    </select></label
                ><label
                    >کاربر سامانه<select
                        v-model.number="mapping.user_id"
                        required
                        class="mt-2 w-full"
                    >
                        <option :value="0" disabled>انتخاب کاربر</option>
                        <option v-for="u in users" :key="u.id" :value="u.id">
                            {{ u.name }} · {{ u.username }}
                        </option>
                    </select></label
                ><label
                    >شناسهٔ ثابت خارجی (sub)<input
                        v-model="mapping.subject"
                        required
                        maxlength="255"
                        dir="ltr"
                        class="mt-2 w-full"
                /></label>
            </div>
            <label class="flex gap-2"
                ><input v-model="mapping.is_active" type="checkbox" />نگاشت فعال
                باشد</label
            >
            <div role="alert" class="text-sm text-red-700">
                <p v-for="(error, key) in mapping.errors" :key="key">
                    {{ error }}
                </p>
            </div>
            <button
                :disabled="
                    mapping.processing ||
                    !mapping.provider_id ||
                    !mapping.user_id
                "
                class="rounded-xl bg-indigo-600 px-5 py-3 text-white"
            >
                ذخیرهٔ نگاشت
            </button>
            <ul class="divide-y">
                <li
                    v-for="row in links"
                    :key="row.id"
                    class="flex justify-between gap-3 py-3 text-sm"
                >
                    <span
                        >{{
                            providers.find((p) => p.id === row.provider_id)
                                ?.name
                        }}
                        · {{ row.user_name }}</span
                    ><span>{{ row.is_active ? "فعال" : "غیرفعال" }}</span>
                </li>
            </ul>
        </form></IntelligenceLayout
    >
</template>
