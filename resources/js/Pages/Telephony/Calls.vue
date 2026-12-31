<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelephonyNav from '@/Components/TelephonyNav.vue';
import JalaliDatePicker from '@/Components/JalaliDatePicker.vue';
import { ArrowDownLeft, ArrowUpRight, Download, PhoneCall, Search, Voicemail, X } from '@lucide/vue';

type Call = { follow_up_name?: string | null; can_link_task?:boolean;linked_task?:{id:number;title:string}|null; customer?: {id:number;name:string;url:string}|null; id: number; direction: 'incoming' | 'outgoing' | 'internal'; result: string; source_extension: string | null; target_extension: string | null; caller_number: string | null; caller_display_number: string | null; participants: { extension: string; label: string }[]; dialed_number: string | null; caller_name: string | null; started_at: string; duration_seconds: number; connected_seconds: number; voicemail_seconds: number | null; audio_url: string | null };
type Filters = { search?: string | null; direction?: string | null; result?: string | null; from?: string | null; to?: string | null; mailbox?: number | string | boolean };
const props = defineProps<{ records: { data: Call[]; total: number; links: { url: string | null; label: string; active: boolean }[] }; filters: Filters; stats: { total: number; missed: number; busy: number; abandoned: number; answered: number }; canManage: boolean; canAssign: boolean; timeZone: string }>();
const filters = reactive({ search: props.filters.search ?? '', direction: props.filters.direction ?? '', result: props.filters.result ?? '', from: props.filters.from ?? null as string | null, to: props.filters.to ?? null as string | null, mailbox: Number(props.filters.mailbox ?? 0) });
const pending = ref(false);
const filterError = ref('');
const player = ref<HTMLDialogElement | null>(null);
const selected = ref<Call | null>(null);
const numberFormat = new Intl.NumberFormat('fa-IR');
const dateFormat = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { dateStyle: 'medium', timeStyle: 'short', timeZone: props.timeZone });
const results: Record<string, string> = { answered: 'پاسخ داده شد', missed: 'پاسخ نداد', busy: 'اشغال بود', cancelled: 'لغو شد', failed: 'ناموفق', abandoned: 'پایان بدون مکالمه', dialed: 'شماره‌گیری شد', voicemail: 'پیام صوتی ثبت شد' };
const title = computed(() => filters.mailbox ? 'صندوق پیام‌های صوتی' : 'سوابق تماس‌های شما');
function apply(): void {
    filterError.value = '';
    if (filters.from && filters.to && filters.from > filters.to) { filterError.value = 'تاریخ پایان نباید پیش از تاریخ شروع باشد.'; return; }
    pending.value = true;
    router.get(route('telephony.calls.index'), { ...filters }, { preserveState: true, preserveScroll: true, onError: errors => { filterError.value = Object.values(errors)[0] ?? 'دریافت فهرست ممکن نشد.'; }, onFinish: () => { pending.value = false; } });
}
function tab(mailbox: number): void { filters.mailbox = mailbox; apply(); }
function duration(seconds: number): string { return seconds < 60 ? `${numberFormat.format(seconds)} ثانیه` : `${numberFormat.format(Math.floor(seconds / 60))} دقیقه و ${numberFormat.format(seconds % 60)} ثانیه`; }
function source(call: Call): string { return call.direction === 'incoming' ? call.caller_name ?? call.caller_display_number ?? call.caller_number ?? 'شماره نامشخص' : `داخلی ${call.source_extension ?? '—'}`; }
function sourceNumber(call: Call): string | null { return call.direction === 'incoming' && call.caller_name ? call.caller_display_number ?? call.caller_number : null; }
function destination(call: Call): string { return call.direction === 'outgoing' ? call.dialed_number ?? 'شماره نامشخص' : call.target_extension ? `داخلی ${call.target_extension}` : call.follow_up_name ? 'بدون داخلی • پیگیری با ' + call.follow_up_name : 'بدون انتخاب داخلی'; }
function play(call: Call): void { selected.value = call; void nextTick(() => player.value?.showModal()); }
function pageLabel(index: number, label: string): string { return index === 0 ? 'قبلی' : index === props.records.links.length - 1 ? 'بعدی' : /^\d+$/.test(label) ? numberFormat.format(Number(label)) : '…'; }

