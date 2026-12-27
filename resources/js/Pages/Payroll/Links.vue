<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import PayrollLayout from "@/Components/PayrollLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
defineProps<{ people: Array<{ id: number; name: string; username: string }>; legacy: Array<{ id: number; name: string; userId: number | null; userName: string | null }> }>();
const form = useForm({ legacy_id: 0, user_id: 0 });
function link(id: number, event: Event) {
    const user = Number((event.target as HTMLSelectElement).value);
    if (!user || !window.confirm("سوابق این کارمند قدیمی به کاربر انتخاب‌شده پیوند داده شود؟")) return;
    form.legacy_id = id; form.user_id = user;
    form.post(route("payroll.links.save"), { preserveScroll: true });
}
</script>
<template>
    <PayrollLayout title="پیوند کارکنان قدیمی" active="links" subtitle="برای هر کارمند قدیمی، کاربر متناظر سامانه را با بررسی هویت انتخاب کنید. پیوند سوابق را به همان کاربر اختصاص می‌دهد.">
        <Errors :errors="form.errors" />
        <section class="rounded-2xl border bg-white p-5">
            <p v-if="!legacy.length" class="text-sm text-slate-500">هنوز داده Access وارد نشده است. ابتدا ابزار ورود داده را اجرا کنید.</p>
            <div v-for="p in legacy" :key="p.id" class="flex flex-wrap items-center justify-between gap-3 border-b py-4">
                <div><strong>{{ p.name }}</strong><p class="text-xs text-slate-500">شناسه قدیمی {{ p.id }}</p></div>
                <span v-if="p.userId" class="rounded-full bg-emerald-50 px-3 py-1 text-sm text-emerald-800">پیوند با {{ p.userName ?? 'کاربر غیرفعال' }}</span>
                <select v-else class="min-h-11 w-full rounded-xl border-slate-300 sm:w-64" :disabled="form.processing" @change="link(p.id, $event)">
                    <option value="">انتخاب کاربر متناظر</option><option v-for="u in people" :key="u.id" :value="u.id">{{ u.name }} · {{ u.username }}</option>
                </select>
            </div>
        </section>
    </PayrollLayout>
</template>
