<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('organizational_units')
            ->where('code', 'computo')
            ->update([
                'name' => 'Departamento de Computación',
                'responsible_title' => 'Jefe del Departamento de Computación',
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('organizational_units')
            ->where('code', 'computo')
            ->where('name', 'Departamento de Computación')
            ->where('responsible_title', 'Jefe del Departamento de Computación')
            ->update([
                'name' => 'Departamento de Cómputo y Sistemas',
                'responsible_title' => 'Jefe de Departamento de Cómputo',
            ]);
    }
};
