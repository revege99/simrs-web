<div class="max-w-2xl space-y-3 rounded-lg border border-workspace-line bg-workspace-stripe/55 p-3 dark:border-zinc-700 dark:bg-zinc-800"
    x-data="{ checking: false, historyUrl: null }">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading>Riwayat Perawatan iCare</flux:heading>
        <flux:button type="button" size="xs" icon="arrow-path" wire:click="$refresh"
            x-bind:disabled="checking" class="enabled:cursor-pointer">Perbarui status</flux:button>
    </div>

    @include('components.rawat-jalan.cppt-bridging-timeline', [
        'timelineLabel' => 'Tahapan cek iCare',
        'stages' => $this->icarePrerequisites + ['Cek iCare' => $icareChecked],
    ])

    @unless ($this->icareReady)
        <p class="text-compact-table text-workspace-secondary dark:text-zinc-300">Ambil antrean dan Panggil harus sudah tercatat sebelum membuka riwayat iCare.</p>
    @endunless

    <div class="flex flex-wrap items-center gap-2">
        <flux:button type="button" size="sm" variant="primary" icon="arrow-top-right-on-square"
            :disabled="! $this->icareReady" x-bind:disabled="checking || ! @js($this->icareReady)"
            class="enabled:cursor-pointer"
            x-on:click="
                if (checking) return;
                checking = true;
                historyUrl = null;
                try {
                    historyUrl = await $wire.checkIcare();
                    if (historyUrl) {
                        await $nextTick();
                        $refs.historyLink.click();
                    }
                } finally {
                    checking = false;
                }
            ">
            <span x-show="!checking">Cek Riwayat Perawatan iCare</span>
            <span x-cloak x-show="checking" role="status">Memeriksa iCare…</span>
        </flux:button>
        <a x-cloak x-show="historyUrl" x-ref="historyLink" x-bind:href="historyUrl" target="_blank" rel="noopener noreferrer"
            class="rounded px-2 py-1 text-compact-table font-semibold text-teal-800 underline focus-visible:outline-2 dark:text-teal-200">Buka hasil iCare</a>
    </div>
</div>
