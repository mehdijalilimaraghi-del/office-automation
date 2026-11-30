<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
const page = usePage();
function canFax(): boolean { const auth = page.props.auth as { abilities?: Record<string, boolean> } | undefined; return Boolean(auth?.abilities?.telephony_fax); }
withDefaults(defineProps<{ active: 'modems' | 'extensions' | 'ivr' | 'devices' | 'calls' | 'directory' | 'unit' | 'scenarios' | 'fax'; manage?: boolean; assign?: boolean }>(), { manage: true, assign: false });
const items = [
    { key: 'calls', title: 'سوابق و پیام‌ها', route: 'telephony.calls.index' },
    { key: 'unit', title: 'تلفن واحدهای من', route: 'telephony.unit-settings' },
    { key: 'modems', title: 'خط و مودم', route: 'telephony.index' },
    { key: 'devices', title: 'اتصال کامپیوتر', route: 'telephony.devices.index' },
    { key: 'extensions', title: 'داخلی‌ها', route: 'telephony.extensions.index' },
    { key: 'ivr', title: 'راهنمای صوتی', route: 'telephony.ivr' },
    { key: 'scenarios', title: 'سناریوها و صداها', route: 'telephony.scenarios' },
];
</script>
<template>
<nav aria-label="بخش‌های تلفن سازمانی" class="flex flex-wrap gap-2 rounded-2xl border bg-white p-2">
    <Link v-if="manage || canFax()" :href="route('telephony.faxes.index')" class="rounded-xl px-5 py-3 text-sm font-semibold" :class="active === 'fax' ? 'bg-indigo-700 text-white' : 'text-slate-600 hover:bg-slate-100'">فکس‌های دبیرخانه</Link>
    <Link :href="route('telephony.directory')" class="rounded-xl px-5 py-3 text-sm font-semibold" :class="route().current('telephony.directory') ? 'bg-indigo-700 text-white' : 'text-slate-600 hover:bg-slate-100'">دفتر تلفن</Link>
    <template v-for="item in items" :key="item.key"><Link v-if="item.key === 'calls' || manage || (item.key === 'unit' && assign)" :href="route(item.route)" :aria-current="active === item.key ? 'page' : undefined" class="rounded-xl px-5 py-3 text-sm font-semibold" :class="active === item.key ? 'bg-indigo-700 text-white' : 'text-slate-600 hover:bg-slate-100'">{{ item.title }}</Link></template>
</nav>
</template>
