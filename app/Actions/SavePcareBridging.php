<?php

namespace App\Actions;

use App\Support\BpjsRequestLog;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SavePcareBridging
{
    public function __construct(private PcareClient $pcare) {}

    public function submit(array $input, array $context, bool $withVisit, ?string $referral, int $tacc, string $reason, ?array $edit = null): string
    {
        if ($edit !== null) {
            $withVisit = true;
            $input['tglDaftar'] = $edit['date'];
            $input['kunjSakit'] = 'true';
            $input['kdTkp'] = $edit['careCode'] ?? '10';
        }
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
        if (! preg_match('/^[0-9]{13}$/D', $card) || ($edit === null && (! preg_match('/^[A-Za-z0-9]{1,15}$/D', $provider)
            || blank($context['poliCode']) || mb_strlen($context['poliCode']) > 5
            || blank($context['poliName']) || mb_strlen($context['poliName']) > 50
            || blank($context['identity']['nm_pasien']) || mb_strlen($context['identity']['nm_pasien']) > 40))) {
            $this->fail('Pastikan kartu dan kode provider peserta terverifikasi serta poli sudah dipetakan ke PCare.');
        }

        $metrics = [];
        foreach ($vitals as $key => $field) {
            $metrics[$key] = (float) str_replace(',', '.', (string) ($form[$field] ?? 0)) + 0;
        }
        $temperature = str_replace(',', '.', (string) ($form['suhu'] ?? ''));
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
        $createReferral = ($edit['table'] ?? null) === 'pcare_kunjungan_umum' && $referral !== null;
        $discharge = ($referral === null || $edit !== null) && ! $createReferral ? ($context['dischargeStatus'] ?? null) : null;
        $selectedStatus = $discharge['code'] ?? null;
        if ($referral === null && $selectedStatus === '4') {
            $this->fail('Aktifkan Rujuk Lanjut untuk menggunakan status pulang rujukan.');
        }
        if ($referral !== null && $selectedStatus !== null && ! in_array($selectedStatus, ['3', '4'], true)) {
            $this->fail('Pilih Rujuk Vertikal untuk mempertahankan rujukan atau Berobat Jalan untuk membatalkannya.');
        }
        $cancelReferral = $edit !== null && $referral !== null && $selectedStatus === '3';
        $statusCode = $createReferral ? '4' : ($selectedStatus ?? $edit['statusCode'] ?? ($referral === null ? '3' : '4'));
        $statusName = match ($statusCode) {
            '3' => 'Berobat Jalan',
            '4' => 'Rujuk Vertikal',
            default => $discharge['name'] ?? $edit['statusName'] ?? '',
        };
        $taccNames = [-1 => 'Tanpa TACC', 1 => 'Time', 2 => 'Age', 3 => 'Complication', 4 => 'Comorbidity'];
        if ($edit !== null) {
            $taccNames[0] = 'Tanpa TACC';
        }
        if (! isset($taccNames[$tacc])) {
            $this->fail('Pilih TACC yang tersedia.');
        }
        $reason = match ($tacc) {
            -1, 0 => null,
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
            'kdStatusPulang' => $statusCode,
            'tglPulang' => $this->apiDate($form['tglPulang']), 'kdDokter' => $form['kode-tenaga-medis'],
            'kdDiag1' => $form['kode-diagnosa-1'],
            'kdDiag2' => blank($form['kode-diagnosa-2'] ?? null) ? null : $form['kode-diagnosa-2'],
            'kdDiag3' => blank($form['kode-diagnosa-3'] ?? null) ? null : $form['kode-diagnosa-3'],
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
            'nmStatusPulang' => $statusName, 'tglPulang' => $form['tglPulang'],
            'kdDokter' => $visit['kdDokter'], 'nmDokter' => $form['tenaga-medis'],
            'kdDiag1' => $visit['kdDiag1'], 'nmDiag1' => $form['diagnosa-1'],
            'kdDiag2' => $form['kode-diagnosa-2'] ?? null, 'nmDiag2' => $form['diagnosa-2'] ?? null,
            'kdDiag3' => $form['kode-diagnosa-3'] ?? null, 'nmDiag3' => $form['diagnosa-3'] ?? null,
            'anamnesa' => $visit['anamnesa'], 'KdAlergiMakanan' => $visit['alergiMakan'], 'NmAlergiMakanan' => $form['alergi-makanan'],
            'KdAlergiUdara' => $visit['alergiUdara'], 'NmAlergiUdara' => $form['alergi-udara'],
            'KdAlergiObat' => $visit['alergiObat'], 'NmAlergiObat' => $form['alergi-obat'],
            'KdPrognosa' => $visit['kdPrognosa'], 'NmPrognosa' => $form['prognosa'],
            'terapi' => $visit['terapiObat'], 'bmhp' => $visit['bmhp'], 'suhu' => $temperature,
        ];
        if ($routing['special'] && ! $cancelReferral) {
            $row += ['terapiObat' => $visit['terapiObat'], 'terapiNonObat' => $visit['terapiNonObat']];
        } else {
            $row['terapi_non_obat'] = $visit['terapiNonObat'];
        }
        if ($referral === null || $cancelReferral) {
            $row['status'] = 'Terkirim';
        } else {
            $row += ['kdTACC' => $tacc, 'nmTACC' => $taccNames[$tacc], 'alasanTACC' => $reason] + $routing['row'];
        }

        if ($edit !== null) {
            if ((! $createReferral && $edit['table'] !== $routing['table']) || ! PcareClient::validBridgingIdentifier('noKunjungan', $edit['number'])) {
                $this->fail('Jenis rujukan dan nomor kunjungan harus sesuai dengan riwayat PCare.');
            }
            $visit['noKunjungan'] = $edit['number'];
            unset($visit['tglDaftar'], $visit['kdPoli']);
            $destinationTable = $cancelReferral ? 'pcare_kunjungan_umum' : $routing['table'];
            if ($destinationTable === $edit['table']) {
                unset($row['tglDaftar'], $row['kdPoli'], $row['nmPoli'], $row['noKartu'], $row['status']);
            }

            return $this->updateVisit($context['identity']['no_rawat'], $card, $edit, $visit, $row, $destinationTable);
        }

        return $this->handle($context['identity'], $registration, $registrationRow, $visit, $routing['table'], $row);
    }

    private function updateVisit(string $noRawat, string $card, array $edit, array $payload, array $values, string $destinationTable): string
    {
        $lock = Cache::lock('pcare-bridging:'.$noRawat, 720);
        $result = $lock->get(function () use ($noRawat, $card, $edit, $payload, $values, $destinationTable): string {
            $db = DB::connection('khanza');
            $record = $db->table($edit['table'])->where([
                'no_rawat' => $noRawat, 'noKunjungan' => $edit['number'], 'noKartu' => $card,
            ]);
            if (! (clone $record)->exists()) {
                $this->fail('Riwayat PCare sudah berubah. Buka ulang data sebelum mengedit.');
            }

            $moving = $destinationTable !== $edit['table'];
            $destination = $db->table($destinationTable)->where('no_rawat', $noRawat);
            if ($moving && $destination->exists()) {
                $this->fail('Riwayat tujuan sudah tercatat. Periksa sebelum mengubah jenis kunjungan.');
            }

            $cancelReferral = $moving && $destinationTable === 'pcare_kunjungan_umum';
            $registration = $cancelReferral ? $db->table('pcare_pendaftaran')->where('no_rawat', $noRawat)->first(['kdPoli', 'nmPoli']) : null;
            $examinations = $db->table('pemeriksaan_ralan')->where('no_rawat', $noRawat);
            $exam = (clone $examinations)->orderByDesc('tgl_perawatan')->orderByDesc('jam_rawat')
                ->first(['tgl_perawatan', 'jam_rawat']);
            $feedback = $this->send('kunjungan', $payload, function () use ($db, $record, $destination, $values, $moving, $destinationTable, $registration, $examinations, $exam, $payload): void {
                $db->transaction(function () use ($db, $record, $destination, $values, $moving, $destinationTable, $registration, $examinations, $exam, $payload): void {
                    if ($exam !== null) {
                        $examinations->where((array) $exam)->update($this->examinationValues($payload));
                    }

                    if (! $moving) {
                        $record->update($values);

                        return;
                    }

                    $source = (clone $record)->lockForUpdate()->first();
                    if ($source === null || $destination->lockForUpdate()->first(['no_rawat']) !== null) {
                        $this->fail('Riwayat kunjungan berubah saat pengiriman.');
                    }

                    if (isset($source->created_at) && $db->getSchemaBuilder()->hasColumn($destinationTable, 'created_at')) {
                        $values['created_at'] = $source->created_at;
                    }

                    $destination->insert(array_replace($values, [
                        'no_rawat' => $source->no_rawat, 'noKunjungan' => $source->noKunjungan,
                        'no_rkm_medis' => $source->no_rkm_medis, 'nm_pasien' => $source->nm_pasien,
                        'kdPoli' => $destinationTable === 'pcare_rujuk_khusus' ? null : ($source->kdPoli ?: ($registration->kdPoli ?? $values['kdPoli'])),
                        'nmPoli' => $source->nmPoli ?: ($registration->nmPoli ?? $values['nmPoli']),
                    ]));
                    $record->delete();
                }, attempts: 3);
            }, 'PUT');

            return (match (true) {
                $cancelReferral => 'Rujukan PCare dibatalkan dan kunjungan umum tersimpan.',
                $moving => 'Kunjungan PCare berhasil diubah menjadi rujukan.',
                default => 'Perubahan kunjungan PCare tersimpan.',
            }).$feedback;
        });
        if ($result === false) {
            $this->fail('No. Rawat ini sedang diproses. Tunggu proses selesai sebelum mencoba lagi.');
        }

        return $result;
    }

    private function examinationValues(array $payload): array
    {
        $values = [
            'keluhan' => $payload['keluhan'] ?? '',
            'pemeriksaan' => $payload['anamnesa'],
            'rtl' => $payload['terapiObat'],
            'instruksi' => $payload['terapiNonObat'],
            'tensi' => $payload['sistole'].'/'.$payload['diastole'],
            'berat' => (string) $payload['beratBadan'],
            'tinggi' => (string) $payload['tinggiBadan'],
            'respirasi' => (string) $payload['respRate'],
            'lingkar_perut' => (string) $payload['lingkarPerut'],
            'nadi' => (string) $payload['heartRate'],
            'suhu_tubuh' => $payload['suhu'],
        ];

        $consciousness = match ($payload['kdSadar']) {
            '01' => 'Compos Mentis',
            '02' => 'Somnolence',
            '03' => 'Sopor',
            '04' => 'Coma',
            default => null,
        };
        if ($consciousness !== null) {
            $values['kesadaran'] = $consciousness;
        }

        return $values;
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
            $this->fail('Referensi tujuan terlalu panjang untuk disimpan.');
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
        $lock = Cache::lock('pcare-bridging:'.$identity['no_rawat'], 720);
        $result = $lock->get(fn (): string => $this->save($identity, $registration, $registrationRow, $visit, $table, $visitRow));
        if ($result === false) {
            $this->fail('No. Rawat ini sedang diproses. Tunggu proses selesai sebelum mencoba lagi.');
        }

        return $result;
    }

    private function save(array $identity, array $registration, array $registrationRow, ?array $visit, ?string $table, array $visitRow): string
    {
        $db = DB::connection('khanza');
        $noRawat = $identity['no_rawat'];
        $existing = $db->table('pcare_pendaftaran')->where('no_rawat', $noRawat)->first();
        $visitExists = false;
        foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $historyTable) {
            $number = $db->table($historyTable)->where('no_rawat', $noRawat)->value('noKunjungan');
            $visitExists = $visitExists || filled($number);
        }

        $registrationFeedback = '';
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
            $registrationFeedback = $this->send('pendaftaran', $registration, function (string $number) use ($db, $identity, $registrationRow): void {
                $db->transaction(function () use ($db, $identity, $registrationRow, $number): void {
                    $record = $db->table('pcare_pendaftaran')->where('no_rawat', $identity['no_rawat'])->lockForUpdate()->first();
                    if ($record?->status === 'Terkirim') {
                        if ($record->noUrut !== $number || $record->noKartu !== $registrationRow['noKartu']
                            || $record->kdPoli !== $registrationRow['kdPoli'] || $record->tglDaftar !== $registrationRow['tglDaftar']) {
                            $this->fail('Data pendaftaran berubah selama pengiriman.');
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
            return $existing?->status === 'Terkirim' ? 'Pendaftaran PCare sudah tercatat.' : 'Pendaftaran PCare tersimpan.'.$registrationFeedback;
        }
        if ($visitExists) {
            return 'Kunjungan PCare sudah tercatat.';
        }

        try {
            $visitFeedback = $this->send('kunjungan', $visit, function (string $number) use ($db, $identity, $table, $visitRow): void {
                $db->transaction(function () use ($db, $identity, $table, $visitRow, $number): void {
                    $db->table('reg_periksa')->where('no_rawat', $identity['no_rawat'])
                        ->whereNotIn('stts', ['Batal', 'Sudah'])->update(['stts' => 'Sudah']);

                    foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $historyTable) {
                        $existing = $db->table($historyTable)->where('no_rawat', $identity['no_rawat'])->lockForUpdate()->value('noKunjungan');
                        if (filled($existing)) {
                            if ($existing !== $number || $historyTable !== $table) {
                                $this->fail('Data kunjungan berubah selama pengiriman.');
                            }

                            return;
                        }
                    }
                    if ($table !== 'pcare_kunjungan_umum' && $db->getSchemaBuilder()->hasColumn($table, 'created_at')) {
                        $visitRow['created_at'] = $db->raw('CURRENT_TIMESTAMP');
                    }

                    $db->table($table)->updateOrInsert(
                        ['no_rawat' => $identity['no_rawat']], $identity + $visitRow + ['noKunjungan' => $number],
                    );
                });
            });
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['pcareResponse'])) {
                throw $failure;
            }
            $this->fail('Pendaftaran PCare sudah tercatat. '.$failure->getMessage());
        }

        return ($table === 'pcare_kunjungan_umum' ? 'Kunjungan PCare tersimpan.' : 'Rujukan PCare tersimpan.')
            .$registrationFeedback.$visitFeedback;
    }

    private function send(string $endpoint, array $payload, callable $persist, string $method = 'POST'): string
    {
        try {
            $this->pcare->ensureConfigured();
        } catch (Throwable) {
            $this->fail('Konfigurasi PCare belum siap. Periksa Base URL dan kredensial Bridging.');
        }
        $reference = (string) Str::uuid();
        $log = [
            'reference' => $reference, 'user_id' => auth()->id(), 'client_ip' => request()->ip(), 'service' => 'PCare',
            'operation' => $method === 'PUT' ? 'CPPT edit kunjungan' : 'CPPT '.$endpoint,
            'method' => $method, 'url' => '{base-url}/'.$endpoint,
        ];
        $stage = $method === 'PUT' ? 'Perubahan kunjungan' : ucfirst($endpoint);

        $started = hrtime(true);
        $result = [];
        $outcome = 'uncertain';
        try {
            $result = $this->pcare->sendBridging($endpoint, $payload, $log);
            $identifier = $result['identifier'];
            if ($result['state'] === 'duplicate' && $endpoint === 'pendaftaran') {
                $identifier = $this->pcare->findBridgingRegistration($payload['noKartu'], $payload['kdPoli'], $payload['tglDaftar']);
            }
            if ($identifier !== null) {
                $outcome = 'local_write_failed';
                $persist($identifier);
                $outcome = 'success';
            } elseif ($result['state'] === 'rejected') {
                $outcome = 'rejected';
            }
        } catch (ConnectionException) {
            $outcome = 'connection_error';
        } catch (Throwable) {
            // The remote result or the local write could not be confirmed.
        } finally {
            BpjsRequestLog::store($log + ['outcome' => $outcome], $started);
        }
        $feedback = $result['response_message'] ?? null;
        $responseDetail = $feedback === null ? '' : ' Pesan BPJS: '.$feedback;
        if ($outcome === 'rejected') {
            if ($feedback !== null) {
                throw ValidationException::withMessages(['pcareResponse' => $feedback]);
            }
            $code = $result['bpjs_code'] ?? $result['http_status'] ?? null;
            $this->fail($stage.' ditolak PCare'.($code ? ' (kode '.$code.')' : '').'. Periksa data dan konfigurasi sebelum mencoba lagi. Ref. '.$reference);
        }
        if ($outcome === 'local_write_failed') {
            $this->fail($stage.' diterima PCare, tetapi penyimpanan lokal gagal.'.$responseDetail.' Ref. '.$reference);
        }
        if ($outcome === 'connection_error') {
            $this->fail($stage.' belum dapat dipastikan karena koneksi ke PCare gagal. Ref. '.$reference);
        }
        if ($outcome !== 'success') {
            $this->fail($stage.' belum dapat dipastikan.'.$responseDetail.' Ref. '.$reference);
        }

        return $feedback !== null && ! in_array(strtoupper($feedback), ['OK', 'CREATED', 'SUCCESS'], true) ? $responseDetail : '';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pcareSave' => $message]);
    }
}
