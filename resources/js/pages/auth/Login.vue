<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { privacy, terms } from '@/routes';
import { store as loginStore } from '@/routes/login';

const props = defineProps<{
    status?: string;
    providers: string[];
}>();

const page = usePage();
const errors = computed(
    () => page.props.errors as unknown as Record<string, string>,
);
const providerLabels: Record<string, string> = {
    google: 'Google',
    github: 'GitHub',
};
</script>

<template>
    <AuthLayout
        title="Welcome back"
        :description="
            props.providers.length
                ? 'Sign in with Google or GitHub. New here? Your account is created automatically.'
                : 'Sign in with your email and password.'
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
                <svg
                    v-else-if="provider === 'github'"
                    class="size-4.5"
                    viewBox="0 0 24 24"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        d="M12 .5a11.5 11.5 0 0 0-3.6 22.4c.6.1.8-.2.8-.6v-2c-3.2.7-3.9-1.4-3.9-1.4-.5-1.4-1.3-1.7-1.3-1.7-1-.7.1-.7.1-.7 1.1.1 1.7 1.2 1.7 1.2 1 1.7 2.7 1.2 3.4.9.1-.7.4-1.2.7-1.5-2.6-.3-5.3-1.3-5.3-5.7 0-1.3.5-2.3 1.2-3.1-.1-.3-.5-1.5.1-3.1 0 0 1-.3 3.2 1.2a11 11 0 0 1 5.8 0c2.2-1.5 3.2-1.2 3.2-1.2.6 1.6.2 2.8.1 3.1.8.8 1.2 1.8 1.2 3.1 0 4.4-2.7 5.4-5.3 5.7.4.4.8 1.1.8 2.2v3.3c0 .4.2.7.8.6A11.5 11.5 0 0 0 12 .5Z"
                    />
                </svg>
                Continue with {{ providerLabels[provider] ?? provider }}
            </a>
        </div>

        <div v-if="props.providers.length" class="my-6 flex items-center gap-3">
            <span class="h-px flex-1 bg-border/70" />
            <span
                class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                >or</span
            >
            <span class="h-px flex-1 bg-border/70" />
        </div>

        <!--
            Temporary email sign-in so the app is usable while Google
            sign-in is being set up. Remove this block once it is live.
        -->
        <Form
            v-bind="loginStore.form()"
            :reset-on-error="['password']"
            v-slot="{ errors: formErrors, processing }"
            class="grid gap-4"
        >
            <div class="grid gap-2">
                <Label htmlFor="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    class="h-11"
                    required
                    autocomplete="username"
                    placeholder="you@example.com"
                />
                <InputError :message="formErrors.email" />
            </div>

            <div class="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <Input
                    id="password"
                    type="password"
                    name="password"
                    class="h-11"
                    required
                    autocomplete="current-password"
                    placeholder="Your password"
                />
                <InputError :message="formErrors.password" />
            </div>

            <Button type="submit" class="h-11 w-full" :disabled="processing">
                <Spinner v-if="processing" />
                Sign in
            </Button>
        </Form>

        <p
            class="mt-3 text-center text-[11px] leading-relaxed text-muted-foreground"
        >
            Temporary sign-in until Google login is set up.
        </p>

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
