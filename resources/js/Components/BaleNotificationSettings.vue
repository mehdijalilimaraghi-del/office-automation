<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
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
    lastPollAt: string | null;
    lastError: string | null;
    lastDelivery: string | null;
    lastAudio: string | null;
}

const props = defineProps<{ state: BaleState }>();
const bot = useForm({ bot_token: '', enabled: props.state.enabled });
const prefs = useForm({ notifications: props.state.notifications, reminders: props.state.reminders,
    calls: props.state.calls, previews: props.state.previews, voice_files: props.state.voice_files });
watch(() => props.state, (state) => {
    bot.enabled = state.enabled;
    prefs.notifications = state.notifications;
    prefs.reminders = state.reminders;
    prefs.calls = state.calls;
    prefs.previews = state.previews;
    prefs.voice_files = state.voice_files;
});
const command = computed(() => props.state.pairingCode ? `/start ${props.state.pairingCode}` : '');
const confirmDisconnect = ref(false);
const saveBot = () => bot.put(route('notifications.bale.configure'), { preserveScroll: true, onFinish: () => bot.reset('bot_token') });
const savePrefs = () => prefs.put(route('notifications.bale.preferences'), { preserveScroll: true });
watch(() => prefs.calls, (enabled) => { if (!enabled) prefs.voice_files = false; });
const pair = () => router.post(route('notifications.bale.pair'), {}, { preserveScroll: true });
const disconnect = () => router.delete(route('notifications.bale.disconnect'), { preserveScroll: true, onFinish: () => { confirmDisconnect.value = false; } });
const refresh = () => router.reload({ only: ['bale'] });
const statuses: Record<string, string> = { pending: 'در انتظار ارسال', sending: 'در حال ارسال', sent: 'ارسال شد',
    failed: 'ارسال ناموفق', unknown: 'نتیجه ارسال نامشخص', skipped: 'ارسال انجام نشد' };
const pollTime = computed(() => props.state.lastPollAt ? new Intl.DateTimeFormat('fa-IR', {
    dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Tehran',
}).format(new Date(props.state.lastPollAt)) : null);
</script>

