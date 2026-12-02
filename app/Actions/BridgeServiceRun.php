<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class BridgeServiceRun
{
    public function __construct(private int $id) {}

    public static function start(array $fields, string $service = 'satu_sehat'): self
    {
        return new self(DB::connection('khanza')->table('service_runs')->insertGetId(
            ['service_name' => $service, 'created_at' => now(), 'updated_at' => now()] + $fields,
        ));
    }

    public function update(array $fields): void
    {
        DB::connection('khanza')->table('service_runs')->where('id', $this->id)
            ->update($fields + ['updated_at' => now()]);
    }

    public function increment(string $field): void
    {
        DB::connection('khanza')->table('service_runs')->where('id', $this->id)
            ->increment($field, 1, ['updated_at' => now()]);
    }

    public function log(array $fields): void
    {
        DB::connection('khanza')->table('service_logs')->insert($fields + [
            'service_run_id' => $this->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
