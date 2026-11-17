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
        Schema::table('institutional_assets', function (Blueprint $table): void {
            $table->foreignId('organizational_unit_id')
                ->nullable()
                ->after('created_by_user_id')
                ->constrained('organizational_units')
                ->nullOnDelete();
            $table->boolean('is_global')->default(true)->after('organizational_unit_id');
            $table->index(['organizational_unit_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('institutional_assets', function (Blueprint $table): void {
            $table->dropIndex(['organizational_unit_id', 'is_active']);
            $table->dropForeign(['organizational_unit_id']);
            $table->dropColumn(['organizational_unit_id', 'is_global']);
        });
    }
};
