<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import OperationsLayout from "@/Components/OperationsLayout.vue";
import Errors from "@/Components/SalesErrors.vue";
import Pagination from "@/Components/SalesPagination.vue";
import { operationsDate, type OperationsPage } from "@/types/operations";
const props = defineProps<{
    channels: OperationsPage<{
        id: number;
        title: string;
        kind: string;
        is_archived: boolean;
        updated_at: string;
        unread: number;
    }>;
    managedChannels: Array<{ id: number; title: string }>;
    users: Array<{
        id: number;
        name: string;
        departments: Array<{ id: number; name: string }>;
    }>;
    departments: Array<{ id: number; name: string }>;
}>();
const open = ref(false);
const search = ref("");
const form = useForm({
    kind: "direct",
    title: "",
    department_id: null as number | null,
    members: [] as number[],
});
const people = computed(() =>
    props.users.filter(
        (person) =>
            person.name.includes(search.value) &&
            (!form.department_id ||
                person.departments.some(
                    (unit) => unit.id === Number(form.department_id),
                )),
    ),
);
function toggle(id: number) {
    if (form.kind === "direct") form.members = [id];
    else if (form.members.includes(id))
        form.members = form.members.filter((member) => member !== id);
    else form.members.push(id);
}
function create() {
    if (form.kind === "direct")
        form.title =
            props.users.find((person) => person.id === form.members[0])?.name ??
            "گفت‌وگوی مستقیم";
    form.post(route("operations.chat.store"));
}
</script>
<template>
    <OperationsLayout
        title="گفت‌وگوی داخلی"
        subtitle="گفت‌وگوهای مستقیم و گروهی با عضویت مشخص؛ دسترسی مدیر سامانه به تنظیمات، دسترسی خودکار به محتوای گفت‌وگو ایجاد نمی‌کند."
        ><template #actions
            ><button
                class="rounded-xl bg-indigo-600 px-4 py-3 text-sm text-white"
                @click="open = !open"
            >
                گفت‌وگوی جدید
            </button></template
        >
        <form
            v-if="open"
            class="space-y-5 rounded-2xl border bg-white p-5"
            @submit.prevent="create"
        >
            <h2 class="font-semibold">انتخاب مخاطب و اعضا</h2>
            <Errors :errors="form.errors" />
            <div class="grid gap-5 sm:grid-cols-2">
                <label class="text-sm"
                    >نوع گفت‌وگو<select
                        v-model="form.kind"
                        class="mt-2 w-full"
                        @change="
                            form.members = [];
                            form.department_id = null;
                        "
                    >
                        <option value="direct">مستقیم با یک همکار</option>
                        <option value="group">گروه کاری</option>
                    </select></label
                ><label v-if="form.kind === 'group'" class="text-sm"
                    >نام گروه<input
                        v-model="form.title"
                        required
                        maxlength="150"
                        class="mt-2 w-full" /></label
                ><label
                    v-if="form.kind === 'group' && departments.length"
                    class="text-sm"
                    >محدودکردن به واحد تحت مدیریت<select
                        v-model="form.department_id"
                        class="mt-2 w-full"
                        @change="form.members = []"
                    >
                        <option :value="null">گروه با اعضای انتخابی</option>
                        <option
                            v-for="unit in departments"
                            :key="unit.id"
                            :value="unit.id"
                        >
                            {{ unit.name }}
                        </option>
                    </select></label
                ><label class="text-sm"
                    >جست‌وجوی همکار<input
                        v-model="search"
                        type="search"
                        class="mt-2 w-full"
                /></label>
            </div>
            <div
                class="max-h-72 space-y-3 overflow-y-auto rounded-xl border p-3"
            >
                <label
                    v-for="person in people"
                    :key="person.id"
                    class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm"
                    ><input
                        :type="form.kind === 'direct' ? 'radio' : 'checkbox'"
                        :checked="form.members.includes(person.id)"
                        name="chat-member"
                        class="rounded"
                        @change="toggle(person.id)"
                    /><span
                        >{{ person.name
                        }}<small class="mt-1 block text-slate-500">{{
                            person.departments
                                .map((unit) => unit.name)
                                .join("، ")
                        }}</small></span
                    ></label
                >
                <p
                    v-if="!people.length"
                    class="py-5 text-center text-sm text-slate-500"
                >
                    همکاری با این مشخصات پیدا نشد.
                </p>
            </div>
            <p class="text-xs leading-7 text-slate-500">
                اعضایی که بعداً اضافه شوند، پیام‌های پیش از عضویت خود را
                نمی‌بینند.
            </p>
            <button
                :disabled="form.processing || !form.members.length"
                class="rounded-xl bg-indigo-600 px-5 py-3 text-sm text-white"
            >
                {{ form.processing ? "در حال ایجاد…" : "شروع گفت‌وگو" }}
            </button>
        </form>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="font-semibold">گفت‌وگوهای من</h2>
            <p
                v-if="!channels.data.length"
                class="py-10 text-center text-sm text-slate-500"
            >
                گفت‌وگویی ندارید. یک همکار یا گروه کاری انتخاب کنید.
            </p>
            <Link
                v-for="channel in channels.data"
                :key="channel.id"
                :href="route('operations.chat.show', channel.id)"
                class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border p-4 hover:bg-slate-50"
                ><div>
                    <h3 class="font-semibold">{{ channel.title }}</h3>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ channel.kind === "direct" ? "مستقیم" : "گروهی" }} ·
                        {{ operationsDate(channel.updated_at) }}
                        {{ channel.is_archived ? "· بایگانی‌شده" : "" }}
                    </p>
                </div>
                <span
                    v-if="channel.unread"
                    class="rounded-full bg-indigo-600 px-3 py-1 text-xs text-white"
                    >{{ channel.unread.toLocaleString("fa-IR") }} پیام
                    خوانده‌نشده</span
                ></Link
            ><Pagination :data="channels" />
        </section>
        <section
            v-if="managedChannels.length"
            class="rounded-2xl border bg-white p-5"
        >
            <h2 class="font-semibold">مدیریت گروه‌های واحد من</h2>
            <p class="mt-2 text-sm leading-7 text-slate-500">
                مدیریت عضویت به معنی مشاهدهٔ پیام‌های پیش از عضویت خودتان نیست.
            </p>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link
                    v-for="channel in managedChannels"
                    :key="channel.id"
                    :href="route('operations.chat.show', channel.id)"
                    class="rounded-xl border px-4 py-3 text-sm"
                    >{{ channel.title }}</Link
                >
            </div>
        </section></OperationsLayout
    >
</template>
