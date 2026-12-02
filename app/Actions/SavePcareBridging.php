<?php

namespace App\Actions;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Throwable;

class SavePcareBridging
{
    public function __construct(private PcareClient $pcare) {}

    public function submit(array $input, array $context, bool $withVisit, ?string $referral, int $tacc, string $reason): string
    {
        $fields = [
            'tglDaftar' => ['required', 'date_format:Y-m-d'],
            'kunjSakit' => ['required', Rule::in(['true', 'false'])],
            'kdTkp' => ['required', Rule::in(['10', '20', '50'])],
        ];
        $vitals = ['sistole' => 'sistole', 'diastole' => 'diastole', 'beratBadan' => 'bb', 'tinggiBadan' => 'tb',
            'respRate' => 'respiratory-rate', 'lingkarPerut' => 'lp', 'heartRate' => 'heart-rate'];
        foreach ($vitals as $key => $field) {
            $decimal = in_array($key, ['beratBadan', 'tinggiBadan', 'lingkarPerut'], true);
            $fields[$field] = ['nullable', 'string', $decimal ? 'regex:/^\d{1,3}([.,]\d{1,2})?$/D' : 'regex:/^\d{1,3}$/D', 'max:'.($decimal ? 5 : 3)];
        }
        $fields['suhu'] = ['nullable', 'string', 'max:5', 'regex:/^\d{1,2}([.,]\d{1,2})?$/D'];
        if ($withVisit) {
            $fields += [
                'tglPulang' => ['required', 'date_format:Y-m-d', 'after_or_equal:tglDaftar'],
                'kode-tenaga-medis' => ['required', 'string', 'max:20'],
                'tenaga-medis' => ['required', 'string', 'max:50'],
                'kode-kesadaran' => ['required', 'string', 'max:5'],
                'kesadaran' => ['required', 'string', 'max:50'],
                'kode-diagnosa-1' => ['required', 'string', 'max:10'],
                'diagnosa-1' => ['required', 'string', 'max:400'],
                'kode-diagnosa-2' => ['nullable', 'string', 'max:10'],
                'diagnosa-2' => ['nullable', 'string', 'max:400'],
                'kode-diagnosa-3' => ['nullable', 'string', 'max:10'],
                'diagnosa-3' => ['nullable', 'string', 'max:400'],
                'kode-alergi-makanan' => ['required', 'string', 'max:5'],
                'alergi-makanan' => ['required', 'string', 'max:50'],
                'kode-alergi-udara' => ['required', 'string', 'max:5'],
                'alergi-udara' => ['required', 'string', 'max:25'],
                'kode-alergi-obat' => ['required', 'string', 'max:5'],
                'alergi-obat' => ['required', 'string', 'max:50'],
                'kode-prognosa' => ['required', 'string', 'max:5'],
                'prognosa' => ['required', 'string', 'max:100'],
                'anamnesa' => ['nullable', 'string', 'max:'.match ($referral) {
                    'subspesialis' => 200, null => 300, default => 400
                }],
                'terapi-obat' => ['nullable', 'string', 'max:'.($referral === null ? 2000 : 400)],
                'terapi-non-obat' => ['nullable', 'string', 'max:'.(in_array($referral, ['khusus', 'thalassemia-hemofilia'], true) ? 400 : 2000)],
                'bmhp' => ['nullable', 'string', 'max:'.(in_array($referral, ['khusus', 'thalassemia-hemofilia'], true) ? 200 : 2000)],
                'catatan' => ['nullable', 'string', 'max:150'],
                'jadwalFaskes' => ['nullable', 'string', 'max:2000'],
            ];
        }
        $validation = Validator::make($input, $fields, [], [
            'tglDaftar' => 'tanggal daftar', 'tglPulang' => 'tanggal pulang',
            'kode-tenaga-medis' => 'kode tenaga medis', 'kode-diagnosa-1' => 'kode diagnosa 1',
        ]);
        if ($validation->fails()) {
            $this->fail($validation->errors()->first());
        }
        $form = $validation->validated();
        $card = $context['card'];
        $provider = $context['provider'];
        if (! preg_match('/^[0-9]{13}$/D', $card) || ! preg_match('/^[A-Za-z0-9]{1,15}$/D', $provider)
            || blank($context['poliCode']) || mb_strlen($context['poliCode']) > 5
            || blank($context['poliName']) || mb_strlen($context['poliName']) > 50
            || blank($context['identity']['nm_pasien']) || mb_strlen($context['identity']['nm_pasien']) > 40) {
            $this->fail('Pastikan kartu dan kode provider peserta terverifikasi serta poli sudah dipetakan ke PCare.');
        }

        $metrics = [];
        foreach ($vitals as $key => $field) {
            $metrics[$key] = (float) str_replace(',', '.', (string) ($form[$field] ?? 0)) + 0;
        }
        $temperature = str_replace('.', ',', (string) ($form['suhu'] ?? ''));
        $complaint = $context['complaint'] ?: null;
        if (mb_strlen($complaint ?? '') > 400) {
            $this->fail('Keluhan dari pemeriksaan melebihi 400 karakter. Periksa kembali catatan pemeriksaan sebelum mengirim.');
        }
        $registration = [
            'kdProviderPeserta' => $provider,
            'tglDaftar' => $this->apiDate($form['tglDaftar']),
            'noKartu' => $card, 'kdPoli' => $context['poliCode'], 'keluhan' => $complaint,
            'kunjSakit' => $form['kunjSakit'] === 'true', ...$metrics, 'rujukBalik' => 0, 'kdTkp' => $form['kdTkp'],
        ];
        $registrationRow = array_replace($registration, [
            'tglDaftar' => $form['tglDaftar'], 'nmPoli' => $context['poliName'], 'keluhan' => $complaint ?? '',
            'lingkar_perut' => $metrics['lingkarPerut'], 'suhu' => $temperature ?: null,
            'kunjSakit' => $registration['kunjSakit'] ? 'Kunjungan Sakit' : 'Kunjungan Sehat',
            'kdTkp' => ['10' => '10 Rawat Jalan', '20' => '20 Rawat Inap', '50' => '50 Promotif Preventif'][$form['kdTkp']],
        ]);
        unset($registrationRow['lingkarPerut']);
        if (! $withVisit) {
            return $this->handle($context['identity'], $registration, $registrationRow, null, null, []);
        }
        if (! in_array($referral, [null, 'subspesialis', 'khusus', 'thalassemia-hemofilia'], true)) {
            $this->fail('Pilih jenis rujukan terlebih dahulu.');
        }
        $routing = $this->referral($referral, $context, $form);
        $taccNames = [-1 => 'Tanpa TACC', 1 => 'Time', 2 => 'Age', 3 => 'Complication', 4 => 'Comorbidity'];
        if (! isset($taccNames[$tacc])) {
            $this->fail('Pilih TACC yang tersedia.');
        }
        $reason = match ($tacc) {
            -1 => null,
            3 => $form['kode-diagnosa-1'].' - '.$form['diagnosa-1'],
            default => trim($reason),
        };
        if ($reason !== null && (blank($reason) || mb_strlen($reason) > 400)) {
            $this->fail('Alasan TACC diperlukan dan maksimal 400 karakter.');
        }

        $visit = [
            'noKunjungan' => null, 'noKartu' => $card, 'tglDaftar' => $registration['tglDaftar'],
            'kdPoli' => $routing['special'] ? null : $context['poliCode'], 'keluhan' => $complaint,
            'kdSadar' => $form['kode-kesadaran'], ...$metrics,
            'kdStatusPulang' => $referral === null ? '3' : '4',
            'tglPulang' => $this->apiDate($form['tglPulang']), 'kdDokter' => $form['kode-tenaga-medis'],
            'kdDiag1' => $form['kode-diagnosa-1'], 'kdDiag2' => $form['kode-diagnosa-2'] ?? null, 'kdDiag3' => $form['kode-diagnosa-3'] ?? null,
            'kdPoliRujukInternal' => null, 'rujukLanjut' => $routing['payload'],
            'kdTacc' => $tacc, 'alasanTacc' => $reason,
            'anamnesa' => $form['anamnesa'] ?? '', 'alergiMakan' => $form['kode-alergi-makanan'],
            'alergiUdara' => $form['kode-alergi-udara'], 'alergiObat' => $form['kode-alergi-obat'],
            'kdPrognosa' => $form['kode-prognosa'], 'terapiObat' => $form['terapi-obat'] ?? '',
            'terapiNonObat' => $form['terapi-non-obat'] ?? '', 'bmhp' => $form['bmhp'] ?? '', 'suhu' => $temperature,
        ];
        $row = [
            'tglDaftar' => $form['tglDaftar'], 'noKartu' => $card, 'kdPoli' => $visit['kdPoli'],
            'nmPoli' => $context['poliName'], 'keluhan' => $complaint, 'kdSadar' => $visit['kdSadar'],
            'nmSadar' => $form['kesadaran'], ...$metrics, 'kdStatusPulang' => $visit['kdStatusPulang'],
            'nmStatusPulang' => $referral === null ? 'Berobat Jalan' : 'Rujuk Lanjut', 'tglPulang' => $form['tglPulang'],
            'kdDokter' => $visit['kdDokter'], 'nmDokter' => $form['tenaga-medis'],
            'kdDiag1' => $visit['kdDiag1'], 'nmDiag1' => $form['diagnosa-1'],
            'kdDiag2' => $visit['kdDiag2'], 'nmDiag2' => $form['diagnosa-2'] ?? null,
            'kdDiag3' => $visit['kdDiag3'], 'nmDiag3' => $form['diagnosa-3'] ?? null,
            'anamnesa' => $visit['anamnesa'], 'KdAlergiMakanan' => $visit['alergiMakan'], 'NmAlergiMakanan' => $form['alergi-makanan'],
            'KdAlergiUdara' => $visit['alergiUdara'], 'NmAlergiUdara' => $form['alergi-udara'],
            'KdAlergiObat' => $visit['alergiObat'], 'NmAlergiObat' => $form['alergi-obat'],
            'KdPrognosa' => $visit['kdPrognosa'], 'NmPrognosa' => $form['prognosa'],
            'terapi' => $visit['terapiObat'], 'bmhp' => $visit['bmhp'], 'suhu' => $temperature,
        ];
        if ($routing['special']) {
            $row += ['terapiObat' => $visit['terapiObat'], 'terapiNonObat' => $visit['terapiNonObat']];
        } else {
            $row['terapi_non_obat'] = $visit['terapiNonObat'];
        }
        if ($referral === null) {
            $row['status'] = 'Terkirim';
        } else {
            $row += ['kdTACC' => $tacc, 'nmTACC' => $taccNames[$tacc], 'alasanTACC' => $reason] + $routing['row'];
        }

        return $this->handle($context['identity'], $registration, $registrationRow, $visit, $routing['table'], $row);
    }

