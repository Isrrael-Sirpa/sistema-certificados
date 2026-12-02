<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('organizer', 255)->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('activities')->whereNull('organizer')->update(['organizer' => 'Vicedecanato']);

        Schema::table('activities', function (Blueprint $table) {
            $table->string('organizer', 255)->default('Vicedecanato')->nullable(false)->change();
        });
    }
};
