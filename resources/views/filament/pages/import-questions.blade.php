<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">1. Upload</x-slot>
        <x-slot name="description">
            Columns: subject, topic, difficulty, stem, option_a … option_e, correct (A–E), explanation, tags, entry_tests (e.g. NUST NET;ECAT), has_latex, status.
            Unknown topics are created under the subject. Duplicates of existing questions are rejected.
        </x-slot>
        <form wire:submit="validateFile">
            {{ $this->form }}
            <div class="mt-4 flex gap-3">
                <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">Validate &amp; preview</x-filament::button>
                <x-filament::button color="gray" wire:click="downloadTemplate" type="button" icon="heroicon-o-arrow-down-tray">Download template</x-filament::button>
            </div>
        </form>
    </x-filament::section>

    @if (count($preview))
        <x-filament::section>
            <x-slot name="heading">2. Preview ({{ count($preview) }} rows · {{ $this->getValidCount() }} valid)</x-slot>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b border-gray-200 dark:border-white/10">
                            <th class="p-2">Line</th><th class="p-2">Subject / topic</th><th class="p-2">Question</th>
                            <th class="p-2">Options</th><th class="p-2">Key</th><th class="p-2">Diff.</th><th class="p-2">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($preview as $row)
                            <tr class="border-b border-gray-100 dark:border-white/5 align-top {{ count($row['errors']) ? 'bg-danger-50 dark:bg-danger-500/10' : '' }}">
                                <td class="p-2">{{ $row['line'] }}</td>
                                <td class="p-2">{{ $row['data']['subject'] }}<br><span class="text-gray-500">{{ $row['data']['topic'] }}</span></td>
                                <td class="p-2 max-w-md">{{ \Illuminate\Support\Str::limit($row['data']['stem'], 140) }}</td>
                                <td class="p-2">
                                    @foreach ($row['data']['options'] as $o)
                                        <div>{{ $o['key'] }}) {{ \Illuminate\Support\Str::limit($o['text'], 40) }}</div>
                                    @endforeach
                                </td>
                                <td class="p-2 font-semibold">{{ $row['data']['correct_option'] }}</td>
                                <td class="p-2">{{ $row['data']['difficulty'] }}</td>
                                <td class="p-2">
                                    @forelse ($row['errors'] as $e)
                                        <div class="text-danger-600 dark:text-danger-400">✕ {{ $e }}</div>
                                    @empty
                                        <div class="text-success-600 dark:text-success-400">✓ Ready</div>
                                    @endforelse
                                    @foreach ($row['warnings'] as $w)
                                        <div class="text-warning-600 dark:text-warning-400">! {{ $w }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                <x-filament::button wire:click="importValid" icon="heroicon-o-arrow-up-tray" :disabled="$this->getValidCount() === 0">
                    Import {{ $this->getValidCount() }} valid rows
                </x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
