<div wire:poll.60s.visible x-data
    x-on:click.outside="if ($wire.notificationsOpen) $wire.closeNotifications()"
    x-on:keydown.escape.window="if ($wire.notificationsOpen) { $refs.notificationBell.focus(); $wire.closeNotifications() }">
    @php($alerts = $this->queueAlerts)
    @php($services = $this->serviceAlerts)
    @php($count = ($alerts['count'] ?? 0) + ($services['count'] ?? 0))

    <button type="button" x-ref="notificationBell"
        wire:click="{{ $notificationsOpen ? 'closeNotifications' : 'openNotifications' }}"
        aria-expanded="{{ $notificationsOpen ? 'true' : 'false' }}" aria-controls="queue-notifications-panel" title="Notifikasi antrean"
        aria-label="{{ $count ? 'Notifikasi antrean, '.$count.' pasien menunggu' : 'Notifikasi antrean' }}"
        class="relative grid size-9 cursor-pointer place-items-center rounded-full border border-workspace-line bg-white text-workspace-heading shadow-sm hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-teal-950">
        <flux:icon.bell aria-hidden="true" class="size-[18px]" />
        @if ($count > 0)
            <span aria-hidden="true" class="absolute -end-1 -top-1 grid min-h-4 min-w-4 place-items-center rounded-full bg-amber-200 px-1 text-[9px] font-bold text-amber-950 ring-2 ring-white dark:ring-zinc-900">
                {{ $count > 99 ? '99+' : $count }}
            </span>
        @endif
    </button>

    @if ($notificationsOpen)
        <section id="queue-notifications-panel" aria-labelledby="queue-notifications-title"
            class="fixed end-2 top-16 flex h-[38rem] max-h-[calc(100dvh-5rem)] w-[calc(100%-1rem)] max-w-sm flex-col overflow-hidden rounded-b-xl border border-workspace-line bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-workspace-line bg-workspace-stripe/55 px-4 py-2 dark:border-zinc-700 dark:bg-zinc-800">
                <flux:heading id="queue-notifications-title">Notifikasi</flux:heading>
                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" aria-label="Tutup notifikasi antrean"
                    wire:click="closeNotifications" x-on:click="$refs.notificationBell.focus()" class="enabled:cursor-pointer" />
            </header>
            <div class="min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain p-3">
                @if ($count === 0 && $alerts !== null && $services !== null)
                    <p role="status" class="rounded-lg bg-workspace-stripe/55 px-2.5 py-2 text-xs dark:bg-zinc-800">Tidak ada pasien yang melewati batas waktu tunggu.</p>
                @endif

                @foreach ([
                    ['queue', 'Waktu Antrean BPJS', $alerts, 'pemeriksaan'],
                    ['service', 'Waktu Layanan Poli', $services, 'bridging'],
                ] as [$key, $title, $group, $section])
                    @if ($group === null)
                        <p role="status" class="px-2 py-2 text-xs">{{ $title }} sementara tidak dapat dimuat.</p>
                    @elseif ($group['count'] > 0)
                        <ul aria-label="{{ $title }}" class="space-y-2">
                            @foreach ($group['visits'] as $visit)
                                <li wire:key="{{ $key }}-alert-{{ $visit->no_rawat }}">
                                <a href="{{ route('rawat-jalan.cppt', ['section' => $section, 'visit' => $visit->no_rawat]) }}"
                                    class="flex items-start justify-between gap-2 rounded-lg bg-workspace-stripe/55 px-2.5 py-2 hover:bg-teal-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:bg-zinc-800 dark:hover:bg-teal-950">
                                    <div class="min-w-0">
                                        <span @class([
                                            'inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold',
                                            'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200' => $key === 'queue',
                                            'bg-teal-50 text-teal-900 dark:bg-teal-950 dark:text-teal-200' => $key === 'service',
                                        ])>{{ $title }}</span>
                                        <p class="mt-1 wrap-anywhere text-xs font-semibold">{{ $visit->nm_pasien ?? 'Nama belum tercatat' }}</p>
                                        <p class="mt-0.5 wrap-anywhere text-compact-table text-workspace-secondary dark:text-zinc-300">
                                            {{ $visit->no_reg }} <span aria-hidden="true">&middot;</span> {{ $visit->nm_poli ?? 'Poli belum tercatat' }} <span aria-hidden="true">&middot;</span> {{ $visit->no_rawat }}
                                        </p>
                                    </div>
                                    <span class="shrink-0 rounded-md bg-white px-2 py-1 text-compact-table font-semibold dark:bg-zinc-900">
                                        {{ $visit->waiting_minutes }} menit
                                    </span>
                                </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach
            </div>
        </section>
    @endif
</div>
