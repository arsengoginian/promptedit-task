<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
});

const steps = [
    {
        title: 'Describe it',
        text: 'Write a prompt, pick a size and quality, and optionally add up to 4 reference images.',
    },
    {
        title: 'See the price first',
        text: 'Before you submit, you see the cost range for your exact prompt and settings.',
    },
    {
        title: 'Pay the actual cost',
        text: 'When the image is ready you pay what it really cost. Anything above that is refunded to your balance.',
    },
];

const promises = [
    'Failed generations are always free.',
    'One simple fee: the image cost plus 25%.',
    'Live status from queued to done, with the full cost breakdown.',
    'Your images are kept in your history, even after the provider link expires.',
];
</script>

<template>
    <Head title="Welcome" />

    <div class="min-h-screen bg-gray-100">
        <header class="border-b border-gray-100 bg-white">
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8"
            >
                <Link href="/" class="flex items-center gap-2">
                    <ApplicationLogo
                        class="block h-9 w-auto fill-current text-gray-800"
                    />
                    <span class="font-semibold text-gray-800">
                        Image Generator
                    </span>
                </Link>

                <nav v-if="canLogin" class="flex items-center gap-2 text-sm">
                    <Link
                        v-if="$page.props.auth.user"
                        :href="route('generations.create')"
                        class="rounded-md bg-gray-800 px-4 py-2 font-semibold uppercase tracking-widest text-white hover:bg-gray-700"
                    >
                        Open generator
                    </Link>
                    <template v-else>
                        <Link
                            :href="route('login')"
                            class="rounded-md px-3 py-2 text-gray-600 hover:text-gray-900"
                        >
                            Log in
                        </Link>
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            class="rounded-md bg-gray-800 px-4 py-2 font-semibold uppercase tracking-widest text-white hover:bg-gray-700"
                        >
                            Sign up
                        </Link>
                    </template>
                </nav>
            </div>
        </header>

        <main>
            <section
                class="mx-auto max-w-7xl px-4 py-16 text-center sm:px-6 lg:px-8"
            >
                <h1
                    class="text-4xl font-bold tracking-tight text-gray-900 sm:text-5xl"
                >
                    Turn a prompt into an image.
                </h1>
                <p class="mx-auto mt-4 max-w-2xl text-lg text-gray-600">
                    Generate images in seconds and always know what you pay: see
                    the price before you start, pay the actual cost when it is
                    done, and nothing when it fails.
                </p>
                <div class="mt-8 flex justify-center gap-3">
                    <Link
                        :href="
                            $page.props.auth.user
                                ? route('generations.create')
                                : route('register')
                        "
                        class="rounded-md bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                    >
                        {{
                            $page.props.auth.user
                                ? 'Create an image'
                                : 'Get started'
                        }}
                    </Link>
                    <Link
                        v-if="$page.props.auth.user"
                        :href="route('generations.index')"
                        class="rounded-md border border-gray-300 bg-white px-6 py-3 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50"
                    >
                        View history
                    </Link>
                </div>
            </section>

            <section class="mx-auto max-w-7xl px-4 pb-12 sm:px-6 lg:px-8">
                <h2
                    class="text-center text-sm font-semibold uppercase tracking-wide text-gray-500"
                >
                    How it works
                </h2>
                <ol class="mt-6 grid gap-6 md:grid-cols-3">
                    <li
                        v-for="(step, index) in steps"
                        :key="step.title"
                        class="rounded-lg bg-white p-6 shadow-sm"
                    >
                        <span
                            class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-50 text-sm font-semibold text-indigo-700"
                        >
                            {{ index + 1 }}
                        </span>
                        <h3 class="mt-4 font-semibold text-gray-900">
                            {{ step.title }}
                        </h3>
                        <p class="mt-2 text-sm text-gray-600">
                            {{ step.text }}
                        </p>
                    </li>
                </ol>
            </section>

            <section class="mx-auto max-w-7xl px-4 pb-16 sm:px-6 lg:px-8">
                <div class="rounded-lg bg-white p-8 shadow-sm">
                    <h2 class="text-xl font-semibold text-gray-900">
                        Honest pricing
                    </h2>
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                        <li
                            v-for="promise in promises"
                            :key="promise"
                            class="flex gap-2 text-sm text-gray-700"
                        >
                            <span class="text-green-600">✓</span>
                            {{ promise }}
                        </li>
                    </ul>
                </div>
            </section>
        </main>
    </div>
</template>
