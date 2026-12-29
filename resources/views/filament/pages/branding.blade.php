<x-filament-panels::page>
    <x-filament::section
        heading="Site logo"
        description="Upload the logo shown across the app: sidebar, header, landing page, auth pages and browser tab."
    >
        <div class="flex flex-wrap items-center gap-6">
            <div
                class="flex size-20 items-center justify-center rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10"
            >
                <img
                    src="{{ $logoUrl }}"
                    alt="FINORA logo preview"
                    class="size-full object-contain"
                >
            </div>
            <div class="text-sm text-gray-600 dark:text-gray-300">
                <p class="font-medium text-gray-950 dark:text-white">
                    {{ $hasCustomLogo ? 'Custom logo is active' : 'Default logo is active' }}
                </p>
                <p class="mt-1">
                    PNG, JPG, WebP or SVG. Up to 2 MB.
                </p>
            </div>
        </div>

        <form wire:submit="save" class="mt-6 space-y-6">
            {{ $this->form }}

            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button type="submit">
                    Save logo
                </x-filament::button>

                @if ($hasCustomLogo)
                    <x-filament::button
                        type="button"
                        color="gray"
                        wire:click="removeLogo"
                        wire:confirm="Remove the uploaded logo and use the default again?"
                    >
                        Remove logo
                    </x-filament::button>
                @endif
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
