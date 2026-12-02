<?php

namespace App\Console\Commands;

use App\Actions\RegistrasiProlanisSyncService;

class RegistrasiProlanisSyncCommand extends BpjsWorkerCommand
{
    protected $signature = 'service:registrasi-prolanis-sync
        {--once : Jalankan satu kali scan}
        {--check : Periksa konfigurasi dan tabel tanpa mengirim data}
        {--interval=5 : Jeda scan dalam detik}';

    protected $description = 'Sinkronkan Prolanis dan PRB melalui PCare';

    public function handle(RegistrasiProlanisSyncService $service): int
    {
        return $this->runWorker('registrasi_prolanis_sync', 'SERVICE SINKRON PROLANIS / PRB', $service->check(...), $service->scan(...));
    }
}
