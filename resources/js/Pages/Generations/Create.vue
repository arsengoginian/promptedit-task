<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { usd } from '@/lib/money';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    sizes: {
        type: Array,
        required: true,
    },
    qualities: {
        type: Array,
        required: true,
    },
    limits: {
        type: Object,
        required: true,
    },
    markupPercent: {
        type: Number,
        required: true,
    },
});

const page = usePage();

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [''],
});

const sizeLabels = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

// ---- Live estimate (computed on the server; recomputed again when submitting) ----
const estimate = ref(null);
const estimateError = ref(null);
const estimating = ref(false);
let timer = null;
let requestId = 0;

function refreshEstimate() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        if (form.prompt.trim() === '') {
            estimate.value = null;
            return;
        }
        const id = ++requestId;
        estimating.value = true;
        try {
            const { data } = await window.axios.post(
                route('generations.estimate'),
                form.data(),
            );
            if (id === requestId) {
                estimate.value = data;
                estimateError.value = null;
            }
        } catch (error) {
            if (id === requestId) {
                estimate.value = null;
                estimateError.value =
                    error.response?.status === 422
                        ? Object.values(
                              error.response.data.errors ?? {},
                          )[0]?.[0]
                        : (error.response?.data?.message ??
                          'Could not calculate the price right now.');
            }
        } finally {
            if (id === requestId) estimating.value = false;
        }
    }, 350);
}

watch(
    () => [form.prompt, form.size, form.quality, [...form.reference_images]],
    refreshEstimate,
);
// After "Buy credits" the balance changes, so "can you afford it?" must be re-checked.
watch(() => page.props.credits?.balance_usd, refreshEstimate);

const promptLength = computed(() => [...form.prompt].length); // characters, not UTF-16 units
const canSubmit = computed(
    () =>
        !form.processing &&
        form.prompt.trim() !== '' &&
        estimate.value?.can_afford !== false,
);

function addReference() {
    if (form.reference_images.length < props.limits.reference_images)
        form.reference_images.push('');
}

function removeReference(index) {
    form.reference_images.splice(index, 1);
    if (form.reference_images.length === 0) form.reference_images.push('');
}

function submit() {
    form.post(route('generations.store'), {
        onSuccess: () => form.reset('prompt'),
    });
}
</script>

