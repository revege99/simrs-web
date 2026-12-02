<?php

namespace App\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AntreanFktpAddService
{
    private const DUPLICATE = 'peserta sudah terdaftar di poli tersebut pada hari ini';

    public function __construct(private AntrolClient $client) {}

    public function check(): void
    {
        if (! Schema::connection('khanza')->hasColumns('antrean_terkirim_bpjs', ['worker_key', 'worker_state', 'worker_retry_at', 'worker_attempts', 'worker_http_status'])) {
            throw new RuntimeException('Jalankan migrasi worker BPJS pada database Khanza.');
        }
        $this->client->ensureAddConfigured();
    }

    public function scan(BridgeServiceRun $run, callable $output): void
    {
        $now = now('Asia/Jakarta');
        $date = $now->toDateString();
        $days = ['AKHAD', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $day = $days[$now->dayOfWeek];
        $this->ledger()->where('worker_state', 'sending')->where('tgl_kirim', '<=', $now->subMinutes(10))
            ->update(['worker_state' => 'uncertain', 'message' => 'hasil_tidak_pasti']);

        $output('info', "Cek pasien BPJS tanggal {$date} ({$day}) ...");
        $processed = 0;
        $this->visits($date, $day)->chunkById(100, function ($rows) use ($run, $output, $date, &$processed): void {
            foreach ($rows as $visit) {
                $payload = $this->payload($visit, $date);
                if ($payload === null) {
                    continue;
                }
                $key = hash('sha256', $visit->no_rawat);
                if (! $this->claim($visit->no_rawat, $key)) {
                    continue;
                }
                $processed++;
                $run->increment('processed');
                $this->send($key, $visit->no_rawat, $payload, $run, $output);
                sleep(1);
            }
        }, 'rp.no_rawat', 'no_rawat');

        if ($processed === 0) {
            $output('info', 'Tidak ada antrean baru atau percobaan ulang yang siap.');
        }
    }

    private function visits(string $date, string $day): Builder
    {
        $db = DB::connection('khanza');
        $schedule = $db->table('jadwal')->where('hari_kerja', $day)->groupBy('kd_dokter')
            ->selectRaw('kd_dokter, MIN(jam_mulai) AS jam_mulai, MAX(jam_selesai) AS jam_selesai');

        return $db->table('reg_periksa as rp')
            ->join('poliklinik as poli', 'poli.kd_poli', '=', 'rp.kd_poli')
            ->join('pasien as pasien', 'pasien.no_rkm_medis', '=', 'rp.no_rkm_medis')
            ->join('dokter as dokter', 'dokter.kd_dokter', '=', 'rp.kd_dokter')
            ->joinSub($schedule, 'jadwal', 'jadwal.kd_dokter', '=', 'rp.kd_dokter')
            ->join('maping_dokter_pcare as md', 'md.kd_dokter', '=', 'rp.kd_dokter')
            ->join('maping_poliklinik_pcare as mp', 'mp.kd_poli_rs', '=', 'rp.kd_poli')
            ->whereIn('mp.kd_poli_pcare', ['001', 'U0010', 'U0035', '003'])
            ->whereIn('rp.kd_pj', ['bpj', 'BPJ'])->where('rp.tgl_registrasi', $date)
            ->where(fn (Builder $query): Builder => $query->whereNull('rp.stts')->orWhere('rp.stts', '<>', 'Batal'))
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')->from('antrean_terkirim_bpjs as managed')
                    ->whereColumn('managed.no_rawat', 'rp.no_rawat')->whereNotNull('managed.worker_key')
                    ->where(fn (Builder $blocked): Builder => $blocked->where('managed.worker_state', '<>', 'retry')
                        ->orWhere('managed.worker_retry_at', '>', now('Asia/Jakarta')));
            })
            ->select('rp.no_rawat', 'rp.no_reg', 'pasien.no_tlp', 'pasien.no_rkm_medis', 'pasien.no_peserta',
                'pasien.no_ktp', 'mp.kd_poli_pcare', 'poli.nm_poli', 'md.kd_dokter_pcare', 'dokter.nm_dokter',
                'jadwal.jam_mulai', 'jadwal.jam_selesai')->distinct();
    }

    private function payload(object $visit, string $date): ?array
    {
        if (! preg_match('/\d{1,3}$/D', (string) $visit->no_reg, $number)
            || ! preg_match('/^\d{2}:\d{2}/', (string) $visit->jam_mulai)
            || ! preg_match('/^\d{2}:\d{2}/', (string) $visit->jam_selesai)) {
            return null;
        }

        return [
            'nomorkartu' => $visit->no_peserta, 'nik' => $visit->no_ktp, 'nohp' => $visit->no_tlp,
            'kodepoli' => $visit->kd_poli_pcare, 'namapoli' => $visit->nm_poli, 'norm' => $visit->no_rkm_medis,
            'tanggalperiksa' => $date, 'kodedokter' => $visit->kd_dokter_pcare, 'namadokter' => $visit->nm_dokter,
            'jampraktek' => substr($visit->jam_mulai, 0, 5).'-'.substr($visit->jam_selesai, 0, 5),
            'nomorantrean' => $visit->no_reg, 'angkaantrean' => (int) $number[0], 'keterangan' => '',
        ];
    }

    private function claim(string $noRawat, string $key): bool
    {
        $now = now('Asia/Jakarta');
        $managed = $this->ledger()->where('worker_key', $key);
        if ((clone $managed)->exists()) {
            return $managed->where('worker_state', 'retry')->where('worker_retry_at', '<=', $now)->update([
                'worker_state' => 'sending', 'worker_attempts' => DB::raw('worker_attempts + 1'),
                'worker_retry_at' => null, 'tgl_kirim' => $now,
            ]) === 1;
        }

        $legacy = $this->ledger()->where('no_rawat', $noRawat)->whereNull('worker_key')->orderByDesc('id')
            ->first(['status_code', 'message']);
        if ($legacy !== null && $this->terminal((int) $legacy->status_code, (string) $legacy->message)) {
            return false;
        }

        $legacyCode = (int) ($legacy->status_code ?? 0);
        $uncertain = $legacy !== null && ($legacyCode === 0 || $legacyCode >= 500 || in_array($legacyCode, [200, 201, 408, 409], true));
        $inserted = $this->ledger()->insertOrIgnore([
            'worker_key' => $key, 'no_rawat' => $noRawat, 'tgl_kirim' => $now,
            'worker_state' => $uncertain ? 'uncertain' : 'sending',
            'worker_attempts' => $uncertain ? 0 : 1,
            'message' => $uncertain ? 'hasil_lama_tidak_pasti' : null,
        ]);

        return $inserted === 1 && ! $uncertain;
    }

    private function send(string $key, string $noRawat, array $payload, BridgeServiceRun $run, callable $output): void
    {
        $http = null;
        $code = null;
        $message = 'hasil_tidak_pasti';
        $state = 'uncertain';
        try {
            $response = $this->client->addQueue($payload);
            $http = $response->status();
            $rawCode = $response->json('metadata.code') ?? $response->json('metaData.code');
            $code = is_scalar($rawCode) && preg_match('/^\d{1,3}$/D', (string) $rawCode) ? (int) $rawCode : null;
            $rawMessage = $response->json('metadata.message') ?? $response->json('metaData.message');
            if ($response->successful() && $code !== null && is_string($rawMessage) && $this->terminal($code, $rawMessage)) {
                $state = 'accepted';
                $message = $code === 200 ? 'OK' : self::DUPLICATE;
            } elseif ($http < 500 && ! in_array($http, [408, 409], true)
                && (($http >= 400 && $http < 500) || ($response->successful() && $code !== null && ! in_array($code, [200, 201, 408, 409], true) && $code < 500))) {
                $state = 'retry';
                $message = 'ditolak_bpjs';
            }
        } catch (ConnectionException) {
            $message = 'koneksi_tidak_pasti';
        }

        $this->ledger()->where('worker_key', $key)->where('worker_state', 'sending')->update([
            'worker_state' => $state, 'status_code' => $code, 'worker_http_status' => $http,
            'message' => $message, 'worker_retry_at' => $state === 'retry' ? now('Asia/Jakarta')->addMinutes(5) : null,
        ]);
        $run->update(['last_heartbeat_at' => now()]);
        $run->increment($state === 'accepted' ? 'succeeded' : 'failed');
        $result = match ($state) {
            'accepted' => $code === 201 ? 'SUDAH TERDAFTAR' : 'BERHASIL',
            'retry' => 'DITOLAK | coba ulang setelah 5 menit',
            default => 'PERLU REKONSILIASI',
        };
        $output($state === 'accepted' ? 'success' : 'warning', "{$noRawat} | {$result}".($http ? " | HTTP {$http}" : ''));
    }

    private function terminal(int $code, string $message): bool
    {
        $normalized = preg_replace('/\s+/', ' ', strtolower(trim($message)));

        return ($code === 200 && $normalized === 'ok') || ($code === 201 && $normalized === self::DUPLICATE);
    }

    private function ledger(): Builder
    {
        return DB::connection('khanza')->table('antrean_terkirim_bpjs');
    }
}
