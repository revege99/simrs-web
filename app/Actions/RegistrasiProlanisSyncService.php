<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class RegistrasiProlanisSyncService
{
    public function __construct(private PcareClient $client) {}

    public function check(): void
    {
        if (! Schema::connection('khanza')->hasColumns('registrasi_prolanis', ['no_rawat', 'peserta_prolanis', 'peserta_prb'])) {
            throw new RuntimeException('Tabel registrasi_prolanis pada Khanza belum tersedia.');
        }
        $this->client->ensureConfigured();
    }

    public function scan(BridgeServiceRun $run, callable $output): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        $db = DB::connection('khanza');
        $processed = 0;
        $db->table('reg_periksa as rp')->join('pasien as pasien', 'pasien.no_rkm_medis', '=', 'rp.no_rkm_medis')
            ->leftJoin('registrasi_prolanis as prolanis', 'prolanis.no_rawat', '=', 'rp.no_rawat')
            ->where('rp.tgl_registrasi', $date)->whereNull('prolanis.no_rawat')
            ->select('rp.no_rawat', 'pasien.no_peserta', 'pasien.no_ktp')
            ->chunkById(100, function ($rows) use ($run, $output, $db, &$processed): void {
                foreach ($rows as $row) {
                    $identity = $this->identity((string) $row->no_peserta, (string) $row->no_ktp);
                    if ($identity === null) {
                        continue;
                    }
                    $processed++;
                    $run->increment('processed');
                    try {
                        $participant = $this->client->prolanis(...$identity);
                        $db->table('registrasi_prolanis')->insertOrIgnore(['no_rawat' => $row->no_rawat] + ($participant ?? [
                            'peserta_prolanis' => null, 'peserta_prb' => null,
                        ]));
                        $run->increment('succeeded');
                        $output('success', $row->no_rawat.' | '.($participant === null ? 'NO_CONTENT' : 'PROLANIS/PRB TERSINKRON'));
                    } catch (Throwable) {
                        $run->increment('failed');
                        $output('warning', $row->no_rawat.' | Sinkronisasi gagal. Periksa koneksi dan konfigurasi PCare.');
                    }
                    $run->update(['last_heartbeat_at' => now()]);
                    usleep(250000);
                }
            }, 'rp.no_rawat', 'no_rawat');

        if ($processed === 0) {
            $output('info', 'Tidak ada registrasi baru yang perlu disinkronkan.');
        }
    }

    private function identity(string $card, string $nik): ?array
    {
        if (! preg_match('/^\d{13}$/D', trim($card)) && ! preg_match('/^\d{16}$/D', trim($nik))) {
            return null;
        }
        $card = preg_replace('/\D/', '', $card);

        return strlen($card) === 13 ? ['noka', $card] : ['nik', preg_replace('/\D/', '', $nik)];
    }
}
