@props(['label', 'picker' => false, 'inputId' => null])

<div {{ $attributes->class('flex min-w-0 items-center gap-1.5 text-compact-table') }}>
    <label for="{{ $inputId ?? 'pcare-'.\Illuminate\Support\Str::slug($label) }}" class="shrink-0 font-medium text-workspace-secondary dark:text-zinc-300">{{ $label }}</label>
    <div class="flex min-w-0 flex-1 items-center gap-1">
        {{ $slot }}
        @if ($picker)
            <flux:button type="button" size="xs" icon="paper-clip" variant="ghost" :aria-label="'Pilih '.$label" disabled class="shrink-0" />
        @endif
    </div>
</div>
