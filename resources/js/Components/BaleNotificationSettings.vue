<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { Button } from '@/Components/ui/button';
import Modal from '@/Components/Modal.vue';
import { BellRing, Link2, MessageCircle } from '@lucide/vue';

interface BaleState {
    enabled: boolean;
    username: string | null;
    connected: boolean;
    canConfigure: boolean;
    pairingCode: string | null;
    notifications: boolean;
    reminders: boolean;
    calls: boolean;
    previews: boolean;
    voice_files: boolean;
    lastDelivery: string | null;
    lastAudio: string | null;
}

const props = defineProps<{ state: BaleState; provider?: 'bale' | 'telegram' }>();
const provider = computed(() => props.provider ?? 'bale');
const name = computed(() => provider.value === 'bale' ? 'بله' : 'تلگرام');
const prefs = useForm({ notifications: props.state.notifications, reminders: props.state.reminders,
    calls: props.state.calls, previews: props.state.previews, voice_files: props.state.voice_files });
watch(() => props.state, (state) => {
    prefs.notifications = state.notifications;
    prefs.reminders = state.reminders;
    prefs.calls = state.calls;
    prefs.previews = state.previews;
    prefs.voice_files = state.voice_files;
});
const command = computed(() => props.state.pairingCode ? `/start ${props.state.pairingCode}` : '');
const settingsUrl = computed(() => route(`${provider.value}.settings.edit`));
const confirmDisconnect = ref(false);
const savePrefs = () => prefs.put(route(`notifications.${provider.value}.preferences`), { preserveScroll: true });
watch(() => prefs.calls, (enabled) => { if (!enabled) prefs.voice_files = false; });
const pair = () => router.post(route(`notifications.${provider.value}.pair`), {}, {
    preserveScroll: true,
    onError: (errors) => {
        feedbackSuccess.value = false;
        feedback.value = String(errors.telegram ?? 'ساخت کد اتصال ممکن نشد. دوباره تلاش کنید.');
    },
    onSuccess: () => { feedback.value = ''; },
});
const disconnect = () => router.delete(route(`notifications.${provider.value}.disconnect`), { preserveScroll: true, onFinish: () => { confirmDisconnect.value = false; } });
const checking = ref(false);
const testing = ref(false);
const feedback = ref('');
const feedbackSuccess = ref(false);
const refresh = async () => {
    if (checking.value) return;
    checking.value = true;
    feedback.value = '';
    try {
        const { data } = await axios.post<{ connected: boolean; message: string }>(route('notifications.messenger.check', provider.value));
        feedbackSuccess.value = data.connected;
        feedback.value = data.message;
        if (data.connected) router.reload({ only: [provider.value, 'messengerRouting'] });
    } catch {
        feedbackSuccess.value = false;
        feedback.value = 'بررسی اتصال ممکن نشد. کمی بعد دوباره تلاش کنید.';
    } finally {
        checking.value = false;
    }
};
const sendTest = async () => {
    if (testing.value) return;
    testing.value = true;
    feedback.value = '';
    try {
        const { data } = await axios.post<{ status: string; message: string }>(route('notifications.messenger.test', provider.value));
        feedbackSuccess.value = data.status === 'sent';
        feedback.value = data.message;
    } catch {
        feedbackSuccess.value = false;
        feedback.value = 'نتیجه ارسال مشخص نیست. پیش از تلاش دوباره گفت‌وگوی ربات را بررسی کنید.';
    } finally {
        testing.value = false;
    }
};
const statuses: Record<string, string> = { pending: 'در انتظار ارسال', sending: 'در حال ارسال', sent: 'ارسال شد',
    failed: 'ارسال ناموفق', unknown: 'نتیجه ارسال نامشخص', skipped: 'ارسال انجام نشد' };
</script>

