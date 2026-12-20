<div x-data>
    <flux:dropdown position="bottom" align="end">
        <flux:button variant="ghost" size="sm" square class="cursor-pointer"
            aria-label="Change appearance" data-test="appearance-menu-button">
            <flux:icon.sun variant="solid" x-show="$flux.appearance === 'light'" x-cloak class="size-5" />
            <flux:icon.moon variant="solid" x-show="$flux.appearance === 'dark'" x-cloak class="size-5" />
            <flux:icon.computer-desktop variant="solid" x-show="$flux.appearance === 'system'" x-cloak class="size-5" />
        </flux:button>
        <flux:menu>
            <flux:menu.radio.group x-model="$flux.appearance">
                @foreach (['light' => 'sun', 'dark' => 'moon', 'system' => 'computer-desktop'] as $value => $icon)
                    <flux:menu.radio :value="$value">
                        <span class="flex items-center gap-2">
                            <flux:icon :icon="$icon" variant="solid" class="size-4" />
                            {{ ucfirst($value) }}
                        </span>
                    </flux:menu.radio>
                @endforeach
            </flux:menu.radio.group>
        </flux:menu>
    </flux:dropdown>
</div>
