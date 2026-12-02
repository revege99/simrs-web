<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kiosk_online_registrations')) {
            Schema::create('kiosk_online_registrations', function (Blueprint $table): void {
                $table->char('request_key', 64)->primary();
                $table->date('registration_date')->index();
                $table->string('state', 16);
                $table->string('no_rawat', 17)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Retain PCare delivery state across rollback so an accepted visit cannot be posted again.
    }
};