const linking=ref<Call|null>(null),taskQuery=ref(''),taskOptions=ref<Array<{id:number;title:string}>>([]),taskLoading=ref(false),taskError=ref('');
const taskForm=useForm({task_id:0,expected_task_id:null as number|null});let taskTimer:ReturnType<typeof setTimeout>|undefined;let taskRequest:AbortController|undefined;
function linkCall(call:Call){linking.value=call;taskQuery.value='';taskOptions.value=[];taskForm.reset();taskForm.clearErrors();taskForm.expected_task_id=call.linked_task?.id??null;taskError.value='';}
watch(taskQuery,()=>{if(taskTimer)clearTimeout(taskTimer);taskRequest?.abort();taskOptions.value=[];taskError.value='';if(taskQuery.value.trim().length<2||!linking.value){taskLoading.value=false;return;}taskLoading.value=true;taskTimer=setTimeout(async()=>{const controller=new AbortController();taskRequest=controller;try{const result=await axios.get(route('intelligence.calls.tasks',linking.value!.id),{params:{q:taskQuery.value},signal:controller.signal});if(!controller.signal.aborted)taskOptions.value=result.data.tasks;}catch{if(!controller.signal.aborted)taskError.value='دریافت دستورکارهای مجاز ممکن نشد.';}finally{if(taskRequest===controller){taskLoading.value=false;taskRequest=undefined;}}},300);});
function saveTaskLink(){if(!linking.value)return;taskForm.post(route('intelligence.calls.link',linking.value.id),{preserveScroll:true,onSuccess:()=>{linking.value=null;}});}
onBeforeUnmount(()=>{if(taskTimer)clearTimeout(taskTimer);taskRequest?.abort();});
</script>

