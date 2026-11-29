<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import { Building2, ShieldCheck } from '@lucide/vue';
type Unit = { id: number; name: string; responsible_user_id: number | null; members: { id: number; name: string }[] };
const props = defineProps<{ departments: Unit[]; canManage: boolean }>();
const currentId = ref(props.departments[0]?.id ?? 0);
const drafts = reactive<Record<number, number | null>>(Object.fromEntries(props.departments.map(unit => [unit.id, unit.responsible_user_id])));
const current = computed(() => props.departments.find(unit => unit.id === currentId.value));
const form = useForm({ user_id: drafts[currentId.value] ?? null as number | null });
function select(unit: Unit): void { drafts[currentId.value] = form.user_id; currentId.value = unit.id; form.user_id = drafts[unit.id] ?? null; form.clearErrors(); }
function save(): void { form.put(route('telephony.unit-settings.update', currentId.value), { preserveScroll: true, onSuccess: () => { drafts[currentId.value] = form.user_id; } }); }
</script>
<template>
    <Head title="تلفن واحدهای من" />
    <AuthenticatedLayout><template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template><main dir="rtl" class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6"><TelephonyNav active="unit" :manage="canManage" assign />
        <header class="flex items-center gap-4 rounded-2xl border bg-white p-6"><span class="rounded-2xl bg-indigo-50 p-3 text-indigo-700"><Building2 class="size-7" /></span><div><h2 class="text-lg font-bold">مسئول تلفن واحد</h2><p class="mt-2 text-sm leading-7 text-slate-600">برای رسیدگی به تماس‌ها و پیام‌های داخلی‌های واحد، یکی از اعضای فعال همان واحد را تعیین کنید.</p></div></header>
        <div class="grid items-start gap-6 md:grid-cols-[16rem_minmax(0,1fr)]"><nav aria-label="واحدهای قابل مدیریت" class="space-y-2 rounded-2xl border bg-white p-3"><button v-for="unit in departments" :key="unit.id" :disabled="form.processing" type="button" class="min-h-12 w-full rounded-xl px-4 py-3 text-right text-sm font-semibold disabled:opacity-50" :class="unit.id === currentId ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-50'" :aria-pressed="unit.id === currentId" @click="select(unit)">{{ unit.name }}</button></nav>
            <form v-if="current" class="space-y-6 rounded-2xl border bg-white p-6" @submit.prevent="save"><div><h3 class="font-bold">{{ current.name }}</h3><p class="mt-2 text-sm leading-7 text-slate-500">مدیر واحد دسترسی دارد. انتخاب مسئول، دسترسی را فقط برای عضو انتخاب‌شده نیز فعال می‌کند.</p></div><label class="block text-sm font-semibold">مسئول پیگیری تلفن و پیام‌های واحد<select v-model="form.user_id" class="mt-3 min-h-12 w-full rounded-xl border-slate-300"><option :value="null">بدون مسئول جداگانه؛ رسیدگی توسط مدیر واحد</option><option v-for="member in current.members" :key="member.id" :value="member.id">{{ member.name }}</option></select></label><p v-if="form.errors.user_id" role="alert" class="text-sm text-red-700">{{ form.errors.user_id }}</p><div class="flex gap-3 rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-600"><ShieldCheck class="mt-1 size-5 shrink-0 text-indigo-700" /><p>این دسترسی فقط مربوط به داخلی‌های متعلق به واحد است؛ پیام‌های داخلی شخصی همکاران را شامل نمی‌شود. حذف مسئولیت یا خروج فرد از واحد، دسترسی او را قطع می‌کند.</p></div><button :disabled="form.processing" class="min-h-11 rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'در حال ذخیره…' : 'ذخیره مسئول واحد' }}</button></form>
        </div>
    </main></AuthenticatedLayout>
</template>
