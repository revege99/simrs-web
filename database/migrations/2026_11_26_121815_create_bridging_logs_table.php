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
        Schema::create('bridging_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('client_ip', 45)->nullable();
            $table->string('service', 24);
            $table->string('operation', 40);
            $table->string('method', 8);
            $table->text('url');
            $table->json('headers');
            $table->json('payload')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('bpjs_code')->nullable();
            $table->string('outcome', 40);
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bridging_logs');
    }
};
