<?php

namespace App\Console\Commands;

use App\Actions\AntreanFktpAddService;

class AntreanFktpAddCommand extends BpjsWorkerCommand
{
    protected $signature = 'service:antrean-fktp-add
        {--once : Jalankan satu kali scan}
        {--check : Periksa konfigurasi dan tabel tanpa mengirim data}
        {--interval=1 : Jeda scan dalam detik}';

    protected $description = 'Kirim Add Antrean FKTP ke BPJS';

    public function handle(AntreanFktpAddService $service): int
    {
        return $this->runWorker('antrean_fktp_add', 'SERVICE ADD ANTREAN FKTP', $service->check(...), $service->scan(...), restrictHours: true);
    }
}
