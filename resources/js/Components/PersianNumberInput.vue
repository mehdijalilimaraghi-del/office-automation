<script setup lang="ts">
import { ref, watch } from 'vue';
import { formatAmount, normalizeDigits, persianDigits } from '@/Utils/persianNumbers';

const props = withDefaults(defineProps<{ modelValue?: number | string | null; min?: number; max?: number; step?: number; grouped?: boolean }>(), { step: 1 });
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();
const draft = ref('');
const focused = ref(false);
watch(() => props.modelValue, value => {
    if (!focused.value) draft.value = value === null || value === undefined || value === '' ? ''
        : props.grouped ? formatAmount(value) : persianDigits(normalizeDigits(String(value)));
}, { immediate: true });
function update(event: Event) {
    const input = event.target as HTMLInputElement;
    const raw = normalizeDigits(input.value).replace(/[٬,]/g, '').replace(/٫/g, '.');
    if (!/^-?\d*(\.\d*)?$/.test(raw)) { input.value = draft.value; return; }
    draft.value = persianDigits(raw.replace('.', '٫'));
    input.value = draft.value;
    const value = raw === '' ? null : Number(raw);
    const valid = value === null || (Number.isFinite(value)
        && (props.min === undefined || value >= props.min) && (props.max === undefined || value <= props.max)
        && (Math.abs((value - (props.min ?? 0)) / props.step - Math.round((value - (props.min ?? 0)) / props.step)) < 0.000001));
    input.setCustomValidity(valid ? '' : 'عدد واردشده در بازه مجاز نیست.');
    if (valid) emit('update:modelValue', value);
}
function blur(event: FocusEvent) {
    focused.value = false;
    const input = event.target as HTMLInputElement;
    if (!input.validity.valid) return;
    if (props.modelValue !== null && props.modelValue !== undefined) {
        draft.value = props.grouped ? formatAmount(props.modelValue) : persianDigits(normalizeDigits(String(props.modelValue)));
    }
}
</script>
<template>
    <input type="text" data-persian-number inputmode="decimal" dir="ltr" :value="draft" class="font-[Vazirmatn]"
        @focus="focused = true" @input="update" @blur="blur" />
</template>
