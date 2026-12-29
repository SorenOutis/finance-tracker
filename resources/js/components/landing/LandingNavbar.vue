<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, Menu, Moon, Sun, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, home, login, pricing } from '@/routes';

type Props = {
    isAuthenticated: boolean;
};

defineProps<Props>();

const { resolvedAppearance, updateAppearance } = useAppearance();
const { lenis } = useSmoothScroll();

const mobileMenuOpen = ref(false);
const scrolled = ref(false);

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const goTo = (hash: string) => {
    mobileMenuOpen.value = false;

    const target = document.querySelector<HTMLElement>(hash);
    if (!target) {
        return;
    }

    if (lenis.value && !prefersReducedMotion()) {
        lenis.value.start();
        lenis.value.scrollTo(target, { duration: 1.2 });
    } else {
        target.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }
};

const handleScroll = () => {
    scrolled.value = window.scrollY > 8;
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        mobileMenuOpen.value = false;
    }
};

const handleResize = () => {
    if (window.innerWidth >= 768) {
        mobileMenuOpen.value = false;
    }
};

const toggleTheme = (event: MouseEvent) => {
    const newTheme = resolvedAppearance.value === 'dark' ? 'light' : 'dark';

    if (!document.startViewTransition) {
        updateAppearance(newTheme);
        return;
    }

    const x = event.clientX;
    const y = event.clientY;
    const endRadius = Math.hypot(
        Math.max(x, innerWidth - x),
        Math.max(y, innerHeight - y),
    );

    const transition = document.startViewTransition(() => {
        updateAppearance(newTheme);
    });

    transition.ready.then(() => {
        const clipPath = [
            `circle(0px at ${x}px ${y}px)`,
            `circle(${endRadius}px at ${x}px ${y}px)`,
        ];

        document.documentElement.animate(
            {
                clipPath:
                    newTheme === 'dark' ? [...clipPath].reverse() : clipPath,
            },
            {
                duration: 500,
                easing: 'ease-in-out',
                pseudoElement:
                    newTheme === 'dark'
                        ? '::view-transition-old(root)'
                        : '::view-transition-new(root)',
            },
        );
    });
};

watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';

    if (open) {
        lenis.value?.stop();
    } else {
        lenis.value?.start();
    }
});

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', handleResize);
    handleScroll();
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleResize);
    document.body.style.overflow = '';
});
</script>

<template>
    <header
        class="fixed inset-x-0 top-0 z-50 border-b transition-colors duration-300"
        :class="
            scrolled || mobileMenuOpen
                ? 'border-border/60 bg-background/85 backdrop-blur-xl'
                : 'border-transparent bg-transparent'
        "
    >
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-5 sm:px-8"
        >
            <Link
                :href="home()"
                class="group flex items-center gap-2.5"
                aria-label="FINORA home"
            >
                <span
                    class="flex size-9 items-center justify-center rounded-[11px] bg-white p-1.5 ring-1 ring-black/10 transition-transform duration-300 group-hover:rotate-6 dark:ring-white/15"
                >
                    <AppLogoIcon class="size-full" />
                </span>
                <span class="text-[15px] font-semibold tracking-[-0.02em]">
                    FINORA
                </span>
            </Link>

            <!-- Desktop nav -->
            <nav
                aria-label="Primary"
                class="absolute left-1/2 hidden -translate-x-1/2 items-center gap-1 md:flex"
            >
                <a
                    href="#features"
                    class="rounded-full px-3.5 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    @click.prevent="goTo('#features')"
                    >Features</a
                >
                <a
                    href="#intelligence"
                    class="rounded-full px-3.5 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    @click.prevent="goTo('#intelligence')"
                    >Intelligence</a
                >
                <a
                    href="#how-it-works"
                    class="rounded-full px-3.5 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    @click.prevent="goTo('#how-it-works')"
                    >How it works</a
                >
                <Link
                    :href="pricing()"
                    class="rounded-full px-3.5 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    >Pricing</Link
                >
            </nav>

            <!-- Desktop actions -->
            <div class="hidden items-center gap-2 md:flex">
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-full border border-border text-foreground transition-colors hover:bg-accent active:scale-95"
                    :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    @click="toggleTheme"
                >
                    <Sun v-if="resolvedAppearance === 'dark'" class="size-4" />
                    <Moon v-else class="size-4" />
                </button>

                <Link
                    :href="isAuthenticated ? dashboard() : login()"
                    class="inline-flex h-9 items-center justify-center rounded-full border border-border px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent"
                >
                    {{ isAuthenticated ? 'Open dashboard' : 'Sign in' }}
                </Link>
                <Link
                    v-if="!isAuthenticated"
                    :href="login()"
                    class="inline-flex h-9 items-center justify-center rounded-full bg-foreground px-5 text-sm font-medium text-background transition-all hover:opacity-90 active:scale-[0.97]"
                >
                    Get started free
                </Link>
            </div>

            <!-- Mobile actions -->
            <div class="flex items-center gap-2 md:hidden">
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-full border border-border text-foreground transition-colors hover:bg-accent active:scale-95"
                    :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    @click="toggleTheme"
                >
                    <Sun v-if="resolvedAppearance === 'dark'" class="size-4" />
                    <Moon v-else class="size-4" />
                </button>
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-full border border-border text-foreground transition-colors hover:bg-accent active:scale-95"
                    :aria-label="mobileMenuOpen ? 'Close menu' : 'Open menu'"
                    :aria-expanded="mobileMenuOpen"
                    aria-controls="mobile-menu"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                >
                    <X v-if="mobileMenuOpen" class="size-5" />
                    <Menu v-else class="size-5" />
                </button>
            </div>
        </div>

        <!-- Mobile menu -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="-translate-y-3 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="-translate-y-3 opacity-0"
            >
                <div
                    v-if="mobileMenuOpen"
                    id="mobile-menu"
                    class="fixed inset-x-0 top-16 bottom-0 z-40 flex flex-col justify-between overflow-y-auto border-t border-border/60 bg-background px-5 pt-4 pb-10 md:hidden"
                >
                    <nav
                        aria-label="Mobile"
                        class="flex flex-col divide-y divide-border/60"
                    >
                        <a
                            href="#features"
                            class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            @click.prevent="goTo('#features')"
                        >
                            Features
                            <ArrowUpRight
                                class="size-6 text-muted-foreground"
                            />
                        </a>
                        <a
                            href="#intelligence"
                            class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            @click.prevent="goTo('#intelligence')"
                        >
                            Intelligence
                            <ArrowUpRight
                                class="size-6 text-muted-foreground"
                            />
                        </a>
                        <a
                            href="#how-it-works"
                            class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            @click.prevent="goTo('#how-it-works')"
                        >
                            How it works
                            <ArrowUpRight
                                class="size-6 text-muted-foreground"
                            />
                        </a>
                        <Link
                            :href="pricing()"
                            class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            @click="mobileMenuOpen = false"
                        >
                            Pricing
                            <ArrowUpRight
                                class="size-6 text-muted-foreground"
                            />
                        </Link>
                    </nav>

                    <div class="space-y-4 pt-8">
                        <Link
                            :href="isAuthenticated ? dashboard() : login()"
                            class="flex h-13 w-full items-center justify-center rounded-full bg-foreground text-base font-medium text-background"
                        >
                            {{
                                isAuthenticated
                                    ? 'Open dashboard'
                                    : 'Get started free'
                            }}
                        </Link>
                        <p
                            class="text-center text-xs font-medium text-muted-foreground"
                        >
                            Free to start · Google or GitHub sign-in
                        </p>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </header>
</template>