<template>
    <section dir="rtl" class="space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="flex items-start gap-3">
            <div class="rounded-2xl bg-teal-50 p-3 text-teal-700" aria-hidden="true"><MessageCircle class="size-5" /></div>
            <div>
                <h2 class="text-lg font-bold text-slate-900">دریافت اعلان در بله</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">حساب بله خود را متصل کنید و نوع اعلان‌های دریافتی را انتخاب کنید.</p>
            </div>
        </div>

        <form v-if="state.canConfigure" class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-4" @submit.prevent="saveBot">
            <h3 class="font-bold text-slate-900">تنظیمات مدیر سامانه</h3>
            <p class="text-xs leading-6 text-slate-600">توکن ربات ساخته‌شده در BotFather بله را وارد کنید. برای حفظ توکن فعلی، فیلد را خالی بگذارید. ربات باید وب‌هوک فعال نداشته باشد.</p>
            <label class="block text-sm font-medium text-slate-700">توکن ربات
                <input v-model="bot.bot_token" name="bot_token" type="password" autocomplete="new-password" :spellcheck="false" dir="ltr" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-teal-700" />
            </label>
            <p v-if="bot.errors.bot_token" role="alert" class="text-sm text-red-700">{{ bot.errors.bot_token }}</p>
            <label class="flex items-center gap-2 text-sm"><input v-model="bot.enabled" type="checkbox" class="accent-teal-700" /> فعال‌سازی ارسال و اتصال کاربران</label>
            <p v-if="state.username" class="text-xs text-slate-600">ربات فعلی <b dir="ltr">@{{ state.username }}</b></p>
            <p v-if="state.enabled" class="text-xs text-slate-600">آخرین بررسی موفق {{ pollTime ?? 'هنوز انجام نشده است' }}</p>
            <p v-if="state.lastError" class="text-sm text-amber-700" role="status">دریافت پیام از بله ناموفق است. اتصال اینترنت و وضعیت وب‌هوک ربات را بررسی کنید.</p>
            <Button type="submit" :disabled="bot.processing">ذخیره تنظیمات ربات</Button>
        </form>

        <p v-if="!state.enabled" class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">اتصال بله هنوز توسط مدیر سامانه فعال نشده است.</p>
        <template v-else-if="!state.connected">
            <p class="text-sm leading-6 text-slate-600">ابتدا در بله گفت‌وگوی خصوصی با <b dir="ltr">@{{ state.username }}</b> را باز کنید. کد زیر را در همان گفت‌وگو بفرستید. کد تا ۱۰ دقیقه معتبر است.</p>
            <div v-if="command" class="space-y-2 rounded-xl bg-teal-50 p-4">
                <label class="block text-sm font-semibold text-teal-900">فرمان اتصال یک‌بارمصرف
                    <input :value="command" readonly dir="ltr" class="mt-2 block w-full rounded-lg border border-teal-200 bg-white px-3 py-2 text-sm" @focus="($event.target as HTMLInputElement).select()" />
                </label>
                <p class="text-xs text-teal-800">پس از ارسال فرمان، وضعیت اتصال را تازه کنید. کد را در اختیار دیگران قرار ندهید.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="button" @click="pair"><Link2 /> ساخت کد اتصال</Button>
                <Button type="button" variant="outline" @click="refresh">بررسی وضعیت اتصال</Button>
                <Button v-if="command" type="button" variant="ghost" @click="confirmDisconnect = true">لغو کد</Button>
            </div>
        </template>
        <form v-else class="space-y-4" @submit.prevent="savePrefs">
            <p class="flex items-center gap-2 text-sm font-semibold text-teal-700"><BellRing class="size-4" /> حساب بله متصل است</p>
            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-bold text-slate-800">نوع پیام‌های دریافتی</legend>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.notifications" type="checkbox" class="accent-teal-700" /> پیام‌ها و اعلان‌های سامانه</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.reminders" type="checkbox" class="accent-teal-700" /> یادآوری‌ها</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.calls" type="checkbox" class="accent-teal-700" /> تماس‌های بی‌پاسخ و پیام‌های صوتی</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.voice_files" :disabled="!prefs.calls" type="checkbox" class="accent-teal-700" /> ارسال فایل صوتی پیام‌گیر به بله</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="prefs.previews" type="checkbox" class="accent-teal-700" /> ارسال متن خلاصه اعلان به بله</label>
                <p class="text-xs leading-6 text-slate-500">با فعال‌کردن خلاصه، متن اعلان به سرویس بله ارسال می‌شود. فایل صوتی فقط با انتخاب گزینهٔ جداگانه به‌صورت پیوست ارسال می‌شود.</p>
            </fieldset>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="prefs.processing">ذخیره ترجیحات</Button>
                <Button type="button" variant="outline" @click="confirmDisconnect = true">قطع اتصال</Button>
            </div>
            <p v-if="state.lastDelivery" class="text-xs text-slate-500">آخرین وضعیت ارسال {{ statuses[state.lastDelivery] ?? 'نامشخص' }}</p>
            <p v-if="state.lastAudio" class="text-xs text-slate-500">آخرین وضعیت پیوست صوتی {{ statuses[state.lastAudio] ?? 'نامشخص' }}</p>
        </form>
        <Modal :show="confirmDisconnect" max-width="md" aria-labelledby="bale-disconnect-title" @close="confirmDisconnect = false">
            <div class="space-y-4 p-6">
                <h2 id="bale-disconnect-title" class="text-lg font-bold text-slate-900">قطع اتصال بله</h2>
                <p class="text-sm leading-6 text-slate-600">کد یا اتصال فعلی حذف می‌شود و ارسال‌های در انتظار برای این حساب انجام نخواهد شد.</p>
                <div class="flex gap-2">
                    <Button type="button" variant="outline" @click="confirmDisconnect = false">بازگشت</Button>
                    <Button type="button" variant="destructive" @click="disconnect">تأیید قطع اتصال</Button>
                </div>
            </div>
        </Modal>
    </section>
</template>
