<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\BeneficiaryImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class ActivityAvailableBeneficiariesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Activity $activity;

    protected OrganizationalUnit $ownUnit;

    protected OrganizationalUnit $allowedUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->activity = Activity::firstOrFail();
        $this->ownUnit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $this->allowedUnit = OrganizationalUnit::where('code', 'QMC')->firstOrFail();

        $this->activity->update([
            'organizational_unit_id' => $this->ownUnit->id,
            'target_audience_mode' => Activity::AUDIENCE_SPECIFIC_UNITS,
        ]);
        $this->activity->allowedUnits()->sync([$this->allowedUnit->id]);
    }

    public function test_available_beneficiaries_searches_ci_ru_and_name_with_a_25_result_page(): void
    {
        $matchingBeneficiaries = collect(range(1, 27))->map(fn (int $number): Beneficiary => $this->createBeneficiary(
            'CI-LOOKUP-'.$number,
            'Lookup',
            'Participante '.$number,
            $this->ownUnit->id
        ));
        $this->activity->participants()->attach($matchingBeneficiaries->first()->id);

        $firstPage = $this->actingAs($this->admin)
            ->getJson(route('activities.available-beneficiaries', $this->activity).'?q=Lookup')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('total', 26)
            ->assertJsonPath('per_page', 25);

        $this->assertNotContains($matchingBeneficiaries->first()->id, array_column($firstPage->json('data'), 'id'));
        $this->get(route('activities.show', $this->activity))
            ->assertOk()
            ->assertSee(route('beneficiaries.template.download'));

        $this->getJson(route('activities.available-beneficiaries', $this->activity).'?q=CI-LOOKUP-27')
            ->assertOk()
            ->assertJsonPath('data.0.id', $matchingBeneficiaries->last()->id);

        $this->getJson(route('activities.available-beneficiaries', $this->activity).'?q=Lookup&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('current_page', 2);
    }

    public function test_available_beneficiaries_preserves_unit_and_registration_number_eligibility(): void
    {
        $allowedByPrimaryUnit = $this->createBeneficiary('UNIT-ALLOWED', 'Primary', 'Allowed', $this->allowedUnit->id);
        $allowedByOrganizerUnit = $this->createBeneficiary('UNIT-ORGANIZER', 'Organizer', 'Allowed', $this->ownUnit->id);
        $allowedByRegistrationNumber = $this->createBeneficiary('RU-LOOKUP-CI', 'Registration', 'Allowed', null);
        $allowedByRegistrationNumber->registrationNumbers()->create([
            'organizational_unit_id' => $this->allowedUnit->id,
            'registration_number' => 'RU-LOOKUP-001',
        ]);
        $this->createBeneficiary('UNIT-BLOCKED', 'Outside', 'Unit', OrganizationalUnit::where('code', 'MEI')->value('id'));
        $this->createBeneficiary('EXTERNAL-BLOCKED', 'External', 'Participant', null);

        $this->actingAs($this->admin)
            ->getJson(route('activities.available-beneficiaries', $this->activity).'?q=RU-LOOKUP-001')
            ->assertOk()
            ->assertJsonPath('data.0.id', $allowedByRegistrationNumber->id)
            ->assertJsonPath('data.0.registration_number_id', $allowedByRegistrationNumber->registrationNumbers()->value('id'))
            ->assertJsonCount(1, 'data');

        $registrationNumberId = $allowedByRegistrationNumber->registrationNumbers()->value('id');
        $this->post(route('activities.participants.add-manual', $this->activity), [
            'beneficiary_id' => $allowedByRegistrationNumber->id,
            'registration_number_id' => $registrationNumberId,
        ])->assertRedirect(route('activities.show', $this->activity))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $allowedByRegistrationNumber->id,
            'registration_number_id' => $registrationNumberId,
            'career_eligible' => true,
        ]);

        $this->getJson(route('activities.available-beneficiaries', $this->activity).'?q=Primary')
            ->assertOk()
            ->assertJsonPath('data.0.id', $allowedByPrimaryUnit->id);

        $this->getJson(route('activities.available-beneficiaries', $this->activity).'?q=UNIT-ORGANIZER')
            ->assertOk()
            ->assertJsonPath('data.0.id', $allowedByOrganizerUnit->id);

        $roster = UploadedFile::fake()->createWithContent('organizer.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS',
            "{$allowedByOrganizerUnit->document_number},{$allowedByOrganizerUnit->first_name},{$allowedByOrganizerUnit->last_name}",
        ]));
        $preview = app(BeneficiaryImportService::class)->parseAndPreviewForActivity($roster, $this->activity);
        $this->assertSame('existing_student', $preview['rows'][0]['status']);

        $this->post(route('activities.participants.add-manual', $this->activity), [
            'beneficiary_id' => $allowedByOrganizerUnit->id,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $allowedByOrganizerUnit->id,
            'career_eligible' => true,
        ]);
    }

    public function test_all_faculty_activities_keep_external_beneficiaries_available(): void
    {
        $this->activity->update(['target_audience_mode' => Activity::AUDIENCE_ALL_FACULTY]);
        $externalBeneficiary = $this->createBeneficiary('EXTERNAL-CI', 'External', 'Participant', null);

        $this->actingAs($this->admin)
            ->getJson(route('activities.available-beneficiaries', $this->activity).'?q=EXTERNAL-CI')
            ->assertOk()
            ->assertJsonPath('data.0.id', $externalBeneficiary->id);
    }

    public function test_csv_parser_rejects_more_than_1500_data_rows_with_a_clear_validation_error(): void
    {
        $csvRows = ['CI,NOMBRES,APELLIDOS'];
        for ($row = 1; $row <= 1501; $row++) {
            $csvRows[] = 'CI-'.$row.',Nombre,Apellido';
        }
        $file = UploadedFile::fake()->createWithContent('nomina.csv', implode("\n", $csvRows));

        try {
            app(BeneficiaryImportService::class)->parseCsv($file->getRealPath());
        } catch (ValidationException $exception) {
            $this->assertSame(
                'El archivo no puede superar las 1.500 filas de datos.',
                $exception->errors()['file'][0]
            );

            return;
        }

        $this->fail('Se esperaba un error de validación al superar las 1.500 filas.');
    }

    public function test_xlsx_parser_rejects_more_than_1500_data_rows_with_a_clear_validation_error(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('La extensión ZipArchive no está instalada en este entorno.');
        }

        $xlsxPath = tempnam(sys_get_temp_dir(), 'xlsx-row-limit-');
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        $rows = ['<row r="1"><c r="A1" t="inlineStr"><is><t>CI</t></is></c></row>'];
        for ($row = 2; $row <= 1502; $row++) {
            $rows[] = "<row r=\"{$row}\"><c r=\"A{$row}\"><v>{$row}</v></c></row>";
        }
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.implode('', $rows).'</sheetData></worksheet>'
        );
        $zip->close();

        try {
            app(BeneficiaryImportService::class)->parseXlsx($xlsxPath);
        } catch (ValidationException $exception) {
            $this->assertSame(
                'El archivo no puede superar las 1.500 filas de datos.',
                $exception->errors()['file'][0]
            );

            return;
        } finally {
            if (file_exists($xlsxPath)) {
                unlink($xlsxPath);
            }
        }

        $this->fail('Se esperaba un error de validación al superar las 1.500 filas.');
    }

    private function createBeneficiary(
        string $documentNumber,
        string $firstName,
        string $lastName,
        ?int $organizationalUnitId
    ): Beneficiary {
        return Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => $documentNumber,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'primary_organizational_unit_id' => $organizationalUnitId,
        ]);
    }
}
