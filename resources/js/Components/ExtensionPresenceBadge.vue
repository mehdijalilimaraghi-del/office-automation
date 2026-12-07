<script setup lang="ts">
import { computed } from 'vue';
import type { ExtensionPresence } from '@/lib/useExtensionPresence';
const props = defineProps<{ presence?: ExtensionPresence; disabled?: boolean }>();
const labels = { available: 'متصل', ringing: 'در حال زنگ‌خوردن', busy: 'در حال مکالمه', offline: 'قطع ارتباط', unknown: 'وضعیت نامشخص' };
const state = computed(() => props.disabled ? 'disabled' : props.presence?.state ?? 'unknown');
const colors = { available: 'bg-emerald-50 text-emerald-800', ringing: 'bg-amber-50 text-amber-800', busy: 'bg-indigo-50 text-indigo-800', offline: 'bg-slate-100 text-slate-600', unknown: 'bg-slate-100 text-slate-500', disabled: 'bg-slate-100 text-slate-500' };
const title = computed(() => props.presence?.observed_at ? `آخرین دریافت: ${new Intl.DateTimeFormat('fa-IR', { timeStyle: 'medium' }).format(new Date(props.presence.observed_at))}؛ اتصال بر اساس ثبت حساب در مرکز تلفن است.` : 'گزارش تازه‌ای از مرکز تلفن دریافت نشده است.');
</script>
<template><span :title="title" :class="colors[state]" class="inline-flex items-center gap-2 whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold"><span aria-hidden="true" class="size-1.5 rounded-full bg-current" />{{ state === 'disabled' ? 'غیرفعال در تنظیمات' : labels[state] }}</span></template>