<template>
    <Head title="Generate" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Generate an image
            </h2>
        </template>

        <div class="py-8">
            <div
                class="mx-auto grid max-w-7xl gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8"
            >
                <form
                    class="space-y-6 rounded-lg bg-white p-6 shadow-sm lg:col-span-2"
                    @submit.prevent="submit"
                >
                    <div>
                        <InputLabel for="prompt" value="Prompt" />
                        <textarea
                            id="prompt"
                            v-model="form.prompt"
                            rows="5"
                            :maxlength="limits.prompt"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            placeholder="A lighthouse on a cliff at dusk, oil painting"
                        />
                        <div
                            class="mt-1 flex justify-between text-xs text-gray-500"
                        >
                            <span
                                >Test keywords: [fail], [slow], [duplicate],
                                [blocked], [overloaded], [succeed]</span
                            >
                            <span
                                >{{ promptLength }} / {{ limits.prompt }}</span
                            >
                        </div>
                        <InputError
                            class="mt-2"
                            :message="form.errors.prompt"
                        />
                    </div>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <fieldset>
                            <legend
                                class="block text-sm font-medium text-gray-700"
                            >
                                Size
                            </legend>
                            <div class="mt-2 space-y-2">
                                <label
                                    v-for="size in sizes"
                                    :key="size"
                                    class="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        v-model="form.size"
                                        type="radio"
                                        :value="size"
                                        class="text-indigo-600"
                                    />
                                    {{ sizeLabels[size] ?? size }}
                                    <span class="text-gray-500">{{
                                        size
                                    }}</span>
                                </label>
                            </div>
                            <InputError
                                class="mt-2"
                                :message="form.errors.size"
                            />
                        </fieldset>

                        <fieldset>
                            <legend
                                class="block text-sm font-medium text-gray-700"
                            >
                                Quality
                            </legend>
                            <div class="mt-2 space-y-2">
                                <label
                                    v-for="quality in qualities"
                                    :key="quality"
                                    class="flex items-center gap-2 text-sm capitalize"
                                >
                                    <input
                                        v-model="form.quality"
                                        type="radio"
                                        :value="quality"
                                        class="text-indigo-600"
                                    />
                                    {{ quality }}
                                </label>
                            </div>
                            <InputError
                                class="mt-2"
                                :message="form.errors.quality"
                            />
                        </fieldset>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <InputLabel value="Reference images (optional)" />
                            <SecondaryButton
                                v-if="
                                    form.reference_images.length <
                                    limits.reference_images
                                "
                                @click="addReference"
                            >
                                Add URL
                            </SecondaryButton>
                        </div>
                        <div
                            v-for="(url, index) in form.reference_images"
                            :key="index"
                            class="mt-2 flex gap-2"
                        >
                            <div class="flex-1">
                                <TextInput
                                    v-model="form.reference_images[index]"
                                    type="url"
                                    class="block w-full"
                                    placeholder="https://example.com/reference.png"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="
                                        form.errors[`reference_images.${index}`]
                                    "
                                />
                            </div>
                            <SecondaryButton @click="removeReference(index)">
                                Remove
                            </SecondaryButton>
                        </div>
                        <InputError
                            class="mt-2"
                            :message="form.errors.reference_images"
                        />
                    </div>

                    <InputError :message="form.errors.credits" />

                    <PrimaryButton
                        :disabled="!canSubmit"
                        :class="{ 'opacity-50': !canSubmit }"
                    >
                        {{ form.processing ? 'Submitting…' : 'Generate' }}
                    </PrimaryButton>
                </form>

                <aside class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                    <h3
                        class="text-sm font-semibold uppercase tracking-wide text-gray-500"
                    >
                        Estimated cost
                    </h3>

                    <p v-if="!form.prompt.trim()" class="text-sm text-gray-500">
                        Type a prompt to see the price.
                    </p>
                    <p v-else-if="estimateError" class="text-sm text-red-600">
                        {{ estimateError }}
                    </p>

                    <template v-else-if="estimate">
                        <p
                            class="text-3xl font-semibold text-gray-900"
                            :class="{ 'opacity-50': estimating }"
                        >
                            {{ usd(estimate.charge_min_usd) }} –
                            {{ usd(estimate.charge_max_usd) }}
                        </p>
                        <p class="text-sm text-gray-600">
                            You pay the <strong>actual</strong> cost once the
                            image is done. Prompt length and the model's
                            "reasoning" are only known afterwards, which is why
                            this is a range. We reserve the maximum from your
                            balance and refund the difference.
                            <strong>Failed generations are free.</strong>
                        </p>

                        <dl
                            class="space-y-1 border-t pt-3 text-xs text-gray-500"
                        >
                            <div class="flex justify-between">
                                <dt>Prompt tokens</dt>
                                <dd>
                                    {{ estimate.tokens.text.min }}–{{
                                        estimate.tokens.text.max
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>Reference image tokens</dt>
                                <dd>{{ estimate.tokens.image }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>Output tokens</dt>
                                <dd>{{ estimate.tokens.output }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>Reasoning tokens</dt>
                                <dd>
                                    {{ estimate.tokens.reasoning.min }}–{{
                                        estimate.tokens.reasoning.max
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>Includes service fee</dt>
                                <dd>{{ markupPercent }}%</dd>
                            </div>
                        </dl>

                        <div
                            v-if="!estimate.can_afford"
                            class="rounded-md bg-amber-50 p-3 text-sm text-amber-800"
                        >
                            Your balance ({{ usd(estimate.balance_usd) }})
                            doesn't cover the maximum price. Buy credits using
                            the buttons at the top of the page.
                        </div>
                    </template>
                    <p v-else class="text-sm text-gray-500">Calculating…</p>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
