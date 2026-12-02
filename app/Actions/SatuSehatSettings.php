<?php

namespace App\Actions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class SatuSehatSettings
{
    private const TABLES = ['ss_config', 'satu_sehat_base_url_configurations', 'satu_sehat_service_resources', 'service_runs', 'service_logs'];

    public static function validEndpointPair(string $auth, string $fhir): bool
    {
        foreach (['api-satusehat.kemkes.go.id', 'api-satusehat-stg.dto.kemkes.go.id'] as $host) {
            if (rtrim($auth, '/') === "https://$host/oauth2/v1/accesstoken"
                && rtrim($fhir, '/') === "https://$host/fhir-r4/v1") {
                return true;
            }
        }

        return false;
    }

    public function credentials(bool $includeSecret = true): ?object
    {
        $columns = ['id', 'client_id', 'organization_id', 'location_id'];
        if ($includeSecret) {
            $columns[] = 'client_secret';
        }

        return DB::connection('khanza')->table('ss_config')->orderBy('id')->first($columns);
    }

    public function urls(): ?object
    {
        return DB::connection('khanza')->table('satu_sehat_base_url_configurations')->orderBy('id')->first();
    }

    public function save(array $credentials, array $urls): void
    {
        $db = DB::connection('khanza');
        $db->transaction(function () use ($db, $credentials, $urls): void {
            $settings = $db->table('ss_config');
            $existing = (clone $settings)->orderBy('id')->lockForUpdate()->first(['id']);
            if ($existing === null) {
                $settings->insert(['id' => 1] + $credentials);
            } else {
                $settings->where('id', $existing->id)->update($credentials);
            }

            $table = $db->table('satu_sehat_base_url_configurations');
            $current = (clone $table)->orderBy('id')->lockForUpdate()->first(['id']);
            if ($current === null) {
                $table->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()] + $urls);
            } else {
                $table->where('id', $current->id)->update(['updated_at' => now()] + $urls);
            }
        }, attempts: 3);
    }

    public function missingTables(): array
    {
        $schema = Schema::connection('khanza');

        return array_values(array_filter(self::TABLES, fn (string $table): bool => ! $schema->hasTable($table)));
    }

    public function ensureInstalled(): void
    {
        if ($this->missingTables() !== []) {
            throw new RuntimeException('Tabel kontrol belum lengkap. Jalankan php artisan service:satu-sehat --install.');
        }
    }

    public function install(): void
    {
        $schema = Schema::connection('khanza');
        if (! $schema->hasTable('ss_config')) {
            $schema->create('ss_config', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('client_id');
                $table->text('client_secret');
                $table->string('organization_id');
                $table->string('location_id');
            });
        }
        if (! $schema->hasTable('satu_sehat_base_url_configurations')) {
            $schema->create('satu_sehat_base_url_configurations', function (Blueprint $table): void {
                $table->id();
                $table->text('auth_url');
                $table->text('fhir_url');
                $table->timestamps();
            });
        }
        if (! $schema->hasTable('satu_sehat_service_resources')) {
            $schema->create('satu_sehat_service_resources', function (Blueprint $table): void {
                $table->char('resource_key', 64)->primary();
                $table->string('no_rawat', 17);
                $table->string('resource_type', 40);
                $table->string('resource_id', 100)->nullable();
                $table->string('status', 20);
                $table->unsignedSmallInteger('http_code')->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->dateTime('last_attempt_at')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
                $table->index(['no_rawat', 'resource_type'], 'satusehat_rawat_type');
                $table->index('status', 'satusehat_status');
            });
        }
        if (! $schema->hasTable('service_runs')) {
            $schema->create('service_runs', function (Blueprint $table): void {
                $table->id();
                $table->string('service_name');
                $table->string('status', 30)->default('running');
                $table->timestamp('started_at');
                $table->timestamp('finished_at')->nullable();
                $table->timestamp('last_heartbeat_at')->nullable();
                $table->unsignedInteger('processed')->default(0);
                $table->unsignedInteger('succeeded')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->text('message')->nullable();
                $table->timestamps();
                $table->index(['service_name', 'status']);
            });
        }
        if (! $schema->hasTable('service_logs')) {
            $schema->create('service_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_run_id')->nullable()->constrained('service_runs')->nullOnDelete();
                $table->string('service_name');
                $table->string('level', 20)->default('info');
                $table->string('status', 30)->nullable();
                $table->string('reference')->nullable();
                $table->text('message');
                $table->unsignedSmallInteger('response_code')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->json('context')->nullable();
                $table->timestamps();
                $table->index(['service_name', 'id']);
            });
        }
    }
}