<template>
    <Head title="سوابق و پیام‌های تلفن" />
    <AuthenticatedLayout>
        <template #header><h1 class="text-xl font-bold">تلفن سازمانی</h1></template>
        <main dir="rtl" class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <TelephonyNav active="calls" :manage="canManage" :assign="canAssign" />
            <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-6">
                <div class="flex items-center gap-4"><span class="rounded-2xl bg-indigo-50 p-3 text-indigo-700"><PhoneCall class="size-7" /></span><div><h2 class="text-lg font-bold">{{ title }}</h2><p class="mt-2 text-sm leading-7 text-slate-600">تماس‌ها و پیام‌هایی که بر اساس مالکیت داخلی و مسئولیت واحد به آن‌ها دسترسی دارید.</p></div></div>
                <div class="flex gap-1 rounded-xl bg-slate-100 p-1" aria-label="نوع فهرست"><button type="button" :aria-pressed="!filters.mailbox" class="min-h-11 rounded-lg px-4 text-sm font-semibold" :class="!filters.mailbox ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600'" @click="tab(0)">همهٔ تماس‌ها</button><button type="button" :aria-pressed="Boolean(filters.mailbox)" class="min-h-11 rounded-lg px-4 text-sm font-semibold" :class="filters.mailbox ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600'" @click="tab(1)">پیام‌های صوتی</button></div>
            </header>
            <section aria-label="خلاصهٔ فهرست" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"><div v-for="card in [{ title: 'تماس‌های این فهرست', value: stats.total }, { title: 'پاسخ داده‌شده', value: stats.answered }, { title: 'پاسخ نداد', value: stats.missed }, { title: 'اشغال بود', value: stats.busy }, { title: 'پایان بدون مکالمه', value: stats.abandoned }]" :key="card.title" class="rounded-2xl border bg-white p-5"><p class="text-sm text-slate-500">{{ card.title }}</p><p class="mt-3 text-2xl font-bold text-slate-900">{{ numberFormat.format(card.value) }}</p></div></section>
            <form class="call-filters grid grid-cols-1 items-end gap-x-5 gap-y-4 rounded-2xl border bg-white p-5 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-[minmax(12rem,1fr)_minmax(8rem,0.65fr)_minmax(10rem,0.8fr)_minmax(12rem,1fr)_minmax(12rem,1fr)_auto]" @submit.prevent="apply">
                <label class="text-sm font-semibold">شماره یا نام تماس‌گیرنده<div class="mt-2 flex items-center gap-2 rounded-xl border px-3"><Search class="size-4 shrink-0 text-slate-400" /><input v-model="filters.search" maxlength="50" placeholder="شمارهٔ تلفن یا داخلی" class="min-h-11 w-full border-0 px-0 text-sm focus:ring-0" /></div></label>
                <label class="text-sm font-semibold">نوع تماس<select v-model="filters.direction" class="mt-2 min-h-11 w-full rounded-xl border-slate-300 text-sm"><option value="">همه</option><option value="incoming">ورودی</option><option value="outgoing">خروجی</option><option value="internal">داخلی</option></select></label>
                <label class="text-sm font-semibold">نتیجه تماس<select v-model="filters.result" class="mt-2 min-h-11 w-full rounded-xl border-slate-300 text-sm"><option value="">همه نتیجه‌ها</option><option v-for="(label, value) in results" :key="value" :value="value">{{ label }}</option></select></label>
                <label class="flex min-w-0 flex-col gap-2 text-sm font-semibold"><span>از تاریخ</span><JalaliDatePicker v-model="filters.from" /></label>
                <label class="flex min-w-0 flex-col gap-2 text-sm font-semibold"><span>تا تاریخ</span><JalaliDatePicker v-model="filters.to" /></label>
                <button :disabled="pending" class="min-h-11 rounded-xl bg-indigo-700 px-5 font-semibold text-white disabled:opacity-50">{{ pending ? 'در حال دریافت…' : 'جست‌وجو' }}</button>
            </form>
            <p v-if="filterError" role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ filterError }}</p>
            <section class="overflow-hidden rounded-2xl border bg-white" :aria-busy="pending">
                <div v-if="!records.data.length" class="px-6 py-16 text-center"><Voicemail v-if="filters.mailbox" class="mx-auto mb-4 size-10 text-slate-300" /><PhoneCall v-else class="mx-auto mb-4 size-10 text-slate-300" /><h3 class="font-bold">{{ filters.mailbox ? 'پیام صوتی در این فهرست وجود ندارد' : 'تماسی در این فهرست پیدا نشد' }}</h3><p class="mx-auto mt-3 max-w-xl text-sm leading-7 text-slate-500">گزارش‌ها پس از اتصال کامپیوتر مرکز تلفن و دریافت تأیید سامانه نمایش داده می‌شوند. فیلترها و بازهٔ تاریخ را نیز بررسی کنید.</p></div>
                <div v-else class="overflow-x-auto"><table class="w-full min-w-[760px] text-right text-sm"><caption class="sr-only">تماس‌ها و پیام‌های صوتی مجاز</caption><thead class="border-b bg-slate-50 text-slate-500"><tr><th scope="col" class="p-4">تماس</th><th scope="col" class="p-4">مبدأ و مقصد</th><th scope="col" class="p-4">زمان</th><th scope="col" class="p-4">نتیجه</th><th scope="col" class="p-4">مدت</th><th scope="col" class="p-4">پیام صوتی</th></tr></thead><tbody class="divide-y"><tr v-for="call in records.data" :key="call.id" class="hover:bg-slate-50/70"><td class="p-4"><span class="inline-flex items-center gap-2 whitespace-nowrap"><ArrowDownLeft v-if="call.direction === 'incoming'" class="size-4 text-emerald-700" /><ArrowUpRight v-else-if="call.direction === 'outgoing'" class="size-4 text-indigo-700" /><PhoneCall v-else class="size-4 text-slate-500" />{{ call.direction === 'incoming' ? 'ورودی' : call.direction === 'outgoing' ? 'خروجی' : 'داخلی' }}</span></td><td class="p-4"><p class="font-semibold"><bdi :dir="call.direction === 'incoming' && !call.caller_name ? 'ltr' : 'auto'">{{ source(call) }}</bdi></p><p v-if="sourceNumber(call)" class="mt-1 text-sm tabular-nums text-slate-600"><bdi dir="ltr">{{ sourceNumber(call) }}</bdi></p><p class="mt-2 text-xs text-slate-500">به <bdi :dir="call.direction === 'outgoing' ? 'ltr' : 'auto'">{{ destination(call) }}</bdi></p><Link v-if="call.customer" :href="call.customer.url" class="mt-3 inline-flex min-h-11 items-center rounded-xl border border-indigo-100 px-3 text-xs font-semibold text-indigo-700">پروندهٔ مشتری: {{call.customer.name}}</Link><Link v-if="call.linked_task" :href="route('tasks.show',call.linked_task.id)" class="mt-2 block text-xs text-indigo-700">دستورکار: {{call.linked_task.title}}</Link><button v-if="call.can_link_task" type="button" class="mt-2 min-h-11 rounded-xl border px-3 text-xs text-indigo-700" @click="linkCall(call)">{{call.linked_task?'تغییر دستورکار مرتبط':'اتصال به دستورکار'}}</button><p v-if="call.participants.length > 1" class="mt-2 max-w-64 text-xs leading-6 text-indigo-700">داخلی‌های مشارکت‌کننده: <bdi v-for="(participant, index) in call.participants" :key="participant.extension" :title="participant.label">{{ index ? '، ' : '' }}{{ participant.extension }}</bdi></p></td><td class="whitespace-nowrap p-4 text-xs">{{ dateFormat.format(new Date(call.started_at)) }}</td><td class="p-4"><span class="whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold" :class="call.result === 'answered' || call.result === 'voicemail' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">{{ results[call.result] ?? 'ثبت‌شده' }}</span><p v-if="call.result === 'dialed'" class="mt-2 max-w-40 text-xs leading-5 text-slate-500">شماره‌گیری، تأیید پاسخ مخاطب بیرونی نیست.</p></td><td class="whitespace-nowrap p-4 text-xs">{{ duration(call.duration_seconds) }}</td><td class="p-4"><button v-if="call.audio_url" type="button" class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-xl border px-3 font-semibold text-indigo-700" @click="play(call)"><Voicemail class="size-4" />شنیدن پیام</button><span v-else class="text-slate-400">—</span></td></tr></tbody></table></div>
                <nav v-if="records.links.length > 3" aria-label="صفحه‌های سوابق" class="flex flex-wrap justify-center gap-2 border-t p-4"><template v-for="(link, index) in records.links" :key="index"><Link v-if="link.url" :href="link.url" preserve-scroll class="min-h-11 rounded-xl border px-4 py-3 text-sm" :class="link.active ? 'border-indigo-700 bg-indigo-700 text-white' : 'text-slate-600'" :aria-current="link.active ? 'page' : undefined">{{ pageLabel(index, link.label) }}</Link><span v-else aria-disabled="true" class="min-h-11 px-4 py-3 text-sm text-slate-300">{{ pageLabel(index, link.label) }}</span></template></nav>
            </section>
            <dialog ref="player" aria-labelledby="voicemail-title" class="max-h-[85dvh] w-[min(92vw,34rem)] overflow-y-auto rounded-2xl border-0 p-0 shadow-xl backdrop:bg-slate-900/40" @close="selected = null"><section v-if="selected" dir="rtl" class="space-y-5 p-6"><header class="flex items-center justify-between gap-4"><h3 id="voicemail-title" class="font-bold">پیام صوتی <bdi :dir="selected.direction === 'incoming' && !selected.caller_name ? 'ltr' : 'auto'">{{ source(selected) }}</bdi></h3><button type="button" aria-label="بستن پخش پیام" class="rounded-xl border p-3" @click="player?.close()"><X class="size-4" /></button></header><p v-if="sourceNumber(selected)" class="text-sm tabular-nums text-slate-600">شمارهٔ تماس‌گیرنده: <bdi dir="ltr">{{ sourceNumber(selected) }}</bdi></p><p class="text-sm text-slate-500">{{ dateFormat.format(new Date(selected.started_at)) }} — {{ duration(selected.voicemail_seconds ?? 0) }}</p><audio v-if="selected.audio_url" controls preload="none" :src="selected.audio_url" class="w-full" aria-label="پخش پیام صوتی خصوصی" /><a v-if="selected.audio_url" :href="selected.audio_url + '?download=1'" class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold"><Download class="size-4" />دریافت فایل پیام</a></section></dialog>
        </main>
