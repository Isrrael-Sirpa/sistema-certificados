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
        Schema::table('activity_participants', function (Blueprint $table) {
            $table->foreignId('registration_number_id')
                ->nullable()
                ->after('beneficiary_id')
                ->constrained('beneficiary_registration_numbers')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registration_number_id');
        });
    }
};
