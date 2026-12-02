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
        Schema::create('outpatient_queue_calls', function (Blueprint $table) {
            $table->string('no_rawat', 17)->primary();
            $table->date('queue_date');
            $table->string('kd_dokter', 20);
            $table->string('kd_poli', 5);
            $table->string('status', 16);
            $table->dateTime('called_at', 6);
            $table->unsignedTinyInteger('bpjs_status')->nullable();
            $table->string('bpjs_outcome', 24)->nullable();
            $table->unsignedSmallInteger('bpjs_code')->nullable();
            $table->string('bpjs_message', 100)->nullable();
            $table->dateTime('bpjs_called_at')->nullable();
            $table->uuid('bpjs_reference')->nullable();
            $table->index(['queue_date', 'kd_dokter', 'kd_poli']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outpatient_queue_calls');
    }
};
