<script setup>
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { usd } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, watch } from 'vue';

const props = defineProps({
    // Paginated GenerationResource collection: { data, links, meta }
    generations: {
        type: Object,
        required: true,
    },
});

const items = computed(() => props.generations.data);
const hasRunning = computed(() =>
    items.value.some((g) => g.status === 'queued' || g.status === 'processing'),
);

// Live status: while anything is queued/processing, reload just this prop every 3 seconds.
// (Polling keeps the stack simple; broadcasting would also work but needs Reverb/Pusher.)
let timer = null;

function startPolling() {
    stopPolling();
    timer = setInterval(() => {
        router.reload({
            only: ['generations', 'credits'],
            preserveScroll: true,
        });
    }, 3000);
}

function stopPolling() {
    clearInterval(timer);
    timer = null;
}

watch(hasRunning, (running) => (running ? startPolling() : stopPolling()), {
    immediate: true,
});
onBeforeUnmount(stopPolling);

function formatDate(iso) {
    return iso ? new Date(iso).toLocaleString() : '—';
}
</script>

<template>
    <Head title="History" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Your generations
                </h2>
                <span v-if="hasRunning" class="text-sm text-gray-500"
                    >Updating live…</span
                >
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
                <div
                    v-if="items.length === 0"
                    class="rounded-lg bg-white p-10 text-center shadow-sm"
                >
                    <p class="text-gray-600">No generations yet.</p>
                    <Link
                        :href="route('generations.create')"
                        class="mt-2 inline-block text-indigo-600 hover:underline"
                    >
                        Create your first image
                    </Link>
                </div>

                <article
                    v-for="g in items"
                    :key="g.id"
                    class="flex flex-col gap-4 rounded-lg bg-white p-4 shadow-sm sm:flex-row"
                >
                    <div
                        class="flex h-40 w-full shrink-0 items-center justify-center overflow-hidden rounded-md bg-gray-100 sm:w-40"
                    >
                        <a
                            v-if="g.image_url"
                            :href="g.image_url"
                            target="_blank"
                            rel="noopener"
                        >
                            <img
                                :src="g.image_url"
                                :alt="g.prompt"
                                class="h-40 w-40 object-cover"
                                loading="lazy"
                            />
                        </a>
                        <span
                            v-else-if="g.image_expired"
                            class="px-2 text-center text-xs text-gray-500"
                            >Image link expired</span
                        >
                        <span
                            v-else-if="g.status === 'failed'"
                            class="text-xs text-gray-400"
                            >No image</span
                        >
                        <span v-else class="animate-pulse text-xs text-gray-400"
                            >Generating…</span
                        >
                    </div>

                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusBadge
                                :status="g.status"
                                :waiting="g.waiting_to_submit"
                            />
                            <span class="text-xs text-gray-500"
                                >#{{ g.id }} · {{ g.size }} ·
                                {{ g.quality }}</span
                            >
                            <span class="text-xs text-gray-400">{{
                                formatDate(g.created_at)
                            }}</span>
                        </div>

                        <p class="break-words text-sm text-gray-900">
                            {{ g.prompt }}
                        </p>

                        <p
                            v-if="g.reference_images.length"
                            class="text-xs text-gray-500"
                        >
                            {{ g.reference_images.length }} reference image(s)
                        </p>

                        <p
                            v-if="g.status === 'failed'"
                            class="rounded-md bg-red-50 p-2 text-sm text-red-700"
                        >
                            {{
                                g.error_message || 'The generation failed.'
                            }}
                            You were not charged.
                        </p>
                    </div>

                    <dl class="w-full shrink-0 space-y-1 text-sm sm:w-56">
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Estimated (max)</dt>
                            <dd class="text-gray-700">
                                {{ usd(g.estimated_max_usd) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Actual cost</dt>
                            <dd class="font-semibold text-gray-900">
                                <template v-if="g.charged_usd !== null">{{
                                    usd(g.charged_usd)
                                }}</template>
                                <span v-else class="font-normal text-gray-400"
                                    >when finished</span
                                >
                            </dd>
                        </div>
                        <div v-if="g.tokens" class="pt-1 text-xs text-gray-400">
                            {{ g.tokens.text }} text ·
                            {{ g.tokens.image }} image ·
                            {{ g.tokens.output }} output ·
                            {{ g.tokens.reasoning }} reasoning tokens
                        </div>
                    </dl>
                </article>

                <nav
                    v-if="generations.meta && generations.meta.last_page > 1"
                    class="flex flex-wrap gap-1"
                >
                    <template
                        v-for="link in generations.meta.links"
                        :key="link.label"
                    >
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="rounded border px-3 py-1 text-sm"
                            :class="
                                link.active
                                    ? 'border-indigo-500 bg-indigo-50 text-indigo-700'
                                    : 'bg-white text-gray-700'
                            "
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="rounded border px-3 py-1 text-sm text-gray-300"
                            v-html="link.label"
                        />
                    </template>
                </nav>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
