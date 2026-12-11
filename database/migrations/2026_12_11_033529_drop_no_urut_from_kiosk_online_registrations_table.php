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
        if (! Schema::hasColumn('kiosk_online_registrations', 'no_urut')) {
            return;
        }

        Schema::table('kiosk_online_registrations', function (Blueprint $table): void {
            $table->dropColumn('no_urut');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The kiosk journal no longer stores PCare registration numbers.
    }
};
