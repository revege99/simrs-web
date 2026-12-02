<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_runs')) {
            Schema::create('service_runs', function (Blueprint $table): void {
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

        if (! Schema::hasTable('antrean_terkirim_bpjs')) {
            Schema::create('antrean_terkirim_bpjs', function (Blueprint $table): void {
                $table->id();
                $table->string('no_rawat', 20)->index();
                $table->dateTime('tgl_kirim');
                $table->longText('response')->nullable();
                $table->integer('status_code')->nullable();
                $table->string('message')->nullable();
                $table->timestamp('created_at')->nullable()->useCurrent();
            });
        }

        if (! Schema::hasColumn('antrean_terkirim_bpjs', 'worker_key')) {
            Schema::table('antrean_terkirim_bpjs', function (Blueprint $table): void {
                $table->char('worker_key', 64)->nullable()->unique();
                $table->string('worker_state', 16)->nullable();
                $table->unsignedInteger('worker_attempts')->default(0);
                $table->dateTime('worker_retry_at')->nullable();
                $table->unsignedSmallInteger('worker_http_status')->nullable();
                $table->index(['no_rawat', 'id'], 'antrean_bpjs_rawat_id_idx');
                $table->index(['worker_state', 'tgl_kirim'], 'antrean_bpjs_state_time_idx');
            });
        }
    }

    public function down(): void
    {
        // Retain delivery state and shared run history so a rollback cannot resend accepted queues.
    }
};
