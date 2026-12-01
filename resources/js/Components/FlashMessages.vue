<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
</script>

<template>
    <div
        v-if="flash.success || flash.error"
        class="mx-auto mt-6 max-w-7xl px-4 sm:px-6 lg:px-8"
    >
        <div
            v-if="flash.success"
            class="rounded-md bg-green-50 p-3 text-sm text-green-800"
        >
            {{ flash.success }}
        </div>
        <div
            v-if="flash.error"
            class="rounded-md bg-red-50 p-3 text-sm text-red-800"
        >
            {{ flash.error }}
        </div>
    </div>
</template>
