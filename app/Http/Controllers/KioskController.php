<?php

namespace App\Http\Controllers;

use App\Actions\KioskPatients;
use App\Actions\KioskRegions;
use App\Actions\KioskRegistration;
use App\Actions\PcareClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class KioskController extends Controller
{
    private const SESSION = 'kiosk.verification';

    public function index(Request $request): Response
    {
        $request->session()->forget(self::SESSION);

        try {
            $hospitalName = trim((string) DB::connection('khanza')->table('setting')->value('nama_instansi'));
        } catch (QueryException) {
            $hospitalName = '';
        }

        return response()->view('kiosk', ['hospitalName' => $hospitalName])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function lookup(Request $request, PcareClient $pcare, KioskPatients $patients): JsonResponse
    {
        $request->session()->forget(self::SESSION);
        $data = $request->validate([
            'mode' => ['required', 'in:scheduled,online'],
            'jenis' => ['required', 'in:noka,nik'],
            'nomor' => ['required', 'string', $request->input('jenis') === 'nik' ? 'digits:16' : 'digits:13'],
        ]);

        try {
            $participant = $pcare->kioskParticipant($data['jenis'], $data['nomor']);
        } catch (Throwable) {
            return $this->error('Layanan PCare belum dapat diakses. Silakan hubungi petugas.', 503);
        }

        if ($participant === null) {
            return $this->error('Data peserta tidak ditemukan di PCare.');
        }
        if ($participant[$data['jenis']] !== $data['nomor']
            || ! preg_match('/^\d{13}$/D', $participant['noka']) || blank($participant['nama'])) {
            return $this->error('Nomor identitas tidak cocok.');
        }
        $rm = null;
        $notice = null;
        if ($participant['aktif']) {
            try {
                $rm = $patients->find($participant)?->no_rkm_medis;
                $this->store($request, ['mode' => $data['mode'], 'participant' => $participant, 'rm' => $rm, 'expires_at' => now()->addMinutes(15)->timestamp]);
            } catch (ValidationException $exception) {
                $notice = $exception->validator->errors()->first();
            } catch (Throwable) {
                $notice = 'Status rekam medis belum dapat diperiksa. Silakan hubungi petugas.';
            }
        } else {
            $notice = 'Kepesertaan BPJS belum aktif. Silakan hubungi petugas.';
        }

        return $this->json([
            'participant' => [
                'nama' => $participant['nama'],
                'aktif' => $participant['aktif'],
                'kartu' => '•••• '.substr($participant['noka'], -4),
                'nik' => preg_match('/^\d{16}$/D', $participant['nik']) ? '•••• '.substr($participant['nik'], -4) : null,
                'jenis_kelamin' => match ($participant['jenis_kelamin']) {
                    'L' => 'Laki-laki',
                    'P' => 'Perempuan',
                    default => null,
                },
                'lahir_ringkas' => $participant['tanggal_lahir'] === null ? null : substr($participant['tanggal_lahir'], 0, 4).'-••-••',
                'no_hp_ringkas' => blank($participant['no_hp']) ? null : '•••• '.substr($participant['no_hp'], -4),
                'fktp_kode' => $participant['fktp_kode'],
                'peserta_prolanis' => $participant['peserta_prolanis'], 'peserta_prb' => $participant['peserta_prb'],
                'fktp_nama' => $participant['fktp_nama'],
            ],
            'rm' => $rm, 'rm_notice' => $notice,
        ]);
    }

    public function selection(Request $request, KioskRegistration $registrations): JsonResponse
    {
        $state = $this->verified($request);
        if ($state['rm'] === null) {
            return $this->error('Buat rekam medis terlebih dahulu.');
        }

        try {
            return $this->json($registrations->selection($state['mode']));
        } catch (Throwable) {
            return $this->error('Jadwal dan pilihan poli belum dapat dimuat. Silakan coba kembali.', 503);
        }
    }

    public function preparePatient(Request $request, KioskPatients $patients): JsonResponse
    {
        $state = $this->verified($request);
        if ($state['rm'] !== null) {
            return $this->json(['no_rkm_medis' => $state['rm']]);
        }

        try {
            return $this->json(['no_rkm_medis' => $patients->suggestedNumber()]);
        } catch (ValidationException $exception) {
            return $this->error($exception->validator->errors()->first());
        } catch (Throwable) {
            return $this->error('Nomor rekam medis belum dapat diusulkan. Silakan hubungi petugas.', 503);
        }
    }

    public function regions(Request $request, KioskRegions $regions): JsonResponse
    {
        $this->verified($request);
        $data = $request->validate([
            'level' => ['required', 'in:provinces,regencies,districts,villages'],
            'parent' => ['nullable', 'string', 'max:7'],
        ]);

        try {
            return $this->json(['options' => $regions->options($data['level'], $data['parent'] ?? null)]);
        } catch (ValidationException $exception) {
            return $this->error($exception->validator->errors()->first());
        } catch (Throwable) {
            return $this->error('Daftar wilayah belum dapat dimuat. Silakan coba kembali.', 503);
        }
    }

    public function createPatient(Request $request, KioskPatients $patients, KioskRegions $regions): JsonResponse
    {
        $state = $this->verified($request);
        if ($state['rm'] !== null) {
            return $this->json(['rm' => $state['rm']]);
        }
        $data = $request->validate([
            'no_rkm_medis' => ['required', 'string', 'max:15'],
            'province_id' => ['required', 'digits:2'], 'regency_id' => ['required', 'digits:4'],
            'district_id' => ['required', 'digits:7'], 'village_id' => ['required', 'digits:10'],
            'alamat_detail' => ['required', 'string', 'max:180'],
        ]);
        try {
            $state['rm'] = $patients->create($state['participant'], $regions->address($data), $data['no_rkm_medis']);
            $this->store($request, $state);

            return $this->json(['rm' => $state['rm']]);
        } catch (ValidationException $exception) {
            return $this->error($exception->validator->errors()->first());
        } catch (Throwable) {
            return $this->error('Rekam medis belum dapat dibuat. Silakan hubungi petugas.', 503);
        }
    }

    public function register(Request $request, KioskRegistration $registrations): JsonResponse
    {
        $state = $this->verified($request);
        if ($state['rm'] === null) {
            return $this->error('Buat rekam medis terlebih dahulu.');
        }
        $choice = $request->validate([
            'kd_poli' => ['required', 'string', 'max:5'], 'kd_dokter' => ['required', 'string', 'max:20'],
            'kd_pj' => ['required', 'string', 'max:3'],
        ]);
        try {
            $result = $registrations->register($state['mode'], $state['rm'], $choice, $state['participant']);
            $request->session()->forget(self::SESSION);

            return $this->json($result + ['message' => $state['mode'] === 'online' ? 'Kunjungan online berhasil didaftarkan.'
                : ($result['existing'] ? 'Anda sudah terdaftar di poli ini hari ini.' : 'Antrean berhasil diambil.')]);
        } catch (ValidationException $exception) {
            return $this->error($exception->validator->errors()->first());
        } catch (Throwable $exception) {
            $reference = (string) Str::uuid();
            $context = ['reference' => $reference, 'mode' => $state['mode'], 'exception' => $exception::class];
            if ($exception instanceof QueryException) {
                preg_match('/\b(?:from|into|update)\s+[`"]?([a-z_][a-z0-9_]*)/i', $exception->getSql(), $table);
                $context += [
                    'connection' => $exception->getConnectionName(),
                    'table' => $table[1] ?? null,
                    'sqlstate' => $exception->errorInfo[0] ?? null,
                    'driver_code' => $exception->errorInfo[1] ?? null,
                ];
            }
            Log::warning('Anjungan gagal menyimpan kunjungan.', $context);

            return $this->error('Kunjungan belum dapat disimpan. Hubungi petugas dengan referensi '.$reference.'.', 503);
        }
    }

    private function verified(Request $request): array
    {
        $encoded = $request->session()->get(self::SESSION);
        if (is_string($encoded)) {
            try {
                $state = json_decode(Crypt::decryptString($encoded), true, flags: JSON_THROW_ON_ERROR);
                if (($state['expires_at'] ?? 0) > now()->timestamp) {
                    return $state;
                }
            } catch (Throwable) {
                // Invalid or expired kiosk sessions must be verified again.
            }
        }

        throw ValidationException::withMessages(['participant' => 'Sesi Anjungan berakhir. Silakan periksa peserta kembali.']);
    }

    private function store(Request $request, array $state): void
    {
        $request->session()->put(self::SESSION, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)));
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    private function error(string $message, int $status = 422): JsonResponse
    {
        return $this->json(['message' => $message], $status);
    }
}
