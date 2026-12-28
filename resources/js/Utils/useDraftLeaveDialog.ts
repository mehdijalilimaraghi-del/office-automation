import { router } from '@inertiajs/vue3';
import type { PendingVisit } from '@inertiajs/core';
import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';

/** Confirm Inertia navigation only when the page contains actual unsaved edits. */
export function useDraftLeaveDialog(dirty: () => boolean, onDiscard?: () => void) {
    const pending = shallowRef<PendingVisit | null>(null);
    const showing = ref(false);
    let replaying = false;
    let unsubscribe: (() => void) | undefined;

    function beforeUnload(event: BeforeUnloadEvent) {
        if (dirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    }

    onMounted(() => {
        window.addEventListener('beforeunload', beforeUnload);
        unsubscribe = router.on('before', event => {
            const visit = event.detail.visit;
            if (replaying || visit.method !== 'get' || visit.prefetch || !dirty()) return;
            if (!showing.value) {
                pending.value = visit;
                showing.value = true;
            }
            return false;
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', beforeUnload);
        unsubscribe?.();
    });

    function cancel() {
        showing.value = false;
        pending.value = null;
    }

    function discard() {
        const visit = pending.value;
        cancel();
        if (!visit) return;
        onDiscard?.();
        replaying = true;
        try {
            router.visit(visit.url, visit);
        } finally {
            replaying = false;
        }
    }

    return { showing, cancel, discard };
}
