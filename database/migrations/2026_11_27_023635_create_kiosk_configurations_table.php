<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiosk_configurations', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('rm_digits')->default(6);
            $table->boolean('rm_use_separator')->default(true);
            $table->char('rm_separator')->default('-');
            $table->string('rm_groups', 29)->default('2-2-2');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_configurations');
    }
};
