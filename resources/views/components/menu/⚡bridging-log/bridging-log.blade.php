
<section class="visit-list-panel" aria-labelledby="bridging-log-title">
    <div class="visit-list-toolbar">
        <h1 id="bridging-log-title" class="text-section-title font-semibold">Log Bridging</h1>
        <form wire:submit="applyDateFilter" aria-label="Filter Log Bridging" class="compact-form flex flex-wrap items-center gap-2" novalidate>
            <flux:input type="search" aria-label="Cari referensi" placeholder="Cari ID referensi" wire:model.live.debounce.300ms="reference" maxlength="36"
                x-on:keydown.enter="if (! $event.isComposing) $event.preventDefault()" class="w-48!" />
            <div role="group" aria-labelledby="bridging-log-period" class="flex max-w-full items-center gap-1.5">
                <span id="bridging-log-period" class="shrink-0 text-compact-table font-[550]">Tgl.</span>
                <flux:input type="date" aria-label="Tanggal awal" wire:model="startDate" class="w-[8.25rem]! min-w-0" required />
                <span aria-hidden="true">-</span>
                <flux:input type="date" aria-label="Tanggal akhir" wire:model="endDate" class="w-[8.25rem]! min-w-0" required />
            </div>
            <flux:button type="submit" size="xs" icon="check" aria-label="Terapkan filter tanggal" title="Terapkan filter tanggal" class="size-[30px]! enabled:cursor-pointer" />
        </form>
    </div>
    @php($entries = $this->entries)
    <ul class="divide-y divide-workspace-line text-xs dark:divide-zinc-700">
        @forelse ($entries as $entry)
            @php($loggedAt = \Carbon\CarbonImmutable::parse($entry->created_at, 'UTC')->setTimezone('Asia/Jakarta'))
            <li wire:key="bridging-log-{{ $entry->id }}">
                <details wire:ignore.self
                    x-data="{
                        number: '', command: '', error: '', busy: false, copied: false, expiry: null,
                        clear() {
                            clearTimeout(this.expiry);
                            this.command = '';
                            this.copied = false;
                        },
                        async prepare() {
                            this.clear();
                            this.error = '';
                            this.busy = true;
                            try {
                                const response = await this.$wire.postmanRequest({{ $entry->id }}, this.number);
                                if (!this.$root.open) return;
                                this.error = response?.error ?? '';
                                this.command = response?.command ?? '';
                                if (this.command) this.expiry = setTimeout(() => this.clear(), 60000);
                            } catch {
                                this.error = 'Request Postman belum bisa disiapkan.';
                            } finally {
                                this.busy = false;
                            }
                        },
                        async copy() {
                            try {
                                await navigator.clipboard.writeText(this.command);
                                this.copied = true;
                            } catch {
                                this.$refs.postmanCommand.select();
                            }
                        },
                        destroy() {
                            this.clear();
                        }
                    }"
                    x-on:toggle.self="if (!$el.open) { clear(); number = ''; error = '' }">
                    <summary class="cursor-pointer px-4 py-3 hover:bg-teal-50 dark:hover:bg-teal-950">
                        <span class="font-semibold">{{ $entry->service }} · {{ $entry->operation }}</span>
                        <span class="ms-2">{{ $entry->http_status ?? '—' }} · {{ $entry->outcome }} · {{ $entry->duration_ms }} ms</span>
                        <time datetime="{{ $loggedAt->toIso8601String() }}" class="ms-2 text-workspace-secondary dark:text-zinc-300">{{ $loggedAt->format('Y-m-d H:i:s') }} WIB</time>
                    </summary>
                    <dl class="space-y-2 px-4 pb-3">
                        <div><dt class="font-semibold">Referensi</dt><dd class="break-all">{{ $entry->reference }}</dd></div>
                        <div><dt class="font-semibold">Petugas dan IP</dt><dd>{{ $entry->operator_name ?? '—' }} · {{ $entry->client_ip ?? '—' }}</dd></div>
                        <div><dt class="font-semibold">Metode dan URL</dt><dd class="break-all">{{ $entry->method }} {{ $entry->url }}</dd></div>
                        <div><dt class="font-semibold">Header</dt><dd><pre class="overflow-x-auto rounded bg-workspace p-2 dark:bg-zinc-800">{{ \App\Support\BridgingLogDetail::display($entry->headers, 'Header tidak tercatat') }}</pre></dd></div>
                        <div><dt class="font-semibold">Payload</dt><dd><pre class="max-h-72 overflow-auto rounded bg-workspace p-2 dark:bg-zinc-800">{{ \App\Support\BridgingLogDetail::display($entry->payload, 'Tanpa body') }}</pre></dd></div>
                        <div><dt class="font-semibold">Respons</dt><dd><pre class="max-h-72 overflow-auto rounded bg-workspace p-2 dark:bg-zinc-800">{{ \App\Support\BridgingLogDetail::display($entry->response ?? null, 'Respons tidak tercatat') }}</pre></dd></div>
                        <div><dt class="font-semibold">Kode BPJS</dt><dd>{{ $entry->bpjs_code ?? '—' }}</dd></div>
                    </dl>
                    @if ($entry->service === 'PCare' && $entry->method === 'GET' && $entry->operation === 'Cek Peserta')
                        @php($isNik = str_ends_with($entry->url, '/peserta/nik/{nomor}'))
                        <div class="compact-form space-y-2 border-t border-workspace-line px-4 py-3 dark:border-zinc-700">
                            <div class="flex flex-wrap items-end gap-2">
                                <flux:input :label="$isNik ? 'NIK untuk uji' : 'Nomor kartu untuk uji'" x-model="number"
                                    inputmode="numeric" :maxlength="$isNik ? 16 : 13" autocomplete="off" class="w-48!" />
                                <flux:button type="button" size="sm" x-on:click="prepare()" x-bind:disabled="busy"
                                    class="h-[30px]! enabled:cursor-pointer">Siapkan untuk Postman</flux:button>
                            </div>
                            <p x-show="error" x-text="error" role="alert" class="text-xs text-rose-700 dark:text-rose-300"></p>
                            <div x-show="command" style="display: none" class="space-y-2">
                                <p class="text-xs">Salin cURL ke Import Postman dan kirim segera. Isinya memakai kredensial aktif.</p>
                                <textarea readonly autocomplete="off" spellcheck="false" aria-label="cURL untuk Postman" x-ref="postmanCommand"
                                    x-bind:value="command" class="min-h-20 w-full rounded border border-workspace-line p-2 font-mono text-xs dark:border-zinc-700"></textarea>
                                <flux:button type="button" size="sm" x-on:click="copy()" class="enabled:cursor-pointer">
                                    <span x-text="copied ? 'Tersalin' : 'Salin cURL'"></span>
                                </flux:button>
                            </div>
                        </div>
                    @endif
                </details>
            </li>
        @empty
            <li class="px-4 py-3">Belum ada log yang cocok.</li>
        @endforelse
    </ul>
    <flux:pagination :paginator="$entries" class="px-4" />
</section>
