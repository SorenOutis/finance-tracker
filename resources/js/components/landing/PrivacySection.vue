<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Bot, Lock, ShieldCheck, SlidersHorizontal } from 'lucide-vue-next';
import { privacy, terms } from '@/routes';

const practices = [
    {
        title: 'Your records stay yours',
        description:
            'Every query is scoped to your account. Wallets, transactions and conversations are never shared across users.',
        icon: Lock,
    },
    {
        title: 'AI is optional',
        description:
            'Without a provider key the copilot answers with local calculations only. Add a key in settings when you want AI-generated wording.',
        icon: Bot,
    },
    {
        title: 'Secure access',
        description:
            'Hashed passwords, optional two-factor authentication, email verification and a transaction PIN for sensitive actions.',
        icon: ShieldCheck,
    },
    {
        title: "You're in control",
        description:
            'Currency, exchange rates, AI endpoint and daily message limits are configured per account - and can be changed any time.',
        icon: SlidersHorizontal,
    },
];
</script>

<template>
    <section class="py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-14">
                <div data-reveal>
                    <p
                        class="text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Privacy & security
                    </p>
                    <h2
                        class="mt-3 text-2xl font-semibold tracking-[-0.02em] sm:text-3xl"
                    >
                        Built to be trusted with the details.
                    </h2>
                    <p
                        class="mt-3 text-[13px] leading-relaxed text-muted-foreground"
                    >
                        We only state what the application actually does. For
                        the full picture, read the
                        <Link
                            :href="privacy()"
                            class="font-semibold text-foreground underline underline-offset-4 hover:text-landing-accent"
                            >privacy policy</Link
                        >
                        and
                        <Link
                            :href="terms()"
                            class="font-semibold text-foreground underline underline-offset-4 hover:text-landing-accent"
                            >terms of service</Link
                        >.
                    </p>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <div
                        v-for="(practice, index) in practices"
                        :key="practice.title"
                        class="rounded-2xl border border-border/60 bg-card p-4"
                        data-reveal
                        :data-reveal-delay="index * 0.05"
                    >
                        <component
                            :is="practice.icon"
                            class="size-4 text-landing-accent"
                            :stroke-width="1.75"
                        />
                        <p class="mt-2.5 text-[12px] font-bold">
                            {{ practice.title }}
                        </p>
                        <p
                            class="mt-1 text-[11px] leading-relaxed text-muted-foreground"
                        >
                            {{ practice.description }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
