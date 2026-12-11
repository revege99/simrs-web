<?php

namespace App\Actions;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KioskRegistration
{
    public function __construct(private PcareClient $pcare, private WriteKhanzaRegistration $writer) {}

    public function selection(string $mode): array
    {
        $db = DB::connection('khanza');
        if ($mode === 'online') {
            $doctors = $db->table('dokter')->where('status', '1')->orderBy('nm_dokter')->get(['kd_dokter', 'nm_dokter'])->all();
            $policies = $this->onlinePolis()->get()->map(fn (object $poli): array => (array) $poli + ['doctors' => $doctors])->all();
        } else {
            $policies = $this->schedule()->get()->groupBy('kd_poli')->map(fn ($rows): array => [
                'kd_poli' => $rows->first()->kd_poli, 'nm_poli' => $rows->first()->nm_poli,
                'doctors' => $rows->unique('kd_dokter')->values()->all(),
            ])->values()->all();
        }

        return [
            'polis' => $policies,
            'payers' => $db->table('penjab')->where('status', '1')->orderByRaw("CASE WHEN kd_pj = 'BPJ' THEN 0 ELSE 1 END")
                ->orderBy('png_jawab')->get(['kd_pj', 'png_jawab'])->all(),
        ];
    }

    public function register(string $mode, string $rm, array $choice, array $participant): array
    {
        $db = DB::connection('khanza');
        $online = $mode === 'online';
        $poli = $choice['kd_poli'];
        $doctor = $choice['kd_dokter'];
        $service = $online ? $this->onlinePolis()->where('p.kd_poli', $poli)->first()
            : $this->schedule()->where('j.kd_poli', $poli)->where('j.kd_dokter', $doctor)->first();
        $prefix = trim((string) $db->table('maping_dokter_kode')->where('kd_dokter', $doctor)->value('kode_prefix'));
        if (! $service || ! $db->table('dokter')->where('kd_dokter', $doctor)->where('status', '1')->exists()) {
            $this->fail('Poli atau dokter yang dipilih tidak tersedia.');
        }
        if ($prefix === '' || mb_strlen($prefix) > 4) {
            $this->fail('Kode registrasi dokter belum siap. Silakan hubungi petugas.');
        }
        if (! $db->table('penjab')->where('kd_pj', $choice['kd_pj'])->where('status', '1')->exists()) {
            $this->fail('Penanggung jawab tidak tersedia.');
        }

        $now = now('Asia/Jakarta');
        $date = $now->toDateString();
        $key = null;
        $registration = [];
        if ($online) {
            if (blank($participant['fktp_kode'])) {
                $this->fail('Kode FKTP peserta belum tersedia. Silakan hubungi petugas.');
            }
            $this->pcare->ensureConfigured();
            $key = hash('sha256', implode('|', [$date, $participant['noka'], $service->kd_poli_pcare]));
            $payload = [
                'kdProviderPeserta' => $participant['fktp_kode'], 'tglDaftar' => $now->format('d-m-Y'),
                'noKartu' => $participant['noka'], 'kdPoli' => $service->kd_poli_pcare,
                'keluhan' => 'kunjungan online', 'kunjSakit' => false, 'sistole' => 0, 'diastole' => 0,
                'beratBadan' => 0, 'tinggiBadan' => 0, 'respRate' => 0, 'lingkarPerut' => 0,
                'heartRate' => 0, 'rujukBalik' => 0, 'kdTkp' => '10',
            ];
            $number = $this->confirmRemote($db, $key, $rm, $poli, $date, $payload);
            $registration = array_replace($payload, [
                'tglDaftar' => $date, 'nmPoli' => $service->nm_poli_pcare,
                'kunjSakit' => 'Kunjungan Sehat', 'kdTkp' => '10 Rawat Jalan', 'lingkar_perut' => $payload['lingkarPerut'],
                'noUrut' => $number, 'status' => 'Terkirim',
            ]);
            unset($registration['lingkarPerut']);
        }

        return $db->transaction(function () use ($db, $choice, $participant, $rm, $doctor, $poli, $prefix, $date, $now, $key, $registration): array {
            $onlineRecord = $key === null ? null : $db->table('kiosk_online_registrations')->where('request_key', $key)->lockForUpdate()->first();
            if ($onlineRecord?->no_rawat !== null) {
                $registered = $db->table('reg_periksa')->where('no_rawat', $onlineRecord->no_rawat)
                    ->where('no_rkm_medis', $rm)->first(['no_rawat', 'no_reg', 'stts']);
                if (! $registered || $registered->stts === 'Batal') {
                    $this->fail('Kunjungan PCare sudah tercatat. Silakan hubungi petugas.');
                }

                if (! $db->table('pcare_pendaftaran')->where('no_rawat', $registered->no_rawat)->exists()) {
                    if ($registration['noUrut'] === null) {
                        $this->fail('Nomor urut PCare belum dapat ditemukan. Silakan hubungi petugas.');
                    }

                    $this->savePcareRegistration($db, $registered->no_rawat, $registration + [
                        'no_rkm_medis' => $rm, 'nm_pasien' => $db->table('pasien')->where('no_rkm_medis', $rm)->value('nm_pasien'),
                    ]);
                }

                return ['existing' => true, 'no_rawat' => $registered->no_rawat, 'no_antrean' => $registered->no_reg];
            }

            if ($key !== null && $registration['noUrut'] === null) {
                $this->fail('Nomor urut PCare belum tersedia. Silakan hubungi petugas sebelum mengulang.');
            }

            $db->table('dokter')->where('kd_dokter', $doctor)->where('status', '1')->lockForUpdate()->first();
            $patient = $db->table('pasien')->where('no_rkm_medis', $rm)->lockForUpdate()->first(['nm_pasien']);
            if (! $patient) {
                $this->fail('Pasien tidak ditemukan. Silakan verifikasi ulang.');
            }
            $existing = $this->todayVisit($db, $rm, $poli, $date)->lockForUpdate()->first(['no_rawat', 'no_reg', 'stts']);
            if ($existing) {
                [$noRawat, $noReg] = [$existing->no_rawat, $existing->no_reg];
            } else {
                $stem = $now->format('Y/m/d').'/';
                $visits = $db->table('reg_periksa')->where('tgl_registrasi', $date);
                $visitSequence = $this->next((clone $visits)->where('no_rawat', 'like', $stem.'%')->lockForUpdate()->pluck('no_rawat'), '~/([0-9]{6})$~D');
                $queueSequence = $this->next((clone $visits)->where('kd_dokter', $doctor)->pluck('no_reg'), '/(?:^|-)([0-9]{1,8})$/D');
                $noRawat = $stem.sprintf('%06d', $visitSequence);
                $noReg = $prefix.'-'.sprintf('%03d', $queueSequence);
                if ($visitSequence > 999999 || mb_strlen($noReg) > 8) {
                    $this->fail('Urutan nomor kunjungan sudah mencapai batas.');
                }
                $this->writer->handle([
                    'visitNumber' => $noRawat, 'registrationNumber' => $noReg, 'registrationDate' => $date,
                    'registrationTime' => $now->format('H:i:s'), 'medicalRecordNumber' => $rm, 'doctorCode' => $doctor,
                    'clinicCode' => $poli, 'guarantor' => $patient->nm_pasien, 'payerCode' => $choice['kd_pj'],
                ]);
                $db->table('sumber_antrean')->insert(['no_rawat' => $noRawat, 'sumber' => 'Bridging']);
            }

            if ($key !== null) {
                $this->savePcareRegistration($db, $noRawat, $registration + [
                    'no_rkm_medis' => $rm, 'nm_pasien' => $patient->nm_pasien,
                ]);
                $db->table('reg_periksa')->where('no_rawat', $noRawat)->where('stts', 'Belum')->update(['stts' => 'Sudah']);
                $db->table('kiosk_online_registrations')->where('request_key', $key)->update(['no_rawat' => $noRawat, 'updated_at' => now()]);
            }
            $db->table('registrasi_prolanis')->upsert([[
                'no_rawat' => $noRawat, 'peserta_prolanis' => $participant['peserta_prolanis'], 'peserta_prb' => $participant['peserta_prb'],
            ]], ['no_rawat'], ['peserta_prolanis', 'peserta_prb']);

            return ['existing' => $existing !== null, 'no_rawat' => $noRawat, 'no_antrean' => $noReg];
        }, attempts: 3);
    }

