<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $hospitalName !== '' ? $hospitalName.' - Anjungan Mandiri' : 'Anjungan Mandiri' }}</title>
    @vite('resources/css/app.css')
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="min-h-screen bg-linear-to-br from-cyan-50 via-slate-50 to-blue-100 text-slate-900 antialiased">
    <div x-data="kiosk" class="min-h-screen">
        <header class="border-b border-blue-100 bg-white/90">
            <div class="mx-auto flex min-h-[76px] max-w-7xl items-center justify-between gap-3 px-4 sm:px-8">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-linear-to-br from-blue-600 to-cyan-600 text-2xl font-bold text-white" aria-hidden="true">+</span>
                    <div>
                        @if ($hospitalName !== '')
                            <p class="text-lg font-extrabold">{{ $hospitalName }}</p>
                        @endif
                        <p class="text-xs text-slate-600">Anjungan Pelayanan Mandiri</p>
                    </div>
                </div>
                <div class="text-right">
                    <p class="text-xl font-bold tabular-nums" x-text="clock"></p>
                    <p class="text-xs text-slate-600" x-text="dateLabel"></p>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-7 sm:px-8">
            <div class="mb-6 text-center">
                <h1 class="text-3xl font-extrabold sm:text-4xl">Selamat Datang</h1>
                <p class="mt-2 text-sm text-slate-600">Silakan pilih layanan yang Anda butuhkan</p>
            </div>
            <nav class="mb-5 grid gap-3 sm:grid-cols-2" aria-label="Layanan Anjungan">
                <template x-for="service in services" :key="service.mode">
                    <button type="button" class="cursor-pointer rounded-2xl border border-blue-100 px-4 py-4 text-sm font-bold shadow-sm disabled:cursor-default"
                        :aria-pressed="mode === service.mode" :disabled="busy || step !== 1" x-on:click="chooseMode(service.mode)"
                        :class="mode === service.mode ? 'bg-linear-to-r from-blue-700 to-cyan-700 text-white' : 'bg-white text-slate-700'"
                        x-text="service.label"></button>
                </template>
            </nav>

            <section class="overflow-hidden rounded-3xl border border-blue-100 bg-white shadow-lg shadow-blue-100/60">
                <ol class="grid grid-cols-2 gap-2 border-b border-blue-100 bg-blue-50/60 p-4 text-sm font-semibold sm:grid-cols-4">
                    <template x-for="(label, index) in steps" :key="label">
                        <li class="flex items-center gap-2" :class="step === index + 1 ? 'text-blue-800' : 'text-slate-600'"
                            :aria-current="step === index + 1 ? 'step' : null">
                            <span class="grid size-7 place-items-center rounded-full bg-white" x-text="index + 1"></span>
                            <span x-text="label"></span>
                        </li>
                    </template>
                </ol>
                <div class="p-5 sm:p-8">
                    <p x-cloak x-show="error" role="alert" class="mb-4 rounded-xl bg-red-50 p-3 text-sm font-medium text-red-800" x-text="error"></p>
                    <form x-show="step === 1" x-on:submit.prevent="lookup" class="space-y-4">
                        <h2 class="text-xl font-bold" x-text="mode === 'online' ? 'Kunjungan Online' : 'Cek Kepesertaan BPJS'">Cek Kepesertaan BPJS</h2>
                        <div class="grid w-full grid-cols-[6.5rem_minmax(0,1fr)_auto] items-end gap-2 sm:grid-cols-[8rem_minmax(0,1fr)_auto] sm:gap-3">
                            <label class="grid gap-1.5 text-xs font-semibold sm:text-sm">Jenis
                                <select class="h-11 min-w-0 rounded-xl border border-blue-200 bg-white px-2" x-model="identityType" x-on:change="number = ''">
                                    <option value="noka">No. Peserta</option>
                                    <option value="nik">NIK</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1.5 text-xs font-semibold sm:text-sm">Nomor Identitas
                                <input class="h-11 min-w-0 rounded-xl border border-blue-200 px-2 sm:px-3" type="text" inputmode="numeric" autocomplete="off"
                                    :maxlength="identityType === 'nik' ? 16 : 13" x-model="number" required>
                            </label>
                            <button type="submit" class="h-11 rounded-xl bg-blue-700 px-2 text-xs font-semibold text-white enabled:cursor-pointer disabled:opacity-60 sm:px-5 sm:text-sm" :disabled="busy">
                                Periksa Peserta
                            </button>
                        </div>
                    </form>

                    <div x-cloak x-show="step === 2" class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="grid size-8 place-items-center rounded-xl bg-blue-100 font-bold text-blue-700" aria-hidden="true">2</span>
                                <div>
                                    <h2 class="text-xl font-bold">Data Peserta</h2>
                                    <p class="text-xs text-slate-600">Pastikan data peserta berikut sudah benar</p>
                                </div>
                            </div>
                            <button type="button" class="cursor-pointer rounded-xl border border-blue-200 px-4 py-2.5 text-sm font-semibold text-blue-700" x-on:click="reset">Periksa Ulang</button>
                        </div>
                        <div class="rounded-3xl border border-emerald-200 bg-teal-50 p-4 sm:p-5">
                            <span class="rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-bold text-emerald-800" x-text="participant?.aktif ? 'PESERTA AKTIF' : 'PESERTA TIDAK AKTIF'"></span>
                            <h3 class="mt-2 text-xl font-bold uppercase sm:text-2xl" x-text="participant?.nama"></h3>
                            <p class="mt-1 text-xs text-slate-600" x-text="participant?.aktif ? 'AKTIF' : 'TIDAK AKTIF'"></p>
                            <dl class="mt-4 grid grid-cols-2 gap-2.5 text-sm sm:grid-cols-4 [&_dt]:mb-1 [&_dt]:text-[10px] [&_dt]:uppercase [&_dt]:text-slate-600 [&_dd]:font-semibold">
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>No. Kartu</dt><dd x-text="participant?.kartu"></dd></div>
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>NIK</dt><dd x-text="participant?.nik || '–'"></dd></div>
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>Jenis Kelamin</dt><dd x-text="participant?.jenis_kelamin || '–'"></dd></div>
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>Tanggal Lahir</dt><dd x-text="participant?.lahir_ringkas || '–'"></dd></div>
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>Peserta Prolanis</dt><dd x-text="participant?.peserta_prolanis || '–'"></dd></div>
                                <div class="rounded-xl border border-teal-200 bg-white/75 p-3"><dt>Peserta PRB</dt><dd x-text="participant?.peserta_prb || '–'"></dd></div>
                                <div class="col-span-full rounded-xl border border-teal-200 bg-white/75 p-3">
                                    <dt>FKTP / Faskes Asal</dt>
                                    <dd x-text="participant?.fktp_nama || '–'"></dd>
                                    <dd x-show="participant?.fktp_kode" class="mt-1 text-xs font-normal! text-slate-600">
                                        Kode provider <span x-text="participant?.fktp_kode"></span>
                                    </dd>
                                </div>
                            </dl>
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-dashed border-teal-300 pt-4">
                                <p x-show="rmNotice" class="text-sm font-semibold text-amber-900" x-text="rmNotice"></p>
                                <div x-show="rm && !rmNotice">
                                    <p class="text-[10px] uppercase text-slate-600">Nomor Rekam Medis</p>
                                    <p class="text-xl font-bold tracking-wide text-emerald-700" x-text="rm"></p>
                                </div>
                                <div x-show="!rm && !rmNotice">
                                    <p class="font-bold">Nomor rekam medis belum tersedia</p>
                                    <p class="mt-1 text-xs text-slate-600">Buat data pasien sebelum mengambil antrean.</p>
                                </div>
                                <button type="button" class="cursor-pointer rounded-xl bg-linear-to-br from-blue-700 to-cyan-700 px-5 py-3 text-sm font-semibold text-white"
                                    x-show="!rmNotice" :disabled="busy" x-on:click="continueParticipant" x-text="rm ? 'Lanjut Pilih Poli' : 'Buat No. Rekam Medis'"></button>
                            </div>
                        </div>
                    </div>

                    <div x-cloak x-show="step === 3 && !rm" class="space-y-3">
                        <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2">
                            <p class="text-sm font-bold" x-text="participant?.nama"></p>
                            <p class="text-xs text-slate-600" x-text="participant?.kartu"></p>
                        </div>
                        <form x-on:submit.prevent="createPatient" class="space-y-3 rounded-2xl border border-blue-200 bg-slate-50/60 p-4 sm:p-5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold">Buat Rekam Medis</h2>
                                    <p class="text-xs text-slate-600">Lengkapi nomor RM dan alamat domisili peserta</p>
                                </div>
                                <button type="button" class="cursor-pointer rounded-xl border border-blue-200 bg-white px-4 py-2 text-sm" x-on:click="step = 2" :disabled="busy">Kembali</button>
                            </div>
                            <label class="grid gap-1 text-xs font-semibold uppercase">Nomor Rekam Medis
                                <input type="text" class="rounded-xl border border-blue-200 bg-white px-3 py-2.5 text-sm" x-model="address.no_rkm_medis" maxlength="15" required>
                                <span class="text-xs font-normal normal-case text-slate-600">Nomor usulan dapat diubah sebelum disimpan.</span>
                            </label>
                            <div class="grid gap-2.5 sm:grid-cols-2">
                                <template x-for="field in participantFields" :key="field.name">
                                    <label class="grid gap-1 text-xs font-semibold uppercase" :class="field.wide && 'sm:col-span-2'">
                                        <span x-text="field.label"></span>
                                        <input class="min-w-0 rounded-xl border border-blue-200 bg-slate-100 px-3 py-2.5 text-sm font-normal"
                                            type="text" readonly :value="participant?.[field.name] || '–'">
                                    </label>
                                </template>
                                <template x-for="(field, index) in addressFields" :key="field.name">
                                    <label class="grid gap-1 text-xs font-semibold uppercase">
                                        <span x-text="field.label"></span>
                                        <select class="min-w-0 rounded-xl border border-blue-200 bg-white px-3 py-2.5 text-sm font-normal disabled:bg-slate-100"
                                            x-model="address[field.name]" x-on:change="changeRegion(index)" :disabled="busy || !regionOptions[field.level].length" required>
                                            <option value="" x-text="'Pilih ' + field.label.toLowerCase()"></option>
                                            <template x-for="option in regionOptions[field.level]" :key="option.id">
                                                <option :value="option.id" x-text="option.name"></option>
                                            </template>
                                        </select>
                                    </label>
                                </template>
                            </div>
                            <button x-show="!busy && regionError !== null" type="button" class="cursor-pointer text-sm font-semibold text-blue-700 underline"
                                x-on:click="retryRegion" :disabled="busy">Muat ulang wilayah</button>
                            <label class="grid gap-1 text-xs font-semibold uppercase">Alamat Detail
                                <textarea class="rounded-xl border border-blue-200 bg-white px-3 py-2.5 text-sm font-normal" rows="3"
                                    placeholder="Nama jalan, nomor rumah, dusun atau lingkungan" maxlength="180" x-model="address.alamat_detail" required></textarea>
                            </label>
                            <div class="flex justify-end">
                                <button type="submit" class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white enabled:cursor-pointer disabled:opacity-60"
                                    :disabled="busy || !address.village_id">Simpan dan Lanjut</button>
                            </div>
                        </form>
                    </div>

                    <form x-cloak x-show="step === 3 && rm" x-on:submit.prevent="register" class="space-y-4">
                        <h2 class="text-xl font-bold">Pilih Poli dan Dokter</h2>
                        <p class="text-sm text-slate-600" x-text="mode === 'online' ? 'Pendaftaran akan dikirim ke PCare.' : 'Jadwal yang tersedia hari ini.'"></p>
                        <div class="grid grid-cols-2 items-end gap-3 md:grid-cols-[repeat(3,minmax(0,1fr))_auto]">
                            <label class="grid min-w-0 gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-700">Poliklinik
                                <select class="h-12 min-w-0 rounded-xl border border-blue-200 bg-slate-50 px-3 text-sm font-semibold normal-case tracking-normal text-slate-900 disabled:text-slate-500" x-model="choice.kd_poli" x-on:change="choice.kd_dokter = ''" required>
                                    <option value="">Pilih poli</option>
                                    <template x-for="poli in selection.polis" :key="poli.kd_poli">
                                        <option :value="poli.kd_poli" x-text="poli.nm_poli"></option>
                                    </template>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-700">Dokter
                                <select class="h-12 min-w-0 rounded-xl border border-blue-200 bg-slate-50 px-3 text-sm font-semibold normal-case tracking-normal text-slate-900 disabled:text-slate-500" x-model="choice.kd_dokter" :disabled="!choice.kd_poli" required>
                                    <option value="">Pilih dokter</option>
                                    <template x-for="doctor in doctors" :key="doctor.kd_dokter">
                                        <option :value="doctor.kd_dokter" x-text="doctorLabel(doctor)"></option>
                                    </template>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-700">Penanggung jawab
                                <select class="h-12 min-w-0 rounded-xl border border-blue-200 bg-slate-50 px-3 text-sm font-semibold normal-case tracking-normal text-slate-900 disabled:text-slate-500" x-model="choice.kd_pj" required>
                                    <option value="">Pilih penanggung jawab</option>
                                    <template x-for="payer in selection.payers" :key="payer.kd_pj">
                                        <option :value="payer.kd_pj" x-text="payer.png_jawab + ' (' + payer.kd_pj + ')'"></option>
                                    </template>
                                </select>
                            </label>
                            <button type="submit" class="h-12 rounded-xl bg-linear-to-br from-blue-700 to-cyan-700 px-4 text-sm font-semibold text-white enabled:cursor-pointer disabled:opacity-60 md:min-w-40"
                                :disabled="busy" x-text="mode === 'online' ? 'Simpan Kunjungan Online' : 'Ambil Antrean'"></button>
                        </div>
                    </form>

                    <div x-cloak x-show="step === 4" class="rounded-2xl bg-emerald-50 p-6 text-center text-emerald-900" role="status">
                        <p class="font-semibold" x-text="receipt?.message"></p>
                        <p class="my-2 text-4xl font-extrabold" x-text="receipt?.no_antrean"></p>
                        <p class="text-sm">No. Rawat <span x-text="receipt?.no_rawat"></span></p>
                        <button type="button" class="mt-4 cursor-pointer rounded-xl border border-emerald-300 bg-white px-5 py-2 text-sm font-semibold" x-on:click="reset">Selesai</button>
                    </div>
                </div>
            </section>
        </main>
    </div>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('kiosk', () => ({
                services: [{ mode: 'scheduled', label: 'Cek Nomor Peserta' }, { mode: 'online', label: 'Kunjungan Online' }],
                steps: ['Cek Peserta', 'Data Peserta', 'Pilih Layanan', 'Selesai'],
                participantFields: [
                    { name: 'nik', label: 'NIK' },
                    { name: 'kartu', label: 'No. Kartu BPJS' },
                    { name: 'nama', label: 'Nama Lengkap', wide: true },
                    { name: 'jenis_kelamin', label: 'Jenis Kelamin' },
                    { name: 'lahir_ringkas', label: 'Tanggal Lahir' },
                    { name: 'no_hp_ringkas', label: 'No. HP', wide: true },
                ],
                addressFields: [
                    { name: 'province_id', label: 'Provinsi', level: 'provinces' },
                    { name: 'regency_id', label: 'Kabupaten/Kota', level: 'regencies' },
                    { name: 'district_id', label: 'Kecamatan', level: 'districts' },
                    { name: 'village_id', label: 'Kelurahan/Desa', level: 'villages' },
                ],
                regionOptions: { provinces: [], regencies: [], districts: [], villages: [] },
                regionError: null,
                mode: 'scheduled',
                step: 1,
                identityType: 'noka',
                number: '',
                participant: null,
                rm: null,
                rmNotice: null,
                selection: { polis: [], payers: [] },
                address: {},
                choice: { kd_poli: '', kd_dokter: '', kd_pj: '' },
                receipt: null,
                error: '',
                busy: false,
                clock: '',
                dateLabel: '',
                timer: null,
                lastActionAt: Date.now(),
                init() {
                    this.updateClock();
                    this.timer = setInterval(() => {
                        this.updateClock();
                        if (!this.busy && this.step > 1 && Date.now() - this.lastActionAt > 120000) this.reset();
                    }, 1000);
                    this.$el.addEventListener('pointerdown', () => { this.lastActionAt = Date.now(); });
                    this.$el.addEventListener('keydown', () => { this.lastActionAt = Date.now(); });
                },
                destroy() { clearInterval(this.timer); },
                updateClock() {
                    const now = new Date();
                    this.clock = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
                    this.dateLabel = now.toLocaleDateString('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' });
                },
                get doctors() {
                    return this.selection.polis.find(poli => poli.kd_poli === this.choice.kd_poli)?.doctors ?? [];
                },
                doctorLabel(doctor) {
                    if (!doctor.jam_mulai) return doctor.nm_dokter;
                    return doctor.nm_dokter + ' · ' + doctor.jam_mulai.slice(0, 5) + '–' + doctor.jam_selesai.slice(0, 5);
                },
                chooseMode(mode) { this.mode = mode; this.number = ''; this.error = ''; },
                reset() { window.location.reload(); },
                lookup() {
                    const length = this.identityType === 'nik' ? 16 : 13;
                    if (!/^\d+$/.test(this.number) || this.number.length !== length) {
                        this.error = 'Masukkan ' + length + ' digit sesuai jenis identitas.';
                        return;
                    }
                    return this.send(@js(request()->getBaseUrl().route('kiosk.lookup', absolute: false)), {
                        mode: this.mode, jenis: this.identityType, nomor: this.number,
                    }, (data) => {
                        this.participant = data.participant;
                        this.rm = data.rm;
                        this.rmNotice = data.rm_notice;
                        this.number = '';
                        this.step = 2;
                    });
                },
                async continueParticipant() {
                    if (this.rm) return this.loadSelection();
                    if (!this.address.no_rkm_medis) {
                        await this.send(@js(request()->getBaseUrl().route('kiosk.patient.prepare', absolute: false)), {}, (data) => {
                            this.address.no_rkm_medis = data.no_rkm_medis;
                        });
                        if (!this.address.no_rkm_medis) return;
                    }
                    this.step = 3;
                    if (!this.regionOptions.provinces.length) await this.loadRegions(0);
                },
                async changeRegion(index) {
                    this.regionError = null;
                    for (const field of this.addressFields.slice(index + 1)) {
                        this.address[field.name] = '';
                        this.regionOptions[field.level] = [];
                    }
                    if (index + 1 < this.addressFields.length && this.address[this.addressFields[index].name]) {
                        await this.loadRegions(index + 1);
                    }
                },
                async loadRegions(index) {
                    const field = this.addressFields[index];
                    const parent = index === 0 ? null : this.address[this.addressFields[index - 1].name];
                    this.regionError = index;
                    await this.send(@js(request()->getBaseUrl().route('kiosk.regions', absolute: false)), { level: field.level, parent }, (data) => {
                        this.regionOptions[field.level] = data.options;
                        this.regionError = null;
                    });
                },
                retryRegion() { return this.loadRegions(this.regionError); },
                loadSelection() {
                    return this.send(@js(request()->getBaseUrl().route('kiosk.selection', absolute: false)), {}, (options) => {
                        this.selection = options;
                        this.$nextTick(() => { this.choice.kd_pj = this.selection.payers[0]?.kd_pj ?? ''; });
                        this.step = 3;
                    });
                },
                async createPatient() {
                    await this.send(@js(request()->getBaseUrl().route('kiosk.patient.create', absolute: false)), this.address, (data) => {
                        this.rm = data.rm;
                        this.step = 2;
                    });
                    if (this.rm) await this.loadSelection();
                },
                register() {
                    return this.send(@js(request()->getBaseUrl().route('kiosk.register', absolute: false)), this.choice, (data) => {
                        this.receipt = data;
                        this.participant = null;
                        this.rm = null;
                        this.address = {};
                        this.step = 4;
                    });
                },
                async send(url, payload, completed) {
                    if (this.busy) return;
                    this.busy = true;
                    this.error = '';
                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            redirect: 'error',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify(payload),
                        });
                        const data = await response.json().catch(() => null);
                        if (!response.ok) {
                            const message = Object.values(data?.errors ?? {}).flat()[0] ?? data?.message;
                            this.error = {
                                404: 'Endpoint Anjungan tidak ditemukan (HTTP 404). Periksa alamat aplikasi atau konfigurasi Apache.',
                                419: 'Sesi Anjungan sudah berakhir. Muat ulang halaman.',
                                429: 'Terlalu banyak percobaan. Coba lagi sebentar.',
                            }[response.status] ?? message ?? `Permintaan belum berhasil (HTTP ${response.status}).`;
                            return;
                        }
                        if (data === null) {
                            this.error = 'Server Anjungan mengembalikan respons yang tidak dapat dibaca.';
                            return;
                        }
                        completed(data);
                    } catch {
                        this.error = 'Anjungan belum dapat menghubungi server.';
                    } finally {
                        this.busy = false;
                        this.lastActionAt = Date.now();
                    }
                },
            }));
        });
    </script>
    @livewireScripts
</body>
</html>
