<?php

use App\Actions\AntrolClient;
use App\Actions\KhanzaMenu;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    private const DAYS = ['SENIN' => 'Senin', 'SELASA' => 'Selasa', 'RABU' => 'Rabu', 'KAMIS' => 'Kamis',
        'JUMAT' => 'Jumat', 'SABTU' => 'Sabtu', 'AKHAD' => 'Minggu'];

    public string $doctor = '';

    public string $day = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public string $quota = '';

    public string $clinic = '';

    public string $date = '';

    #[Locked]
    public ?array $antrolResult = null;

    #[Locked]
    public ?array $selectedSchedule = null;

    public array $checkedSchedules = [];

    #[Locked]
    public ?string $pendingAction = null;

    #[Locked]
    public array $pendingDeletion = [];

    public function boot(): void
    {
        abort_unless(isset(app(KhanzaMenu::class)->visible(auth()->user())['jadwal-praktik']), 403);
    }

    public function mount(): void
    {
        $this->date = now('Asia/Jakarta')->toDateString();
    }

    #[Computed]
    public function options(): array
    {
        $db = DB::connection('khanza');

        return [
            'days' => self::DAYS,
            'doctors' => $db->table('dokter')->where('status', '1')->orderBy('nm_dokter')->pluck('nm_dokter', 'kd_dokter'),
            'clinics' => $db->table('poliklinik as clinic')
                ->leftJoin('maping_poli_bpjs as mapping', 'mapping.kd_poli_rs', '=', 'clinic.kd_poli')
                ->where('clinic.status', '1')->orderBy('clinic.nm_poli')
                ->get(['clinic.kd_poli', 'clinic.nm_poli', 'mapping.kd_poli_bpjs', 'mapping.nm_poli_bpjs']),
        ];
    }

    public function saveSchedule(): void
    {
        abort_unless($this->selectedSchedule === null && $this->pendingAction === 'save', 403);
        $this->persistSchedule();
    }

    public function updateSchedule(): void
    {
        abort_unless($this->selectedSchedule !== null && $this->pendingAction === 'update', 403);
        $this->persistSchedule();
    }

    #[Computed]
    public function schedules(): Paginator
    {
        return DB::connection('khanza')->table('jadwal as schedule')
            ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'schedule.kd_dokter')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'schedule.kd_poli')
            ->orderBy('doctor.nm_dokter')->orderBy('schedule.kd_dokter')->orderBy('schedule.hari_kerja')->orderBy('schedule.jam_mulai')
            ->simplePaginate(20, ['schedule.*', 'doctor.nm_dokter', 'clinic.nm_poli']);
    }

    public function selectSchedule(string $doctor, string $day, string $time): void
    {
        $record = $this->schedule(['kd_dokter' => $doctor, 'hari_kerja' => $day, 'jam_mulai' => $time])->first();
        if ($record === null) {
            $this->addError('schedule', 'Jadwal sudah tidak tersedia.');

            return;
        }

        $this->resetValidation();
        $this->cancelConfirmation();
        $this->selectedSchedule = (array) $record;
        $this->doctor = $record->kd_dokter;
        $this->day = $record->hari_kerja;
        $this->startsAt = substr($record->jam_mulai, 0, 5);
        $this->endsAt = substr($record->jam_selesai, 0, 5);
        $this->quota = (string) $record->kuota;
        $this->clinic = $record->kd_poli;
        $this->dispatch('practice-schedule-open');
    }

    public function clearSchedule(): void
    {
        $this->resetValidation();
        $this->cancelConfirmation();
        $this->reset(['selectedSchedule', 'doctor', 'day', 'startsAt', 'endsAt', 'quota', 'clinic']);
    }

    public function confirmScheduleDeletion(): void
    {
        $this->cancelConfirmation();
        $checked = $this->validate([
            'checkedSchedules' => ['required', 'array', 'list', 'max:50'],
            'checkedSchedules.*' => ['required', 'string', 'max:100', 'distinct'],
        ], ['checkedSchedules.required' => 'Centang jadwal yang ingin dihapus.'])['checkedSchedules'];
        sort($checked);
        $records = [];
        foreach ($checked as $key) {
            $parts = json_decode($key, true);
            if (! is_array($parts) || ! array_is_list($parts) || count($parts) !== 3
                || ! is_string($parts[0]) || ! is_string($parts[1]) || ! is_string($parts[2])
                || ! isset(self::DAYS[$parts[1]]) || ! preg_match('/\A[0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $parts[2])) {
                throw ValidationException::withMessages(['checkedSchedules' => 'Pilihan jadwal tidak valid.']);
            }
            $record = $this->schedule(array_combine(['kd_dokter', 'hari_kerja', 'jam_mulai'], $parts))->first();
            if ($record === null) {
                throw ValidationException::withMessages(['checkedSchedules' => 'Ada jadwal yang sudah tidak tersedia.']);
            }
            $records[] = (array) $record;
        }
        $this->pendingDeletion = $records;
        $this->pendingAction = 'delete';
        $this->modal('confirm-practice-schedule')->show();
    }

    public function confirmScheduleSave(): void
    {
        $this->cancelConfirmation();
        $this->validatedSchedule();
        $this->pendingAction = $this->selectedSchedule === null ? 'save' : 'update';
        $this->modal('confirm-practice-schedule')->show();
    }

    public function cancelConfirmation(): void
    {
        $this->reset(['pendingAction', 'pendingDeletion']);
        $this->resetValidation(['schedule', 'checkedSchedules', 'checkedSchedules.*']);
    }

    public function deleteSchedule(): void
    {
        abort_unless($this->pendingAction === 'delete' && $this->pendingDeletion !== [], 403);
        DB::connection('khanza')->transaction(function (): void {
            foreach ($this->pendingDeletion as $record) {
                $query = $this->schedule($record);
                $this->ensureUnchanged($query, $record);
                $query->delete();
            }
        }, attempts: 3);

        $count = count($this->pendingDeletion);
        if (in_array($this->selectedSchedule, $this->pendingDeletion, true)) {
            $this->clearSchedule();
        }
        $this->reset('checkedSchedules');
        $this->cancelConfirmation();
        $this->resetPage();
        $this->modal('confirm-practice-schedule')->close();
        Flux::toast(text: $count.' jadwal dokter dihapus dari Khanza.', heading: 'Jadwal dihapus', variant: 'danger');
    }

    private function schedule(array $record): Builder
    {
        return DB::connection('khanza')->table('jadwal')
            ->where(array_intersect_key($record, array_flip(['kd_dokter', 'hari_kerja', 'jam_mulai'])));
    }

    private function ensureUnchanged(Builder $query, array $original): void
    {
        if ((array) (clone $query)->lockForUpdate()->first() !== $original) {
            throw ValidationException::withMessages(['schedule' => 'Jadwal sudah berubah atau dihapus. Pilih ulang dari daftar.']);
        }
    }

    private function validatedSchedule(): array
    {
        return $this->validate([
            'doctor' => ['required', 'string', 'max:20'],
            'day' => ['required', Rule::in(array_keys(self::DAYS))],
            'startsAt' => ['required', 'date_format:H:i'],
            'endsAt' => ['required', 'date_format:H:i', 'after:startsAt'],
            'quota' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'clinic' => ['required', 'string', 'max:5'],
        ], attributes: ['doctor' => 'dokter', 'day' => 'hari kerja', 'startsAt' => 'jam mulai', 'endsAt' => 'jam selesai', 'quota' => 'kuota', 'clinic' => 'poli']);
    }

    private function persistSchedule(): void
    {
        $data = $this->validatedSchedule();
        $db = DB::connection('khanza');
        $original = $this->selectedSchedule;
        try {
            $db->transaction(function () use ($db, $data, $original): void {
                if (! $db->table('dokter')->where('kd_dokter', $data['doctor'])->where('status', '1')->lockForUpdate()->first(['kd_dokter'])) {
                    throw ValidationException::withMessages(['doctor' => 'Pilih dokter aktif.']);
                }
                if (! $db->table('poliklinik')->where('kd_poli', $data['clinic'])->where('status', '1')->exists()) {
                    throw ValidationException::withMessages(['clinic' => 'Pilih poli aktif.']);
                }

                $start = $data['startsAt'] === substr($original['jam_mulai'] ?? '', 0, 5) ? $original['jam_mulai'] : $data['startsAt'].':00';
                $end = $data['endsAt'] === substr($original['jam_selesai'] ?? '', 0, 5) ? $original['jam_selesai'] : $data['endsAt'].':00';
                $overlap = $db->table('jadwal')->where('kd_dokter', $data['doctor'])->where('hari_kerja', $data['day'])
                    ->where('jam_mulai', '<', $end)->where('jam_selesai', '>', $start);
                if ($original !== null && $original['kd_dokter'] === $data['doctor'] && $original['hari_kerja'] === $data['day']) {
                    $overlap->where('jam_mulai', '<>', $original['jam_mulai']);
                }
                if ($overlap->lockForUpdate()->first(['kd_dokter'])) {
                    throw ValidationException::withMessages(['startsAt' => 'Jam praktik bertumpang tindih dengan jadwal dokter yang sudah ada.']);
                }

                $values = [
                    'kd_dokter' => $data['doctor'], 'hari_kerja' => $data['day'], 'jam_mulai' => $start,
                    'jam_selesai' => $end, 'kuota' => (int) $data['quota'], 'kd_poli' => $data['clinic'],
                ];
                if ($original === null) {
                    $db->table('jadwal')->insert($values);
                } else {
                    $query = $this->schedule($original);
                    $this->ensureUnchanged($query, $original);
                    $query->update($values);
                }
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->addError('startsAt', 'Jadwal untuk dokter, hari, dan jam mulai tersebut sudah ada.');

            return;
        }

        Flux::toast(text: 'Jadwal dokter tersimpan di Khanza.', heading: 'Jadwal praktik tersimpan', variant: 'success');
        $this->reset(['selectedSchedule', 'day', 'startsAt', 'endsAt', 'quota']);
        $this->cancelConfirmation();
        $this->modal('confirm-practice-schedule')->close();
    }

    public function fetchClinics(AntrolClient $client): void
    {
        $this->antrolResult = null;
        $date = $this->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $userId = (int) auth()->id();
        $result = RateLimiter::attempt('antrol-poli:'.$userId, 15, fn () => $client->doctorSchedules($date, $userId, request()->ip()), 60);
        if ($result === false) {
            $this->addError('date', 'Batas request telah tercapai. Coba lagi dalam satu menit.');

            return;
        }

        $this->antrolResult = $result + ['date' => $date];
    }
};