    private function referral(?string $type, array $context, array $form): array
    {
        if ($type === null) {
            return ['special' => false, 'table' => 'pcare_kunjungan_umum', 'payload' => null, 'row' => []];
        }
        $date = $context['referralDate'];
        if (Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->fails() || $date < $form['tglDaftar']) {
            $this->fail('Tanggal estimasi rujuk harus valid dan sama dengan atau sesudah tanggal daftar.');
        }
        $special = $type !== 'subspesialis';
        $provider = $context['destination'];
        $subspecialist = $context['subspecialist'];
        $facility = $context['facility'];
        $kind = $context['kind'];
        if (blank($provider['code'] ?? null) || (! $special && blank($subspecialist['code'] ?? null))
            || ($special && blank($kind['code'] ?? null))
            || ($type === 'thalassemia-hemofilia' && blank($subspecialist['code'] ?? null))) {
            $this->fail('Lengkapi pilihan rujukan dan pilih PPK tujuan sebelum menyimpan.');
        }
        if (mb_strlen($provider['code']) > 15 || mb_strlen($provider['name']) > ($special ? 225 : 100)
            || mb_strlen($subspecialist['code'] ?? '') > 5 || mb_strlen($subspecialist['name'] ?? '') > 50
            || mb_strlen($facility['code'] ?? '') > 5 || mb_strlen($facility['name'] ?? '') > 50) {
            $this->fail('Referensi tujuan melebihi panjang kolom yang tersedia di Khanza.');
        }

        $row = ['tglEstRujuk' => $date, 'kdPPK' => $provider['code'],
            'kdSubSpesialis' => $subspecialist['code'] ?? null, 'nmSubSpesialis' => $subspecialist['name'] ?? null];
        if ($special) {
            $row += ['kdKhusus' => $kind['code'], 'nmKhusus' => $kind['name'],
                'catatan' => $form['catatan'] ?? null, 'NmPPKRujukanKhusus' => $provider['name']];
        } else {
            $row += ['nmPPK' => $provider['name'], 'kdSarana' => $facility['code'] ?? null,
                'nmSarana' => $facility['name'] ?? null, 'jadwalFaskes' => $form['jadwalFaskes'] ?? ($provider['schedule'] ?? null)];
        }

        return [
            'special' => $special, 'table' => $special ? 'pcare_rujuk_khusus' : 'pcare_rujuk_subspesialis', 'row' => $row,
            'payload' => [
                'kdppk' => $provider['code'], 'tglEstRujuk' => $this->apiDate($date),
                'subSpesialis' => $special ? null : ['kdSubSpesialis1' => $subspecialist['code'], 'kdSarana' => $facility['code'] ?? null],
                'khusus' => $special ? ['kdKhusus' => $kind['code'], 'kdSubSpesialis' => $subspecialist['code'] ?? null,
                    'catatan' => $form['catatan'] ?? null] : null,
            ],
        ];
    }