<Modal :show="Boolean(linking)" @close="!taskForm.processing&&(linking=null)"><form class="max-h-[85dvh] space-y-5 overflow-y-auto p-6" @submit.prevent="saveTaskLink"><h2 class="text-lg font-bold">دستورکار مرتبط با تماس</h2><p class="text-sm leading-7 text-slate-500">فقط دستورکارهایی که اجازهٔ ویرایش آن‌ها را دارید نمایش داده می‌شوند. ارتباط تماس، دسترسی تازه‌ای به محتوا یا پیام صوتی نمی‌دهد.</p><label class="block">جست‌وجوی عنوان<input v-model="taskQuery" autofocus class="mt-2 w-full rounded-xl border-slate-200" placeholder="حداقل دو حرف" /></label><p v-if="taskLoading" role="status" class="text-sm text-slate-500">در حال جست‌وجو…</p><p v-if="taskError" role="alert" class="text-sm text-red-700">{{taskError}}</p><label class="block">انتخاب دستورکار<select v-model.number="taskForm.task_id" required class="mt-2 w-full rounded-xl border-slate-200"><option :value="0" disabled>انتخاب کنید</option><option v-for="task in taskOptions" :key="task.id" :value="task.id">{{task.title}}</option></select></label><p v-for="(error,key) in taskForm.errors" :key="key" role="alert" class="text-sm text-red-700">{{error}}</p><div class="flex justify-end gap-3"><button type="button" :disabled="taskForm.processing" class="rounded-xl border px-4 py-3" @click="linking=null">انصراف</button><button :disabled="taskForm.processing||!taskForm.task_id" class="rounded-xl bg-indigo-600 px-5 py-3 text-white disabled:opacity-50">{{taskForm.processing?'در حال ثبت…':'ثبت ارتباط'}}</button></div></form></Modal>
    </AuthenticatedLayout>
</template>

<style scoped>
.call-filters :deep([data-jalali-datepicker-root]),
.call-filters :deep([data-jalali-datepicker-input]) {
    display: block;
    width: 100%;
    min-width: 0;
}

.call-filters :deep([data-jalali-datepicker-input]) {
    min-height: 2.75rem;
}
</style>
