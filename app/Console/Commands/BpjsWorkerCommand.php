<?php

namespace App\Console\Commands;

use App\Actions\BridgeServiceRun;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

abstract class BpjsWorkerCommand extends Command
{
    private bool $stopping = false;

    protected function runWorker(string $service, string $heading, callable $check, callable $scan, bool $restrictHours = false): int
    {
        $interval = filter_var($this->option('interval'), FILTER_VALIDATE_INT);
        if ($interval === false || $interval < 1 || $interval > 3600) {
            $this->error('Interval harus antara 1 dan 3600 detik.');

            return self::FAILURE;
        }

        try {
            if (! Schema::connection('khanza')->hasTable('service_runs')) {
                throw new RuntimeException('Jalankan migrasi worker BPJS pada database Khanza.');
            }
            $check();
        } catch (QueryException|DecryptException) {
            $this->error('Konfigurasi BPJS tidak dapat dibaca. Periksa koneksi Khanza dan APP_KEY.');

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('check')) {
            $this->info('Konfigurasi dan tabel tersedia. Tidak ada request ke BPJS.');

            return self::SUCCESS;
        }

        $lock = fopen(storage_path("framework/{$service}.lock"), 'c+');
        if ($lock === false) {
            $this->error('File lock worker tidak dapat dibuka.');

            return self::FAILURE;
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $this->error('Service yang sama sudah berjalan.');

            return self::FAILURE;
        }
        $run = null;
        try {
            if (extension_loaded('pcntl')) {
                $this->trap([SIGTERM, SIGINT], function (): void {
                    $this->stopping = true;
                });
            }
            $run = BridgeServiceRun::start(['status' => 'running', 'started_at' => now(), 'last_heartbeat_at' => now()], $service);
            $this->info($heading.' | RSU Sint Lucia');
            do {
                $run->update(['last_heartbeat_at' => now()]);
                $time = (int) now('Asia/Jakarta')->format('Hi');
                if (! $restrictHours || ($time >= 400 && $time <= 2300)) {
                    $scan($run, function (string $level, string $message): void {
                        $this->line('['.now('Asia/Jakarta')->format('H:i:s').'] '.strtoupper($level).' '.$message);
                    });
                } elseif ($this->option('once')) {
                    $this->warn('Di luar jam operasional 04:00–23:00 WIB.');
                }
                if ($this->option('once') || $this->stopping) {
                    break;
                }
                for ($seconds = 0; $seconds < $interval && ! $this->stopping; $seconds++) {
                    if ($seconds > 0 && $seconds % 5 === 0) {
                        $run->update(['last_heartbeat_at' => now()]);
                    }
                    sleep(1);
                }
            } while (! $this->stopping);

            $run->update(['status' => 'completed', 'finished_at' => now(), 'message' => 'Service selesai.']);

            return self::SUCCESS;
        } catch (Throwable) {
            $message = 'Service gagal. Periksa konfigurasi dan koneksi Khanza.';
            try {
                $run?->update(['status' => 'failed', 'finished_at' => now(), 'message' => $message]);
            } catch (QueryException) {
                // The terminal still reports failure if the database connection is down.
            }
            $this->error($message);

            return self::FAILURE;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
