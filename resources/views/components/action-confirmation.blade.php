@props([
    'headingId',
    'heading',
    'confirmLabel',
    'confirmAction' => null,
    'confirmExpression' => null,
    'cancelAction' => null,
    'cancelId' => null,
    'danger' => false,
    'note' => null,
    'error' => null,
])

<div {{ $attributes->class('space-y-3') }}>
    <div class="flex items-center gap-2.5">
        <span @class([
            'grid size-8 shrink-0 place-items-center rounded-lg',
            'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => $danger,
            'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => ! $danger,
        ])>
            <flux:icon :name="$danger ? 'trash' : 'pencil-square'" class="size-4" />
        </span>
        <h2 id="{{ $headingId }}" class="text-section-title font-semibold text-slate-900 dark:text-white">{{ $heading }}</h2>
    </div>

    <div class="space-y-1 text-xs leading-relaxed text-slate-700 dark:text-zinc-200">
        <p>{{ $slot }}</p>
        @if ($note)
            <p class="text-compact-table text-slate-600 dark:text-zinc-300">{{ $note }}</p>
        @endif
        @if ($error)
            <p role="alert" class="text-compact-table text-rose-700 dark:text-rose-300">{{ $error }}</p>
        @endif
    </div>

    <div class="flex justify-end gap-2 border-t border-workspace-line pt-3 dark:border-zinc-700 [&_button:enabled]:cursor-pointer">
        @if ($cancelAction)
            <flux:button :id="$cancelId" type="button" size="sm" wire:click="{{ $cancelAction }}" class="h-[30px]! text-xs!">Batal</flux:button>
        @else
            <flux:modal.close>
                <flux:button :id="$cancelId" type="button" size="sm" class="h-[30px]! text-xs!" autofocus>Batal</flux:button>
            </flux:modal.close>
        @endif

        <flux:button
            type="button"
            size="sm"
            :variant="$danger ? 'danger' : 'primary'"
            :disabled="$confirmAction === null && $confirmExpression === null"
            :class="$danger ? 'h-[30px]! text-xs!' : 'h-[30px]! bg-blue-600! text-xs! hover:bg-blue-700!'"
            :wire:click="$confirmAction"
            :x-on:click="$confirmExpression"
        >{{ $confirmLabel }}</flux:button>
    </div>
</div>
