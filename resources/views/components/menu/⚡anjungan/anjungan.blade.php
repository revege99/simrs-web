
<section class="visit-list-panel max-w-3xl" aria-labelledby="pcare-lookup-title">
    <div class="visit-list-toolbar">
        <h1 id="pcare-lookup-title" class="text-section-title font-semibold">Anjungan · Cek Peserta PCare</h1>
        @if (auth()->user()->khanza_admin)
            <a href="{{ route('menu.show', 'log-bridging') }}" class="cursor-pointer text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300">Log Bridging</a>
        @endif
    </div>
    <form wire:submit="lookup" class="compact-form flex flex-wrap items-start gap-3 p-4">
        <flux:select label="Jenis Identitas" wire:model="type" class="w-40!">
            <flux:select.option value="kartu">Nomor Kartu</flux:select.option>
            <flux:select.option value="nik">NIK</flux:select.option>
        </flux:select>
        <flux:input label="Nomor Identitas" wire:model="number" inputmode="numeric" maxlength="16" autocomplete="off" class="w-56!" />
        <flux:button type="submit" size="sm" variant="primary" icon="magnifying-glass" class="mt-5 enabled:cursor-pointer">Cek Peserta</flux:button>
    </form>
    @if ($result)
        <div class="space-y-2 border-t border-workspace-line p-4 text-xs dark:border-zinc-700" role="status">
            @if ($result['participant'])
                <dl class="grid gap-2 sm:grid-cols-3">
                    @foreach (['noKartu' => 'No. Kartu', 'nama' => 'Nama', 'tglLahir' => 'Tanggal Lahir', 'jnsKelamin' => 'Jenis Kelamin', 'ketAktif' => 'Keterangan'] as $field => $label)
                        @if (isset($result['participant'][$field]))
                            <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ $result['participant'][$field] }}</dd></div>
                        @endif
                    @endforeach
                    @if (array_key_exists('aktif', $result['participant']))
                        <div><dt class="font-semibold">Status</dt><dd>{{ filter_var($result['participant']['aktif'], FILTER_VALIDATE_BOOL) ? 'Aktif' : 'Tidak aktif' }}</dd></div>
                    @endif
                </dl>
            @else
                <p class="font-medium text-rose-700 dark:text-rose-300">{{ match ($result['outcome']) {
                    'configuration_error' => 'Konfigurasi PCare belum lengkap atau Base URL belum menggunakan HTTPS.',
                    'connection_error' => 'Server PCare tidak dapat dihubungi.',
                    'decode_error' => 'Respons PCare diterima, tetapi tidak dapat didekripsi.',
                    'bpjs_error' => 'PCare belum mengembalikan data peserta.',
                    default => 'PCare mengembalikan kesalahan HTTP.',
                } }}</p>
            @endif
            <p class="break-all text-workspace-secondary dark:text-zinc-300">
                Ref. {{ $result['reference'] }} · HTTP {{ $result['http_status'] ?? '—' }} · BPJS {{ $result['bpjs_code'] ?? '—' }}
            </p>
        </div>
    @endif
</section>