    private function apiDate(string $date): string
    {
        return (new DateTimeImmutable($date))->format('d-m-Y');
    }

    private function handle(array $identity, array $registration, array $registrationRow, ?array $visit, ?string $table, array $visitRow): string
    {
        $db = DB::connection('khanza');
        $noRawat = $identity['no_rawat'];
        $existing = $db->table('pcare_pendaftaran')->where('no_rawat', $noRawat)->first();
        $visitExists = false;
        foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $historyTable) {
            $number = $db->table($historyTable)->where('no_rawat', $noRawat)->value('noKunjungan');
            $visitExists = $visitExists || filled($number);
        }

        if ($existing?->status === 'Terkirim') {
            if ($existing->noKartu !== $registration['noKartu'] || $existing->kdPoli !== $registration['kdPoli']
                || $existing->tglDaftar !== $registrationRow['tglDaftar']) {
                $this->fail('Pendaftaran PCare yang sudah tercatat memakai kartu, poli, atau tanggal berbeda. Periksa data sebelum melanjutkan.');
            }
            if (! PcareClient::validBridgingIdentifier('noUrut', (string) $existing->noUrut)) {
                $this->fail('Pendaftaran tercatat tanpa nomor urut yang valid. Cocokkan data dengan PCare sebelum melanjutkan.');
            }
        } elseif ($visitExists) {
            $this->fail('Kunjungan PCare sudah tercatat. Cocokkan pendaftarannya sebelum mengirim ulang.');
        } else {
            $this->send('pendaftaran', $noRawat, $registration, function (string $number) use ($db, $identity, $registrationRow): void {
                $db->transaction(function () use ($db, $identity, $registrationRow, $number): void {
                    $record = $db->table('pcare_pendaftaran')->where('no_rawat', $identity['no_rawat'])->lockForUpdate()->first();
                    if ($record?->status === 'Terkirim') {
                        if ($record->noUrut !== $number || $record->noKartu !== $registrationRow['noKartu']
                            || $record->kdPoli !== $registrationRow['kdPoli'] || $record->tglDaftar !== $registrationRow['tglDaftar']) {
                            $this->fail('Pendaftaran di Khanza berubah selama pengiriman.');
                        }

                        return;
                    }
                    $db->table('pcare_pendaftaran')->updateOrInsert(
                        ['no_rawat' => $identity['no_rawat']], $identity + $registrationRow + ['noUrut' => $number, 'status' => 'Terkirim'],
                    );
                });
            });
        }

