<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MVP-6 idempotensi: satu check-in per tamu per event. DB constraint, bukan logic app saja,
        // supaya double-click / two tabs / retry tidak pernah membuat record kedua.
        Schema::table('check_ins', function (Blueprint $table) {
            $table->unique(['event_id', 'guest_id']);
        });
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'guest_id']);
        });
    }
};