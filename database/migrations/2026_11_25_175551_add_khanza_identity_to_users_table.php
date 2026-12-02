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
        Schema::table('users', function (Blueprint $table) {
            $table->string('khanza_identity', 64)->nullable()->unique();
            $table->string('khanza_doctor_code', 20)->nullable();
            $table->boolean('khanza_admin')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['khanza_identity']);
            $table->dropColumn(['khanza_identity', 'khanza_doctor_code', 'khanza_admin']);
        });
    }
};