    private function savePcareRegistration(Connection $db, string $noRawat, array $registration): void
    {
        $table = $db->table('pcare_pendaftaran');
        $existing = (clone $table)->where('no_rawat', $noRawat)->lockForUpdate()->first();
        if ($existing?->status === 'Terkirim') {
            if ($existing->noUrut !== $registration['noUrut'] || $existing->noKartu !== $registration['noKartu']
                || $existing->kdPoli !== $registration['kdPoli'] || $existing->tglDaftar !== $registration['tglDaftar']) {
                $this->fail('Pendaftaran PCare di Khanza berbeda. Silakan hubungi petugas.');
            }

            return;
        }

        $table->updateOrInsert(['no_rawat' => $noRawat], $registration);
    }

    private function confirmRemote(Connection $db, string $key, string $rm, string $poli, string $date, array $payload): ?string
    {
        $journal = $db->table('kiosk_online_registrations')->where('request_key', $key);
        $record = (clone $journal)->first(['state', 'no_rawat']);
        if ($record?->state === 'confirmed') {
            if ($record->no_rawat !== null && $db->table('pcare_pendaftaran')->where('no_rawat', $record->no_rawat)->exists()) {
                return null;
            }

            return $this->pcare->findBridgingRegistration($payload['noKartu'], $payload['kdPoli'], $payload['tglDaftar']);
        }
        if ($this->todayVisit($db, $rm, $poli, $date)->where('stts', '<>', 'Belum')->exists()) {
            $this->fail('Kunjungan hari ini sudah diproses. Silakan hubungi petugas.');
        }
        $claimed = $db->table('kiosk_online_registrations')->insertOrIgnore([
            'request_key' => $key, 'registration_date' => $date, 'state' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! $claimed) {
            $claimed = (clone $journal)->where('state', 'rejected')->update(['state' => 'pending', 'updated_at' => now()]);
        }
        if (! $claimed) {
            $this->fail('Pengiriman sebelumnya perlu diperiksa oleh petugas. Silakan hubungi loket.');
        }

        $result = $this->pcare->registerKioskVisit($payload);
        $state = $result['state'];
        $journal->update(['state' => $state, 'updated_at' => now()]);
        if ($state !== 'confirmed') {
            $this->fail($state === 'rejected' ? 'Pendaftaran ditolak PCare. Silakan hubungi petugas.'
                : 'Hasil pendaftaran PCare belum pasti. Silakan hubungi petugas sebelum mengulang.');
        }

        return $result['identifier'];
    }

    private function todayVisit(Connection $db, string $rm, string $poli, string $date): Builder
    {
        return $db->table('reg_periksa')->where('no_rkm_medis', $rm)->where('kd_poli', $poli)
            ->where('tgl_registrasi', $date)->where('status_lanjut', 'Ralan')->where('stts', '<>', 'Batal')->orderBy('no_rawat');
    }

    private function schedule(): Builder
    {
        $day = ['AKHAD', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'][now('Asia/Jakarta')->dayOfWeek];

        return DB::connection('khanza')->table('jadwal as j')->join('poliklinik as p', 'p.kd_poli', '=', 'j.kd_poli')
            ->join('dokter as d', 'd.kd_dokter', '=', 'j.kd_dokter')->where('j.hari_kerja', $day)
            ->where('p.status', '1')->where('d.status', '1')->orderBy('p.nm_poli')->orderBy('j.jam_mulai')
            ->select('j.kd_poli', 'p.nm_poli', 'j.kd_dokter', 'd.nm_dokter', 'j.jam_mulai', 'j.jam_selesai');
    }

    private function onlinePolis(): Builder
    {
        return DB::connection('khanza')->table('poliklinik as p')
            ->join('maping_poliklinik_pcare as m', 'm.kd_poli_rs', '=', 'p.kd_poli')->where('p.status', '1')
            ->whereNotNull('m.kd_poli_pcare')->where('m.kd_poli_pcare', '<>', '')->orderBy('p.nm_poli')
            ->select('p.kd_poli', 'p.nm_poli', 'm.kd_poli_pcare', 'm.nm_poli_pcare');
    }

    private function next(iterable $numbers, string $pattern): int
    {
        $last = 0;
        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $match)) {
                $last = max($last, (int) $match[1]);
            }
        }

        return $last + 1;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['registration' => $message]);
    }
}
