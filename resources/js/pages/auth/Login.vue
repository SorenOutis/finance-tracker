<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import TextLink from '@/components/TextLink.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { privacy, terms } from '@/routes';

const props = defineProps<{
    status?: string;
    providers: string[];
    localBypass?: boolean;
}>();

const page = usePage();
const errors = computed(
    () => page.props.errors as unknown as Record<string, string>,
);
const providerLabels: Record<string, string> = {
    google: 'Google',
};
</script>

<template>
    <AuthLayout
        title="Welcome back"
        :description="
            props.providers.length
                ? 'Sign in with Google. New here? Your account is created automatically.'
                : 'Google sign-in is not set up on this server yet.'
        "
    >
        <Head title="Sign in" />

        <div
            v-if="status"
            class="mb-5 rounded-xl bg-primary/10 p-3 text-center text-sm text-primary"
        >
            {{ status }}
        </div>

        <div
            v-if="errors.social"
            class="mb-5 rounded-xl border border-destructive/30 bg-destructive/10 p-3 text-center text-sm font-medium text-destructive"
            role="alert"
        >
            {{ errors.social }}
        </div>

        <div v-if="props.providers.length" class="grid gap-3">
            <a
                v-for="provider in props.providers"
                :key="provider"
                :href="`/auth/${provider}/redirect`"
                :aria-label="`Continue with ${providerLabels[provider] ?? provider}`"
                class="flex h-12 w-full items-center justify-center gap-2.5 rounded-xl border border-border/70 bg-background px-4 text-sm font-bold text-foreground transition-colors hover:border-primary/40 hover:bg-muted active:scale-[0.99]"
            >
                <svg
                    v-if="provider === 'google'"
                    class="size-4.5"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path
                        fill="#EA4335"
                        d="M12 10.2v3.9h5.5a4.7 4.7 0 0 1-2 3.1l3.2 2.5c1.9-1.7 3-4.3 3-7.3 0-.7-.1-1.4-.2-2H12Z"
                    />
                    <path
                        fill="#34A853"
                        d="M6.6 14.3 5.9 15l-2.6 2A9 9 0 0 0 12 21c2.4 0 4.5-.8 6-2.2l-3.2-2.5c-.8.6-1.9.9-2.8.9-2.3 0-4.3-1.5-5-3.6l-.4-.3Z"
                    />
                    <path
                        fill="#4285F4"
                        d="M12 21c2.4 0 4.5-.8 6-2.2l-3.2-2.5c-.8.6-1.9.9-2.8.9-2.3 0-4.3-1.5-5-3.6l-3.3 2.5A9 9 0 0 0 12 21Z"
                    />
                    <path
                        fill="#FBBC05"
                        d="M7 13.6a5.4 5.4 0 0 1 0-3.4L3.7 7.7a9 9 0 0 0 0 8.1L7 13.6Z"
                    />
                    <path
                        fill="#EA4335"
                        d="M12 6.6c1.3 0 2.5.5 3.4 1.4l2.6-2.6A9 9 0 0 0 3.7 7.7L7 10.2c.8-2.1 2.7-3.6 5-3.6Z"
                    />
                </svg>
                Continue with {{ providerLabels[provider] ?? provider }}
            </a>
        </div>

        <p
            v-else
            class="rounded-xl border border-border/70 bg-muted/40 p-4 text-center text-sm text-muted-foreground"
        >
            Google sign-in is not set up on this server yet.
        </p>

        <div v-if="props.localBypass" class="mt-6 grid gap-3">
            <p
                class="text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Local development only
            </p>
            <div class="grid grid-cols-2 gap-3">
                <Link
                    href="/local/login"
                    method="post"
                    as="button"
                    class="flex h-11 w-full items-center justify-center rounded-xl border border-border/70 bg-background px-4 text-sm font-bold text-foreground transition-colors hover:border-primary/40 hover:bg-muted active:scale-[0.99]"
                >
                    Login
                </Link>
                <Link
                    href="/local/register"
                    method="post"
                    as="button"
                    class="flex h-11 w-full items-center justify-center rounded-xl border border-border/70 bg-background px-4 text-sm font-bold text-foreground transition-colors hover:border-primary/40 hover:bg-muted active:scale-[0.99]"
                >
                    Register
                </Link>
            </div>
        </div>

        <p
            class="mt-6 text-center text-xs leading-relaxed text-muted-foreground"
        >
            By continuing, you agree to our
            <TextLink :href="terms()" class="font-semibold">Terms</TextLink>
            and
            <TextLink :href="privacy()" class="font-semibold"
                >Privacy Policy</TextLink
            >.
        </p>
    </AuthLayout>
</template>
