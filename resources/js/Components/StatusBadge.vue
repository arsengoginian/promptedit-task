<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
    waiting: {
        type: Boolean,
        default: false,
    },
});

const styles = {
    queued: 'bg-gray-100 text-gray-700',
    processing: 'bg-blue-100 text-blue-800',
    succeeded: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

const label = computed(() =>
    props.waiting ? 'waiting for a slot' : props.status,
);
const running = computed(
    () => props.status === 'queued' || props.status === 'processing',
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="styles[status]"
    >
        <span
            v-if="running"
            class="h-1.5 w-1.5 animate-pulse rounded-full bg-current"
        />
        {{ label }}
    </span>
</template>
