<ol aria-label="{{ $timelineLabel }}" class="my-2 flex items-center gap-1 overflow-x-auto pb-1 sm:gap-2">
    @foreach ($stages as $stage => $recorded)
        <li class="flex flex-1 items-center gap-1 last:flex-none sm:gap-2">
            <span class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border border-workspace-line bg-white px-2 py-1 text-compact-table font-semibold text-workspace-heading dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                @if ($recorded === true)
                    <flux:icon.check-circle variant="solid" aria-hidden="true" class="size-4 text-green-700 dark:text-green-400" />
                    <span class="sr-only">{{ $stage }}: Sudah tercatat</span>
                @elseif ($recorded === false)
                    <flux:icon.x-circle variant="solid" aria-hidden="true" class="size-4 text-red-600 dark:text-red-400" />
                    <span class="sr-only">{{ $stage }}: Belum tercatat</span>
                @else
                    <flux:icon.question-mark-circle aria-hidden="true" class="size-4 text-amber-700 dark:text-amber-400" />
                    <span class="sr-only">{{ $stage }}: Status tidak tersedia</span>
                @endif
                <span aria-hidden="true">{{ $stage }}</span>
            </span>
            @unless ($loop->last)
                <span aria-hidden="true" class="h-px min-w-2 flex-1 bg-workspace-line dark:bg-zinc-600"></span>
            @endunless
        </li>
    @endforeach
</ol>
