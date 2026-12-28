<script setup lang="ts">
import { ref } from "vue";
import { router } from "@inertiajs/vue3";
import axios from "axios";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import { faNumber } from "@/Utils/payroll";

const props = defineProps<{ pending: number[]; imported: number }>();
const running = ref(false);
const completed = ref(0);
const failed = ref<number[]>([]);
const message = ref("");

async function importUsers() {
    if (running.value || !props.pending.length) return;
    running.value = true;
    completed.value = 0;
    failed.value = [];
    message.value = "";
    for (const id of [...props.pending]) {
        try {
            await axios.post(route("payroll.links.save"), { legacy_id: id }, { headers: { Accept: "application/json" } });
        } catch {
            failed.value.push(id);
        }
        completed.value++;
    }
    message.value = failed.value.length ? "برخی کارکنان وارد نشدند. پس از بررسی خطا دوباره تلاش کنید." : "کارکنان به فهرست کاربران اضافه شدند.";
    running.value = false;
    router.reload({ only: ["pending", "imported"] });
}
</script>
<template>
    <PayrollLayout title="ورود کارکنان به کاربران" active="links" subtitle="کارکنان قدیمی به فهرست کاربران سامانه وارد می‌شوند و سوابق حقوق آن‌ها همراه حساب نگهداری می‌شود.">
        <section class="space-y-4 rounded-2xl border bg-white p-5 sm:p-6">
            <h2 class="font-bold text-slate-900">ورود گروهی کارکنان</h2>
            <p class="text-sm leading-7 text-slate-600">حساب‌های جدید غیرفعال ساخته می‌شوند. مدیر کاربران می‌تواند اطلاعات ورود، واحد و نقش آن‌ها را تنظیم کند. حساب‌های موجود تغییر نمی‌کنند.</p>
            <div class="flex flex-wrap gap-3 text-sm">
                <span class="rounded-xl bg-emerald-50 px-4 py-2 text-emerald-800">واردشده {{ faNumber(imported) }}</span>
                <span class="rounded-xl bg-slate-100 px-4 py-2">در انتظار {{ faNumber(pending.length) }}</span>
            </div>
            <button type="button" class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50" :disabled="running || !pending.length" @click="importUsers">
                {{ running ? 'در حال ورود کارکنان…' : 'افزودن کارکنان به فهرست کاربران' }}
            </button>
            <p v-if="running" role="status" class="text-sm">{{ faNumber(completed) }} ردیف بررسی شد.</p>
            <p v-if="message" role="status" class="text-sm">{{ message }}</p>
            <p v-if="failed.length" class="text-sm text-rose-700">شناسه‌های ناموفق {{ failed.map(faNumber).join('، ') }}</p>
        </section>
    </PayrollLayout>
</template>