<template>
    <section dir="rtl" class="space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="flex items-start gap-3">
            <div class="rounded-2xl bg-teal-50 p-3 text-teal-700" aria-hidden="true"><MessageCircle class="size-5" /></div>
            <div>
                <h2 class="text-lg font-bold text-slate-900">دریافت اعلان در {{ name }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">حساب {{ name }} خود را متصل کنید و نوع اعلان‌های دریافتی را انتخاب کنید.</p>
            </div>
        </div>

        <Link v-if="state.canConfigure" :href="settingsUrl" class="inline-flex rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-teal-700">تنظیمات ربات {{ name }}</Link>

        <p v-if="!state.enabled" class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">اتصال {{ name }} هنوز توسط مدیر سامانه فعال نشده است.</p>
        <template v-else-if="!state.connected">
            <p class="text-sm leading-6 text-slate-600">ابتدا در {{ name }} گفت‌وگوی خصوصی با <b dir="ltr">@{{ state.username }}</b> را باز کنید. کد زیر را در همان گفت‌وگو بفرستید. کد تا ۱۰ دقیقه معتبر است.</p>
            <div v-if="command" class="space-y-2 rounded-xl bg-teal-50 p-4">
                <label class="block text-sm font-semibold text-teal-900">فرمان اتصال یک‌بارمصرف
                    <input :value="command" readonly dir="ltr" class="mt-2 block w-full rounded-lg border border-teal-200 bg-white px-3 py-2 text-sm" @focus="($event.target as HTMLInputElement).select()" />
                </label>
                <p class="text-xs text-teal-800">پس از ارسال فرمان، وضعیت اتصال را تازه کنید. کد را در اختیار دیگران قرار ندهید.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="button" @click="pair"><Link2 /> ساخت کد اتصال</Button>
                <Button type="button" variant="outline" :disabled="checking" @click="refresh">{{ checking ? 'در حال بررسی…' : 'بررسی وضعیت اتصال' }}</Button>
                <Button v-if="command" type="button" variant="ghost" @click="confirmDisconnect = true">لغو کد</Button>
            </div>
        </template>
        <form v-else class="space-y-4" @submit.prevent="savePrefs">
            <p class="flex items-center gap-2 text-sm font-semibold text-teal-700"><BellRing class="size-4" /> حساب {{ name }} متصل است</p>
            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-bold text-slate-800">نوع پیام‌های دریافتی</legend>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.notifications" type="checkbox" class="accent-teal-700" /> پیام‌ها و اعلان‌های سامانه</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.reminders" type="checkbox" class="accent-teal-700" /> یادآوری‌ها</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.calls" type="checkbox" class="accent-teal-700" /> تماس‌های بی‌پاسخ و پیام‌های صوتی</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.voice_files" :disabled="!prefs.calls" type="checkbox" class="accent-teal-700" /> ارسال فایل صوتی پیام‌گیر به {{ name }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.previews" type="checkbox" class="accent-teal-700" /> ارسال متن خلاصه اعلان به {{ name }}</label>
                <p class="text-xs leading-6 text-slate-500">با فعال‌کردن خلاصه، متن اعلان به {{ name }} ارسال می‌شود. فایل صوتی فقط با انتخاب گزینهٔ جداگانه به‌صورت پیوست ارسال می‌شود.</p>
            </fieldset>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="prefs.processing">ذخیره ترجیحات</Button>
                <Button type="button" variant="outline" :disabled="testing" @click="sendTest">{{ testing ? 'در حال ارسال…' : 'ارسال پیام آزمایشی' }}</Button>
                <Button type="button" variant="outline" @click="confirmDisconnect = true">قطع اتصال</Button>
            </div>
            <p v-if="state.lastDelivery" class="text-xs text-slate-500">آخرین وضعیت ارسال {{ statuses[state.lastDelivery] ?? 'نامشخص' }}</p>
            <p v-if="state.lastAudio" class="text-xs text-slate-500">آخرین وضعیت پیوست صوتی {{ statuses[state.lastAudio] ?? 'نامشخص' }}</p>
        </form>
        <p v-if="feedback" role="status" aria-live="polite" class="rounded-xl p-3 text-sm leading-6"
           :class="feedbackSuccess ? 'bg-teal-50 text-teal-800' : 'bg-amber-50 text-amber-900'">{{ feedback }}</p>
        <Modal :show="confirmDisconnect" max-width="md" aria-labelledby="bale-disconnect-title" @close="confirmDisconnect = false">
            <div class="space-y-4 p-6">
                <h2 id="bale-disconnect-title" class="text-lg font-bold text-slate-900">قطع اتصال {{ name }}</h2>
                <p class="text-sm leading-6 text-slate-600">کد یا اتصال فعلی حذف می‌شود و ارسال‌های در انتظار برای این حساب انجام نخواهد شد.</p>
                <div class="flex gap-2">
                    <Button type="button" variant="outline" @click="confirmDisconnect = false">بازگشت</Button>
                    <Button type="button" variant="destructive" @click="disconnect">تأیید قطع اتصال</Button>
                </div>
            </div>
        </Modal>
    </section>
</template>
