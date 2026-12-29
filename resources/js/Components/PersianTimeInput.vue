<script setup lang="ts">
import { ref, watch } from 'vue';
import { normalizeDigits, persianDigits } from '@/Utils/persianNumbers';

const props = defineProps<{ modelValue: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const draft = ref('');
const focused = ref(false);
watch(() => props.modelValue, value => {
    if (!focused.value) draft.value = persianDigits(value || '');
}, { immediate: true });
function update(event: Event) {
    const input = event.target as HTMLInputElement;
    const raw = normalizeDigits(input.value).replace(/٫/g, ':');
    if (!/^\d{0,2}(:\d{0,2})?$/.test(raw)) { input.value = draft.value; return; }
    draft.value = persianDigits(raw);
    input.value = draft.value;
    emit('update:modelValue', raw);
}
function blur() {
    focused.value = false;
    const raw = normalizeDigits(draft.value);
    const match = /^(\d{1,2}):(\d{2})$/.exec(raw);
    if (match && Number(match[1]) < 24 && Number(match[2]) < 60) {
        const clock = match[1].padStart(2, '0') + ':' + match[2];
        draft.value = persianDigits(clock);
        emit('update:modelValue', clock);
    }
}
</script>
<template>
    <input type="text" data-persian-time inputmode="text" dir="ltr" placeholder="۰۸:۳۰" maxlength="5"
        pattern="(?:[۰-۱]?[۰-۹]|۲[۰-۳]):[۰-۵][۰-۹]" :value="draft" class="font-[Vazirmatn]"
        @focus="focused = true" @input="update" @blur="blur" />
</template>
