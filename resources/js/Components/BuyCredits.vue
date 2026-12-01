<script setup>
import { usd } from '@/lib/money';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const credits = computed(() => page.props.credits);
const buying = ref(false);

// Fake purchase: no payment, just adds credits (1 credit = $1).
function buy(amount) {
    buying.value = true;
    router.post(
        route('credits.store'),
        { amount },
        {
            preserveScroll: true,
            onFinish: () => (buying.value = false),
        },
    );
}
</script>

<template>
    <div v-if="credits" class="flex flex-wrap items-center gap-2 text-sm">
        <span class="text-gray-600">
            Balance:
            <strong class="text-gray-900">{{
                usd(credits.balance_usd)
            }}</strong>
        </span>
        <button
            v-for="amount in credits.packages_usd"
            :key="amount"
            type="button"
            :disabled="buying"
            class="rounded-md border border-indigo-200 bg-indigo-50 px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-100 disabled:opacity-50"
            @click="buy(amount)"
        >
            Buy ${{ amount }}
        </button>
    </div>
</template>
