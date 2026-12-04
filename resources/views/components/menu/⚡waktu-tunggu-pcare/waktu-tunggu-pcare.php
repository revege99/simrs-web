<?php

use App\Concerns\FiltersKhanzaVisits;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    use FiltersKhanzaVisits {
        applyVisitFilters as private applyVisitDateRange;
    }

    public function boot(): void
    {
        Gate::authorize('view-khanza-cppt');
    }

    public function mount(): void
    {
        $this->initializeVisitFilters(now('Asia/Jakarta')->toDateString());
    }

    public function applyVisitFilters(): void
    {
        try {
            $this->applyVisitDateRange();
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'Periksa filter waktu tunggu', text: $exception->validator->errors()->first(), variant: 'danger');
        }
    }

    #[Computed]
    public function visits(): ?Collection
    {
        try {
            $sentQueue = DB::connection('khanza')->table('antrean_terkirim_bpjs')
                ->whereIn('status_code', [200, 201])
                ->groupBy('no_rawat')
                ->selectRaw('no_rawat, MIN(tgl_kirim) as taken_at');

            return $this->filteredVisitQuery()
                ->leftJoinSub($sentQueue, 'sent', 'sent.no_rawat', '=', 'visits.no_rawat')
                ->leftJoin('antrean_fktp_attendances as attendance', 'attendance.no_rawat', '=', 'visits.no_rawat')
                ->get([
                    'visits.no_reg', 'visits.no_rkm_medis', 'patients.nm_pasien', 'visits.no_rawat',
                    'visits.tgl_registrasi', 'sent.taken_at', 'attendance.waktu_hadir',
                    'attendance.waktu_tidak_hadir', 'attendance.waktu_payload',
                ]);
        } catch (QueryException) {
            return null;
        }
    }
};
