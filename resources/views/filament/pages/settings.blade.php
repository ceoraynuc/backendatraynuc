<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}
        <div class="mt-6 flex gap-3">
            <x-filament::button type="submit" icon="heroicon-o-check">Save settings</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="testAi" icon="heroicon-o-bolt">Save &amp; test AI</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
