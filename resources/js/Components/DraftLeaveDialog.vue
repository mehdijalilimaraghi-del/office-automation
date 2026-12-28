<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import Modal from '@/Components/Modal.vue';
import { FilePenLine } from '@lucide/vue';

const props = defineProps<{ show: boolean }>();
defineEmits<{ cancel: []; discard: [] }>();
const cancelButton = ref<HTMLButtonElement | null>(null);
watch(() => props.show, async show => {
    if (show) {
        await nextTick();
        cancelButton.value?.focus();
    }
});
</script>
<template>
    <Modal :show="show" max-width="md" aria-labelledby="draft-leave-title" aria-describedby="draft-leave-description" @close="$emit('cancel')">
        <section dir="rtl" class="space-y-5 p-6">
            <div class="flex items-start gap-4">
                <span class="rounded-xl bg-amber-50 p-3 text-amber-700"><FilePenLine class="h-5 w-5" aria-hidden="true" /></span>
                <div>
                    <h2 id="draft-leave-title" class="text-lg font-bold text-slate-900">تغییرات ذخیره نشده است</h2>
                    <p id="draft-leave-description" class="mt-2 text-sm leading-7 text-slate-600">با ادامه، تغییرات ذخیره‌نشده این صفحه از بین می‌رود. می‌توانید به صفحه برگردید و ابتدا آن‌ها را ذخیره کنید.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-4">
                <button ref="cancelButton" type="button" class="rounded-xl bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" @click="$emit('cancel')">بازگشت به صفحه</button>
                <button type="button" class="rounded-xl border border-rose-200 px-5 py-2.5 text-sm font-semibold text-rose-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" @click="$emit('discard')">صرف‌نظر و ادامه</button>
            </div>
        </section>
    </Modal>
</template>
