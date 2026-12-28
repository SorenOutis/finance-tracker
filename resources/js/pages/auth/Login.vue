<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { privacy, register, terms } from '@/routes';
import { store as loginStore } from '@/routes/login';
import { request as passwordRequest } from '@/routes/password';

const props = defineProps<{
    status?: string;
    providers: string[];
    localBypass?: boolean;
    canResetPassword?: boolean;
    canRegister?: boolean;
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
                ? 'Sign in with email or Google. New here? Create an account.'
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

        <Form
            v-bind="loginStore.form()"
            :reset-on-error="['password']"
            v-slot="{ errors: formErrors, processing }"
            class="grid gap-4"
        >
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    class="h-11"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="you@example.com"
                />
                <InputError :message="formErrors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="props.canResetPassword"
                        :href="passwordRequest()"
                        class="text-xs"
                    >
                        Forgot password?
                    </TextLink>
                </div>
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
            v-if="props.canRegister"
            class="mt-6 text-center text-sm text-muted-foreground"
        >
            Don't have an account?
            <TextLink :href="register()" class="font-semibold"
                >Create an account</TextLink
            >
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
