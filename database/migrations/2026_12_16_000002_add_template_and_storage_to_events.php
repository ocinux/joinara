<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('template_key')->default('sagara');
            $table->string('storage_provider')->default('local');
            $table->string('storage_folder')->nullable();
        });

        \Illuminate\Support\Facades\DB::table('events')->orderBy('id')->chunkById(200, function ($events): void {
            foreach ($events as $event) {
                $template = match ($event->event_type ?? 'wedding') {
                    'birthday' => 'senja',
                    'corporate' => 'ruang',
                    'concert' => 'gema',
                    default => 'sagara',
                };
                \Illuminate\Support\Facades\DB::table('events')->where('id', $event->id)->update(['template_key' => $template]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['template_key', 'storage_provider', 'storage_folder']);
        });
    }
};
