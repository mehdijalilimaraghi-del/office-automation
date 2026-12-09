<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
const props = defineProps<{
    unit: {
        id: number;
        name: string;
        members: { id: number; name: string }[];
        delegate_ids: number[];
    };
}>();
const form = useForm({ user_ids: [...props.unit.delegate_ids] });
</script>
<template>
    <form
        class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
        @submit.prevent="
            form.put(route('email.delegates', unit.id), {
                preserveScroll: true,
            })
        "
    >
        <h3 class="font-bold text-slate-900">مسئولان ایمیل {{ unit.name }}</h3>
        <p class="mt-2 text-sm leading-7 text-slate-500">
            مدیر واحد به صندوق دسترسی دارد. افراد انتخاب‌شده نیز می‌توانند
            ایمیل‌های این واحد را بخوانند، ارسال و از سرور حذف کنند.
        </p>
        <div
            v-if="unit.members.length"
            class="my-5 grid max-h-64 gap-2 overflow-auto sm:grid-cols-2"
        >
            <label
                v-for="member in unit.members"
                :key="member.id"
                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm"
                :class="
                    form.user_ids.includes(member.id)
                        ? 'border-indigo-300 bg-indigo-50'
                        : 'border-slate-200'
                "
                ><input
                    v-model="form.user_ids"
                    type="checkbox"
                    :value="member.id"
                    class="rounded border-slate-300 text-indigo-600"
                />{{ member.name }}</label
            >
        </div>
        <p
            v-else
            class="my-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-500"
        >
            عضو فعال قابل انتخابی در این واحد وجود ندارد.
        </p>
        <p
            v-for="(error, key) in form.errors"
            :key="key"
            role="alert"
            class="my-2 text-sm text-rose-700"
        >
            {{ error }}
        </p>
        <button
            :disabled="form.processing"
            class="min-h-11 rounded-xl bg-indigo-700 px-5 text-sm font-semibold text-white disabled:opacity-50"
        >
            {{ form.processing ? 'در حال ذخیره…' : 'ذخیره مسئولان' }}
        </button>
    </form>
</template>
