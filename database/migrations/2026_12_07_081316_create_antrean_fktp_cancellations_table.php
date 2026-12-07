<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $schema = Schema::connection('khanza');
        if ($schema->hasTable('antrean_fktp_cancellations')) {
            return;
        }

        $schema->create('antrean_fktp_cancellations', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->string('no_rawat', 17)->index();
            $table->string('status', 20);
            $table->dateTime('waktu_batal');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep cancellation history, including tables provisioned outside Laravel.
    }
};
