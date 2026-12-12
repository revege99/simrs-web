@props(['heading' => 'Dikte pemeriksaan'])

@if (config('simrs.dictation.enabled'))
<dialog x-ref="voiceDialog" wire:ignore x-on:close="closed()" aria-labelledby="cppt-dictation-heading"
    class="fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-workspace-line bg-white p-0 text-workspace-heading shadow-xl backdrop:bg-slate-950/35 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
    <div class="space-y-4 p-5">
        <div class="flex items-center gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-300">
                <flux:icon.microphone class="size-5" />
            </span>
            <div>
                <h2 id="cppt-dictation-heading" class="text-sm font-semibold">{{ $heading }}</h2>
                <p class="text-xs text-workspace-secondary dark:text-zinc-300" x-text="label"></p>
            </div>
        </div>
        <div role="status" aria-live="polite" class="flex items-center gap-2 text-xs font-semibold">
            <span x-show="state === 'listening'" class="size-2 rounded-full bg-rose-500" aria-hidden="true"></span>
            <span x-text="({
                checking: 'Menyiapkan dikte…',
                install: 'Paket bahasa untuk dikte lokal perlu dipasang.',
                ready: 'Siap mulai dikte.',
                starting: 'Mengaktifkan mikrofon…',
                listening: 'Mendengarkan. Silakan bicara.',
                finishing: 'Mengubah suara menjadi teks…',
                review: 'Hasil dikte siap diperiksa.',
                unavailable: 'Dikte tidak tersedia.'
            })[state]"></span>
        </div>
        <p x-show="online" class="rounded-md bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200">
            Dikte online dapat mengirim audio ke layanan penyedia browser. Gunakan data simulasi saja.
        </p>
        <p x-show="!['text', 'replace-text', 'search'].includes(kind) && ['ready', 'listening'].includes(state)" class="text-compact-table text-workspace-secondary dark:text-zinc-300"
            x-text="kind === 'ratio' ? 'Ucapkan angka dengan pemisah per, misalnya 120 per 80.' : kind === 'choice' ? 'Sebutkan salah satu pilihan Kesadaran.' : 'Ucapkan nilainya saja, tanpa satuan.'"></p>
        <div x-show="preview && state !== 'review'" x-text="preview" class="max-h-32 overflow-auto rounded-md border border-workspace-line bg-workspace-stripe p-3 text-xs wrap-anywhere dark:border-zinc-700 dark:bg-zinc-800"></div>
        <p x-show="message" x-text="message" role="alert" class="text-xs text-rose-700 dark:text-rose-300"></p>
        <div x-show="state === 'review'" class="space-y-1">
            <label for="cppt-dictation-transcript" class="text-compact-table font-semibold">Periksa hasil dikte</label>
            <flux:textarea id="cppt-dictation-transcript" rows="2" x-model="transcript" />
        </div>
        <div class="flex flex-wrap justify-end gap-2 border-t border-workspace-line pt-3 dark:border-zinc-700">
            <flux:button type="button" size="xs" x-on:click="$refs.voiceDialog.close()" class="cursor-pointer" autofocus
                x-text="state === 'unavailable' ? 'Tutup' : 'Batal'" />
            <flux:button type="button" size="xs" variant="primary" x-show="state === 'install'" x-on:click="install()" class="cursor-pointer">Pasang paket bahasa</flux:button>
            <flux:button type="button" size="xs" variant="primary" x-show="state === 'ready'" x-on:click="start()" class="cursor-pointer"
                x-text="online ? 'Mulai dikte online' : 'Mulai dikte'" />
            <flux:button type="button" size="xs" x-show="state === 'review'" x-on:click="start()" class="cursor-pointer">Ulangi</flux:button>
            <flux:button type="button" size="xs" variant="primary" x-show="state === 'listening'" x-on:click="finish()" class="cursor-pointer">Hentikan</flux:button>
            <flux:button type="button" size="xs" variant="primary" x-show="state === 'review'" x-on:click="apply()" x-bind:disabled="!transcript.trim()"
                class="enabled:cursor-pointer">Masukkan ke form</flux:button>
        </div>
    </div>
</dialog>
@endif
