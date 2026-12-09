<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public bool $notificationsOpen = false;

    public function boot(): void
    {
        Gate::authorize('view-khanza-cppt');
    }

    public function openNotifications(): void
    {
        $this->notificationsOpen = true;
    }

    public function closeNotifications(): void
    {
        $this->notificationsOpen = false;
    }

    #[Computed]
    public function queueAlerts(): ?array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $cutoff = $now->subMinutes(10);
        $today = $now->toDateString();
        if ($cutoff->toDateString() !== $today) {
            return ['count' => 0, 'visits' => collect()];
        }

        try {
            $query = $this->notificationVisits($today)
                ->where('visit.jam_reg', '<=', $cutoff->toTimeString())
                ->whereExists(fn (Builder $sent) => $sent->selectRaw('1')->from('antrean_terkirim_bpjs')
                    ->whereColumn('no_rawat', 'visit.no_rawat'))
                ->whereNotExists(fn (Builder $attendance) => $attendance->selectRaw('1')->from('antrean_fktp_attendances')
                    ->whereColumn('no_rawat', 'visit.no_rawat'));

            return $this->summarizeAlerts($query, $now, 'visit.jam_reg', $today.' ');
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function serviceAlerts(): ?array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        try {
            $query = $this->notificationVisits($now->toDateString())
                ->join('antrean_fktp_attendances as attendance', 'attendance.no_rawat', '=', 'visit.no_rawat')
                ->where('attendance.waktu_hadir', '>=', $now->startOfDay())
                ->where('attendance.waktu_hadir', '<=', $now->subMinutes(10));

            foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $table) {
                $query->whereNotExists(fn (Builder $service) => $service->selectRaw('1')->from($table)
                    ->whereColumn('no_rawat', 'visit.no_rawat'));
            }

            return $this->summarizeAlerts($query, $now, 'attendance.waktu_hadir');
        } catch (QueryException) {
            return null;
        }
    }

    private function notificationVisits(string $today): Builder
    {
        $doctor = auth()->user()->khanza_doctor_code;

        return DB::connection('khanza')->table('reg_periksa as visit')
            ->join('maping_poliklinik_pcare as mapping', 'mapping.kd_poli_rs', '=', 'visit.kd_poli')
            ->where('mapping.polisakit', 'true')
            ->where('visit.tgl_registrasi', $today)
            ->where('visit.status_lanjut', 'Ralan')
            ->where('visit.stts', '<>', 'Batal')
            ->when($doctor !== null, fn (Builder $query) => $query->where('visit.kd_dokter', $doctor));
    }

    private function summarizeAlerts(Builder $query, CarbonImmutable $now, string $timeColumn, string $datePrefix = ''): array
    {
        if (! $this->notificationsOpen) {
            return ['count' => $query->count(), 'visits' => collect()];
        }

        $visits = $query->leftJoin('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
            ->orderBy($timeColumn)->orderBy('visit.no_rawat')
            ->get(['visit.no_rawat', 'visit.no_reg', $timeColumn.' as started_at', 'patient.nm_pasien', 'clinic.nm_poli'])
            ->each(function (object $visit) use ($now, $datePrefix): void {
                $startedAt = CarbonImmutable::parse($datePrefix.$visit->started_at, 'Asia/Jakarta');
                $visit->waiting_minutes = (int) $startedAt->diffInMinutes($now);
            });

        return ['count' => $visits->count(), 'visits' => $visits];
    }
};
