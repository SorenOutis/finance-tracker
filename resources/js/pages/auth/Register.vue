<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Eye, EyeOff, ShieldCheck } from 'lucide-vue-next';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login, privacy, terms } from '@/routes';
import { store as registerStore } from '@/routes/register';

const props = defineProps<{
    providers: string[];
}>();

const showPassword = ref(false);
const showConfirmation = ref(false);
const providerLabels: Record<string, string> = {
    google: 'Google',
};
</script>

<template>
    <AuthLayout
        title="Create your account"
        :description="
            props.providers.length
                ? 'Sign up with email or Google. Verify your email, then set up your wallet.'
                : 'Start with secure access. Verify your email, then set up your wallet.'
        "
    >
        <Head title="Register" />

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
                >or register with email</span
            >
            <span class="h-px flex-1 bg-border/70" />
        </div>

        <Form
            v-bind="registerStore.form()"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="grid gap-4"
        >
            <div class="grid gap-2">
                <Label for="name">Full name</Label>
                <Input
                    id="name"
                    name="name"
                    class="h-11"
                    required
                    autofocus
                    autocomplete="name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    class="h-11"
                    required
                    autocomplete="email"
                    placeholder="you@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <div class="relative">
                    <Input
                        id="password"
                        name="password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="new-password"
                        class="h-11 pr-11"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 px-3 text-muted-foreground"
                        @click="showPassword = !showPassword"
                        :aria-label="
                            showPassword ? 'Hide password' : 'Show password'
                        "
                    >
                        <EyeOff v-if="showPassword" class="size-4" />
                        <Eye v-else class="size-4" />
                    </button>
                </div>
                <p class="text-xs text-muted-foreground">
                    Use 12+ characters with upper and lowercase letters, a
                    number, and a symbol.
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <div class="relative">
                    <Input
                        id="password_confirmation"
                        name="password_confirmation"
                        :type="showConfirmation ? 'text' : 'password'"
                        required
                        autocomplete="new-password"
                        class="h-11 pr-11"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 px-3 text-muted-foreground"
                        @click="showConfirmation = !showConfirmation"
                        :aria-label="
                            showConfirmation ? 'Hide password' : 'Show password'
                        "
                    >
                        <EyeOff v-if="showConfirmation" class="size-4" />
                        <Eye v-else class="size-4" />
                    </button>
                </div>
                <InputError :message="errors.password_confirmation" />
            </div>

            <label class="flex items-start gap-2 text-sm text-muted-foreground">
                <input
                    name="terms"
                    type="checkbox"
                    value="1"
                    required
                    class="mt-0.5 size-4 rounded border-border"
                />
                <span
                    >I agree to the
                    <TextLink :href="terms()">Terms</TextLink> and
                    <TextLink :href="privacy()">Privacy Policy</TextLink>.</span
                >
            </label>
            <InputError :message="errors.terms" />

            <Button type="submit" class="h-11 w-full" :disabled="processing">
                <Spinner v-if="processing" />
                <ShieldCheck v-else class="size-4" />
                {{ processing ? 'Creating account…' : 'Create account' }}
            </Button>
        </Form>

        <p class="mt-6 text-center text-sm text-muted-foreground">
            Already registered?
            <TextLink :href="login()" class="font-semibold">Sign in</TextLink>
        </p>
    </AuthLayout>
</template>
