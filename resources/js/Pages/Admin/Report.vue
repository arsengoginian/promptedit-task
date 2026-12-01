<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

// Admin view shows exact 9-decimal amounts, so they can be compared with Pixelforge 1:1.
const props = defineProps({
    filters: {
        type: Object,
        required: true,
    },
    days: {
        type: Array,
        required: true,
    },
    users: {
        type: Array,
        required: true,
    },
    total: {
        type: Object,
        required: true,
    },
    pixelforgeError: {
        type: String,
    },
});

const filters = reactive({ ...props.filters });

function apply() {
    router.get(route('admin.report'), filters, { preserveState: true });
}
</script>

<template>
    <Head title="Admin report" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Admin report
            </h2>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <form
                    class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm"
                    @submit.prevent="apply"
                >
                    <label class="text-sm">
                        <span class="block text-gray-600">From (UTC)</span>
                        <input
                            v-model="filters.start_date"
                            type="date"
                            class="rounded-md border-gray-300 text-sm"
                        />
                    </label>
                    <label class="text-sm">
                        <span class="block text-gray-600">To (UTC)</span>
                        <input
                            v-model="filters.end_date"
                            type="date"
                            class="rounded-md border-gray-300 text-sm"
                        />
                    </label>
                    <PrimaryButton>Show</PrimaryButton>
                    <p class="text-xs text-gray-500">
                        Days are UTC and by completion time, the same way
                        Pixelforge bills. "Pixelforge" is GET /v1/usage for this
                        environment's API key.
                    </p>
                </form>

                <div
                    v-if="pixelforgeError"
                    class="rounded-md bg-amber-50 p-3 text-sm text-amber-800"
                >
                    {{ pixelforgeError }}
                </div>

                <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                    <h3 class="px-4 pt-4 font-semibold text-gray-800">
                        Per day
                    </h3>
                    <table class="mt-2 min-w-full text-sm">
                        <thead
                            class="bg-gray-50 text-left text-xs uppercase text-gray-500"
                        >
                            <tr>
                                <th class="px-4 py-2">Date</th>
                                <th class="px-4 py-2 text-right">Succeeded</th>
                                <th class="px-4 py-2 text-right">Failed</th>
                                <th class="px-4 py-2 text-right">
                                    Credit spend
                                </th>
                                <th class="px-4 py-2 text-right">
                                    Provider cost
                                </th>
                                <th class="px-4 py-2 text-right">Profit</th>
                                <th class="px-4 py-2 text-right">
                                    Pixelforge /usage
                                </th>
                                <th class="px-4 py-2 text-center">Match</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y font-mono">
                            <tr v-for="day in days" :key="day.date">
                                <td class="px-4 py-2 font-sans">
                                    {{ day.date }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.succeeded }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.failed }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.charged_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.provider_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.profit_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ day.pixelforge_cost_usd ?? '—' }}
                                </td>
                                <td class="px-4 py-2 text-center font-sans">
                                    <span
                                        v-if="day.matches_pixelforge === true"
                                        class="text-green-600"
                                        >✓</span
                                    >
                                    <span
                                        v-else-if="
                                            day.matches_pixelforge === false
                                        "
                                        class="font-semibold text-red-600"
                                        >✗</span
                                    >
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot class="bg-gray-50 font-mono font-semibold">
                            <tr>
                                <td class="px-4 py-2 font-sans">Total</td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.succeeded }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.failed }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.charged_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.provider_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.profit_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ total.pixelforge_cost_usd ?? '—' }}
                                </td>
                                <td class="px-4 py-2 text-center font-sans">
                                    <span
                                        v-if="total.matches_pixelforge === true"
                                        class="text-green-600"
                                        >✓</span
                                    >
                                    <span
                                        v-else-if="
                                            total.matches_pixelforge === false
                                        "
                                        class="text-red-600"
                                        >✗</span
                                    >
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </section>

                <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                    <h3 class="px-4 pt-4 font-semibold text-gray-800">
                        Per user
                    </h3>
                    <p
                        v-if="users.length === 0"
                        class="p-4 text-sm text-gray-500"
                    >
                        No completed generations in this range.
                    </p>
                    <table v-else class="mt-2 min-w-full text-sm">
                        <thead
                            class="bg-gray-50 text-left text-xs uppercase text-gray-500"
                        >
                            <tr>
                                <th class="px-4 py-2">User</th>
                                <th class="px-4 py-2 text-right">Succeeded</th>
                                <th class="px-4 py-2 text-right">Failed</th>
                                <th class="px-4 py-2 text-right">
                                    Credit spend
                                </th>
                                <th class="px-4 py-2 text-right">
                                    Provider cost
                                </th>
                                <th class="px-4 py-2 text-right">Profit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y font-mono">
                            <tr v-for="row in users" :key="row.user.id">
                                <td class="px-4 py-2 font-sans">
                                    {{ row.user.name ?? 'Deleted user' }}
                                    <span class="block text-xs text-gray-500">{{
                                        row.user.email
                                    }}</span>
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ row.succeeded }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ row.failed }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ row.charged_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ row.provider_usd }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    {{ row.profit_usd }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