        if ($visit === null || $table === null) {
            return $existing?->status === 'Terkirim' ? 'Pendaftaran PCare sudah tercatat.' : 'Pendaftaran PCare tersimpan.';
        }
        if ($visitExists) {
            return 'Kunjungan PCare sudah tercatat.';
        }

        try {
            $this->send('kunjungan', $noRawat, $visit, function (string $number) use ($db, $identity, $table, $visitRow): void {
                $db->transaction(function () use ($db, $identity, $table, $visitRow, $number): void {
                    foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $historyTable) {
                        $existing = $db->table($historyTable)->where('no_rawat', $identity['no_rawat'])->lockForUpdate()->value('noKunjungan');
                        if (filled($existing)) {
                            if ($existing !== $number || $historyTable !== $table) {
                                $this->fail('Kunjungan di Khanza berubah selama pengiriman.');
                            }

                            return;
                        }
                    }
                    $db->table($table)->updateOrInsert(
                        ['no_rawat' => $identity['no_rawat']], $identity + $visitRow + ['noKunjungan' => $number],
                    );
                });
            });
        } catch (ValidationException $failure) {
            $this->fail('Pendaftaran PCare sudah tercatat. '.$failure->getMessage());
        }

        return $table === 'pcare_kunjungan_umum' ? 'Kunjungan PCare tersimpan.' : 'Rujukan PCare tersimpan.';
    }

    private function send(string $endpoint, string $key, array $payload, callable $persist): void
    {
        try {
            $this->pcare->ensureConfigured();
        } catch (Throwable) {
            $this->fail('Konfigurasi PCare belum siap. Periksa Base URL dan kredensial Bridging.');
        }
        $reference = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'simrs-cppt-pcare|'.$endpoint.'|'.$key);
        $journal = DB::table('bridging_logs')->where('reference', $reference);
        $claimed = $journal->insertOrIgnore([
            'reference' => $reference, 'user_id' => auth()->id(), 'client_ip' => request()->ip(), 'service' => 'PCare',
            'operation' => 'CPPT '.$endpoint, 'method' => 'POST', 'url' => '{base-url}/'.$endpoint,
            'headers' => '{}', 'outcome' => 'pending', 'duration_ms' => 0, 'created_at' => now(),
        ]);
        if (! $claimed) {
            $claimed = DB::transaction(function () use ($journal, $endpoint): bool {
                $previous = (clone $journal)->where('outcome', 'rejected')->lockForUpdate()->first();
                if ($previous === null) {
                    return false;
                }
                $archive = (array) $previous;
                unset($archive['id']);
                $archive['reference'] = (string) Uuid::uuid4();
                DB::table('bridging_logs')->insert($archive);
                $journal->update([
                    'outcome' => 'pending', 'user_id' => auth()->id(), 'client_ip' => request()->ip(),
                    'url' => '{base-url}/'.$endpoint, 'headers' => '{}', 'payload' => null,
                    'response' => null, 'http_status' => null, 'bpjs_code' => null, 'duration_ms' => 0, 'created_at' => now(),
                ]);

                return true;
            });
        }
        $stage = ucfirst($endpoint);
        if (! $claimed) {
            $this->fail($stage.' sudah diproses atau hasil sebelumnya belum pasti. Cocokkan data Khanza dan PCare sebelum mengulang. Ref. '.$reference);
        }

        $started = hrtime(true);
        $result = [];
        $outcome = 'uncertain';
        try {
            $result = $this->pcare->postBridging($endpoint, $payload, fn (array $trace) => $journal->update($trace));
            $identifier = $result['identifier'];
            if ($result['state'] === 'duplicate' && $endpoint === 'pendaftaran') {
                $identifier = $this->pcare->findBridgingRegistration($payload['noKartu'], $payload['kdPoli'], $payload['tglDaftar']);
            }
            if ($identifier !== null) {
                $persist($identifier);
                $outcome = 'success';
            } elseif ($result['state'] === 'rejected') {
                $outcome = 'rejected';
            }
        } catch (Throwable) {
            // Keep the claim closed when the remote result or the local write cannot be confirmed.
        } finally {
            $journal->update([
                'outcome' => $outcome, 'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }
        if ($outcome === 'rejected') {
            $code = $result['bpjs_code'] ?? $result['http_status'] ?? null;
            $this->fail($stage.' ditolak PCare'.($code ? ' (kode '.$code.')' : '').'. Periksa data dan konfigurasi sebelum mencoba lagi. Ref. '.$reference);
        }
        if ($outcome !== 'success') {
            $this->fail($stage.' belum dapat dipastikan. Cocokkan data Khanza dan PCare sebelum mengulang. Ref. '.$reference);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pcareSave' => $message]);
    }
}
