<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WriteOutpatientPayment
{
    public function __construct(private ReadOutpatientBilling $billing) {}

    public function handle(User $actor, string $number, string $version, array $payments, array $receivables): string
    {
        Gate::forUser($actor)->authorize('view-khanza-outpatient-billing');
        $db = DB::connection('khanza');
        $doctor = $actor->khanza_admin ? null : $actor->khanza_doctor_code;

        return $db->transaction(function () use ($db, $actor, $doctor, $number, $version, $payments, $receivables): string {
            $registration = $db->table('reg_periksa')->where('no_rawat', $number)->where('status_lanjut', 'Ralan')
                ->when($doctor !== null, fn (Builder $query) => $query->where('kd_dokter', $doctor))
                ->lockForUpdate()->first(['no_rawat', 'status_bayar', 'stts', 'almt_pj']);
            abort_if($registration === null, 404);
            if ($registration->status_bayar !== 'Belum Bayar' || $registration->stts === 'Batal') {
                $this->reject('Kunjungan sudah dibayar atau dibatalkan.');
            }
            foreach (['nota_jalan', 'billing', 'detail_nota_jalan', 'piutang_pasien', 'detail_piutang_pasien'] as $table) {
                if ($db->table($table)->where('no_rawat', $number)->exists()) {
                    $this->reject('Pembayaran atau billing untuk kunjungan ini sudah tercatat di Khanza.');
                }
            }

            $visit = $this->billing->visit($number, $doctor);
            abort_if($visit === null, 404);
            $charges = $this->billing->charges($visit);
            $rows = $charges['rows'];
            if ($charges['saved'] || ! hash_equals($this->billing->chargeVersion($rows), $version)) {
                $this->reject('Rincian tagihan sudah berubah. Muat ulang sebelum menyimpan.');
            }
            $total = $rows->sum(fn (array $row): int => $this->cents($row['total']));
            $paid = array_sum(array_column($payments, 'amount'));
            $debt = array_sum(array_column($receivables, 'amount'));
            if ($total < 0 || $paid + $debt < $total) {
                $this->reject('Pembayaran dan piutang belum mencukupi total tagihan.');
            }
            if ($paid + $debt > $total) {
                if ($debt > 0 || count($payments) !== 1) {
                    $this->reject('Jumlah bayar dan piutang harus sama dengan total tagihan.');
                }
                $payments[0]['amount'] = $paid = $total;
                if ($total === 0) {
                    $payments = [];
                }
            }

            $now = now('Asia/Jakarta');
            $date = $now->toDateString();
            $time = $now->format('H:i:s');
            $operator = mb_substr($actor->khanza_staff_code ?? $actor->khanza_doctor_code ?? 'Admin Utama', 0, 20);
            $payAccounts = $db->table('akun_bayar')->whereIn('nama_bayar', array_column($payments, 'name'))->get()->keyBy('nama_bayar');
            $debtAccounts = $db->table('akun_piutang')->whereIn('nama_bayar', array_column($receivables, 'name'))->get()->keyBy('nama_bayar');
            $this->requireLocalAccounts($db, $payAccounts->pluck('kd_rek')->filter()->all());
            $entries = [];
            foreach ($payments as $payment) {
                $account = $payAccounts->get($payment['name']);
                $this->entry($entries, $account->kd_rek ?? null, $payment['amount']);
                if (! is_numeric($account->ppn) || $account->ppn < 0) {
                    $this->reject('Tarif PPN akun bayar di Khanza tidak valid.');
                }
                $db->table('detail_nota_jalan')->insert([
                    'no_rawat' => $number, 'nama_bayar' => $payment['name'], 'besar_bayar' => $payment['amount'] / 100,
                    'besarppn' => round($payment['amount'] * (float) $account->ppn / 10000),
                ]);
            }
            foreach ($receivables as $receivable) {
                $account = $debtAccounts->get($receivable['name']);
                if (blank($account->kd_pj ?? null)) {
                    $this->reject('Penjamin pada akun piutang belum lengkap.');
                }
                if ($receivable['due'] < $date) {
                    $this->reject('Jatuh tempo piutang tidak boleh sebelum tanggal pembayaran.');
                }
                $this->entry($entries, $account->kd_rek ?? null, $receivable['amount']);
                $db->table('detail_piutang_pasien')->insert([
                    'no_rawat' => $number, 'nama_bayar' => $receivable['name'], 'kd_pj' => $account->kd_pj,
                    'totalpiutang' => $receivable['amount'] / 100, 'sisapiutang' => $receivable['amount'] / 100, 'tgltempo' => $receivable['due'],
                ]);
            }
            if ($debt > 0) {
                $db->table('piutang_pasien')->insert([
                    'no_rawat' => $number, 'tgl_piutang' => $date, 'no_rkm_medis' => $visit->no_rkm_medis,
                    'status' => 'Belum Lunas', 'totalpiutang' => $total / 100, 'uangmuka' => $paid / 100,
                    'sisapiutang' => $debt / 100, 'tgltempo' => min(array_column($receivables, 'due')),
                ]);
            }

            $note = $this->sequence($db->table('nota_jalan'), 'no_nota', str_replace('-', '/', $date).'/RJ', 4);
            $db->table('nota_jalan')->insert(['no_rawat' => $number, 'no_nota' => $note, 'tanggal' => $date, 'jam' => $time]);
            $this->storeBilling($db, $visit, $rows, $note, $date);
            $this->creditCharges($db, $rows, $entries);
            $this->storeJournal($db, $entries, $number, $date, $time, $operator, $debt > 0);

            if ($debt === 0 || $paid > 0) {
                $db->table('tagihan_sadewa')->insert([
                    'no_nota' => $number, 'no_rkm_medis' => $visit->no_rkm_medis, 'nama_pasien' => $visit->nm_pasien,
                    'alamat' => $registration->almt_pj ?? '', 'tgl_bayar' => "$date $time", 'jenis_bayar' => $debt > 0 ? 'Uang Muka' : 'Pelunasan',
                    'jumlah_tagihan' => $total / 100, 'jumlah_bayar' => $paid / 100, 'status' => $debt > 0 ? 'Belum' : 'Sudah', 'petugas' => $operator,
                ]);
            }
            $db->table('reg_periksa')->where('no_rawat', $number)->update(['status_bayar' => 'Sudah Bayar']);
            $db->table('temporary_tambahan_potongan')->where('no_rawat', $number)->delete();

            return $note;
        }, attempts: 3);
    }

    private function requireLocalAccounts(Connection $db, array $codes): void
    {
        if ($codes === []) {
            return;
        }
        foreach (['set_akun_bankjateng', 'set_akun_bankpapua', 'set_akun_bankjabar', 'set_akun_bankbri', 'set_akun_mandiri'] as $table) {
            if ($db->getSchemaBuilder()->hasTable($table) && $db->table($table)->whereIn('kd_rek', $codes)->exists()) {
                $this->reject('Akun bank terintegrasi harus diproses melalui Khanza Desktop.');
            }
        }
    }

    private function storeBilling(Connection $db, object $visit, Collection $rows, string $note, string $date): void
    {
        $records = [
            ['no' => 'No.Nota', 'nm_perawatan' => ': '.$note],
            ['no' => 'Unit/Instansi', 'nm_perawatan' => ': '.($visit->nm_poli ?? '')],
            ['no' => 'No.RM', 'nm_perawatan' => ': '.$visit->no_rkm_medis],
            ['no' => 'Nama Pasien', 'nm_perawatan' => ': '.($visit->nm_pasien ?? '')],
        ];
        foreach ($rows as $row) {
            $records[] = [
                'nm_perawatan' => mb_substr($row['name'], 0, 200), 'pemisah' => ':', 'biaya' => $row['unit'],
                'jumlah' => $row['qty'], 'tambahan' => $row['extra'], 'totalbiaya' => $this->cents($row['total']) / 100, 'status' => $row['category'],
            ];
        }
        foreach ($records as $index => $record) {
            $records[$index] = $record + [
                'noindex' => $index, 'no_rawat' => $visit->no_rawat, 'tgl_byr' => $date, 'no' => '', 'pemisah' => '',
                'biaya' => 0, 'jumlah' => 0, 'tambahan' => 0, 'totalbiaya' => 0, 'status' => '-',
            ];
            ksort($records[$index]);
        }
        foreach (array_chunk($records, 100) as $chunk) {
            $db->table('billing')->insert($chunk);
        }
    }

    private function creditCharges(Connection $db, Collection $rows, array &$entries): void
    {
        $settings = $db->table('set_akun_ralan')->first();
        foreach ($rows as $row) {
            $amount = $this->cents($row['total']);
            if ($amount === 0) {
                continue;
            }
            $field = match ($row['category']) {
                'Registrasi' => 'Registrasi_Ralan',
                'Tambahan' => 'Tambahan_Ralan',
                'Potongan' => 'Potongan_Ralan',
                'Ralan Dokter', 'Ralan Dokter Paramedis', 'Ralan Paramedis' => 'Suspen_Piutang_Tindakan_Ralan',
                'Laborat' => 'Suspen_Piutang_Laborat_Ralan',
                'Radiologi' => 'Suspen_Piutang_Radiologi_Ralan',
                'Operasi' => 'Suspen_Piutang_Operasi_Ralan',
                'Obat' => in_array($row['name'], ['Obat & BHP', 'PPN Obat'], true) ? 'Obat_Ralan' : 'Suspen_Piutang_Obat_Ralan',
                default => null,
            };
            $account = $field === null ? null : ($settings->$field ?? null);
            if ($row['category'] === 'Obat' && $row['name'] === 'PPN Obat') {
                $account = $db->table('set_akun')->value('PPN_Keluaran') ?: $account;
            }
            $this->entry($entries, $account, max(0, -$amount), max(0, $amount));
        }
    }

    private function storeJournal(Connection $db, array $entries, string $visit, string $date, string $time, string $operator, bool $debt): void
    {
        if ($entries === []) {
            return;
        }
        if (array_sum(array_column($entries, 'debet')) !== array_sum(array_column($entries, 'kredit'))) {
            $this->reject('Jurnal tidak seimbang. Pembayaran dibatalkan.');
        }
        if ($db->table('rekening')->whereIn('kd_rek', array_column($entries, 'kd_rek'))->distinct()->count('kd_rek') !== count($entries)) {
            $this->reject('Ada akun jurnal yang belum terdaftar di rekening Khanza.');
        }
        $number = $this->sequence($db->table('jurnal'), 'no_jurnal', 'JR'.str_replace('-', '', $date), 6);
        $db->table('jurnal')->insert([
            'no_jurnal' => $number, 'no_bukti' => $visit, 'tgl_jurnal' => $date, 'jam_jurnal' => $time, 'jenis' => 'U',
            'keterangan' => ($debt ? 'PIUTANG' : 'PEMBAYARAN').' PASIEN RAWAT JALAN '.$visit.', DIPOSTING OLEH '.$operator,
        ]);
        $db->table('detailjurnal')->insert(array_map(fn (array $entry): array => [
            'no_jurnal' => $number, 'kd_rek' => $entry['kd_rek'], 'debet' => $entry['debet'] / 100, 'kredit' => $entry['kredit'] / 100,
        ], array_values($entries)));
    }

    private function sequence(Builder $table, string $column, string $prefix, int $width): string
    {
        $end = str_repeat('9', $width);
        $last = $table->whereBetween($column, [$prefix.str_repeat('0', $width), $prefix.$end])
            ->orderByDesc($column)->lockForUpdate()->first([$column]);
        $sequence = $last === null ? 1 : (int) substr($last->$column, -$width) + 1;
        if ($sequence > (int) $end) {
            $this->reject('Urutan nomor transaksi untuk hari ini sudah habis.');
        }

        return $prefix.str_pad((string) $sequence, $width, '0', STR_PAD_LEFT);
    }

    private function entry(array &$entries, ?string $account, int $debit, int $credit = 0): void
    {
        if (blank($account)) {
            $this->reject('Kode rekening bayar, piutang, atau jurnal rawat jalan belum lengkap.');
        }
        $entries[$account] ??= ['kd_rek' => $account, 'debet' => 0, 'kredit' => 0];
        $entries[$account]['debet'] += $debit;
        $entries[$account]['kredit'] += $credit;
    }

    private function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
