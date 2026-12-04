<?php

namespace Tests;

use App\Models\Beneficiary;
use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function seed($class = 'Database\\Seeders\\DatabaseSeeder')
    {
        parent::seed($class);

        if ($class === 'Database\\Seeders\\DatabaseSeeder' && app()->environment('testing')) {
            $chemistryUnit = OrganizationalUnit::where('code', 'QMC')->firstOrFail();
            $mechanicalUnit = OrganizationalUnit::where('code', 'MEI')->firstOrFail();

            Beneficiary::firstOrCreate(['document_number' => '8493021'], [
                'document_type' => 'CI', 'first_name' => 'Rodrigo', 'last_name' => 'Quispe Mamani',
                'academic_title' => 'Univ.', 'email' => 'rodrigo.quispe@estudiante.edu', 'phone' => '+591 71234567',
                'institution_or_department' => $chemistryUnit->name, 'primary_organizational_unit_id' => $chemistryUnit->id,
            ]);

            Beneficiary::firstOrCreate(['document_number' => '6192834'], [
                'document_type' => 'CI', 'first_name' => 'María Elena', 'last_name' => 'Flores Condori',
                'academic_title' => 'Lic.', 'email' => 'maria.flores@profesional.edu', 'phone' => '+591 79876543',
                'institution_or_department' => $mechanicalUnit->name, 'primary_organizational_unit_id' => $mechanicalUnit->id,
            ]);
        }

        return $this;
    }
}
