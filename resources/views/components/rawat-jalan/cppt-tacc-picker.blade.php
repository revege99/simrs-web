@php
    $taccOptions = [
        [-1, 'Tanpa TACC', ['']],
        [1, 'Time', ['< 3 Hari', '>= 3 - 7 Hari', '>= 7 Hari']],
        [2, 'Age', ['< 1 Bulan', '>= 1 Bulan s/d < 12 Bulan', '>= 1 Tahun s/d < 5 Tahun', '>= 5 Tahun s/d < 12 Tahun', '>= 12 Tahun s/d < 55 Tahun', '>= 55 Tahun']],
        [3, 'Complication', ['']],
        [4, 'Comorbidity', ['< 3 Hari', '>= 3 - 7 Hari', '>= 7 Hari']],
    ];
@endphp

<flux:modal name="cppt-referral-tacc" aria-labelledby="cppt-referral-tacc-heading" class="w-full max-w-2xl">
    <flux:heading id="cppt-referral-tacc-heading">Pilih TACC PCare</flux:heading>
    <div class="mt-3 grid grid-cols-[3rem_7rem_minmax(0,1fr)] gap-2 px-3 py-1 text-compact-table font-semibold">
        <span>Kode</span><span>Nama TACC</span><span>Alasan TACC</span>
    </div>
    <ul aria-label="Referensi TACC" class="max-h-[55dvh] divide-y divide-workspace-line overflow-auto rounded-md border border-workspace-line dark:divide-zinc-700 dark:border-zinc-700">
        @foreach ($taccOptions as [$code, $name, $reasons])
            @foreach ($reasons as $reason)
                <li wire:key="tacc-{{ $code }}-{{ $loop->index }}">
                    <flux:modal.close>
                        <button type="button" x-on:click="taccCode = @js((string) $code); taccReason = @js($reason)"
                            @if ($code === 3) x-bind:disabled="!complicationReason" @endif
                            class="grid w-full grid-cols-[3rem_7rem_minmax(0,1fr)] items-start gap-2 px-3 py-1.5 text-left text-compact-table enabled:cursor-pointer enabled:hover:bg-teal-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-teal-700 disabled:opacity-60 dark:enabled:hover:bg-teal-950">
                            <span class="font-semibold">{{ $code }}</span>
                            <span>{{ $name }}</span>
                            @if ($code === 3)
                                <span x-text="complicationReason || 'Isi Diagnosa 1 terlebih dahulu.'"></span>
                            @else
                                <span>{{ $reason }}</span>
                            @endif
                        </button>
                    </flux:modal.close>
                </li>
            @endforeach
        @endforeach
    </ul>
</flux:modal>
