<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\BeneficiaryRegistrationNumber;
use App\Models\CertificateType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\BeneficiaryImportService;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ActivityRosterBulkIssuanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Activity $activity;

    protected CertificateType $certType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('is_active', true)->first();
        $this->activity = Activity::first() ?? Activity::create([
            'name' => 'Seminario de Inteligencia Artificial 2026',
            'activity_type' => 'Seminario',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'academic_hours' => 20,
            'status' => 'activa',
        ]);
        $this->certType = CertificateType::where('code', 'asistencia')->firstOrFail();
    }

    public function test_activity_roster_preview_blocks_unregistered_and_identifies_existing_and_certified_participants(): void
    {
        // 1. Beneficiario que YA tiene certificado en esta actividad
        $existingCertified = Beneficiary::first();
        app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $existingCertified->id,
            'activity_id' => $this->activity->id,
            'certificate_type_id' => $this->certType->id,
            'issue_date' => now()->toDateString(),
        ], $this->user);

        // 2. Beneficiario que existe en el padrón, pero AÚN NO tiene certificado en esta actividad
        $existingNotCertified = Beneficiary::skip(1)->first();

        // 3. Estudiante completamente NUEVO que no existe en la base de datos
        $newStudentCi = '9876543 LP';

        $csvContent = implode("\n", [
            'CI,NOMBRE_COMPLETO,CARRERA,CORREO',
            "{$existingCertified->document_number},{$existingCertified->full_name},Informática,{$existingCertified->email}",
            "{$existingNotCertified->document_number},{$existingNotCertified->full_name},Química,{$existingNotCertified->email}",
            "{$newStudentCi},Gabriel Alejandro Mendoza Flores,Informática,gabriel.mendoza@umsa.bo",
        ]);

        $file = UploadedFile::fake()->createWithContent('nomina_participantes.csv', $csvContent);

        $response = $this->actingAs($this->user)
            ->postJson(route('activities.roster.preview', $this->activity), [
                'file' => $file,
                'certificate_type_id' => $this->certType->id,
            ]);

        $response->assertOk();
        $data = $response->json();

        $this->assertEquals(3, $data['summary']['total']);
        $this->assertEquals(0, $data['summary']['new_students']);
        $this->assertEquals(1, $data['summary']['not_registered']);
        $this->assertEquals('not_registered', $data['rows'][2]['status']);
        $this->assertEquals('No registrado', $data['rows'][2]['message']);
        $this->assertSame('gabriel.mendoza@umsa.bo', $data['rows'][2]['original_row'][3]);
        $this->assertEquals(1, $data['summary']['existing_students'], 'Debe detectar exactamente 1 estudiante existente');
        $this->assertEquals(1, $data['summary']['already_certified'], 'Debe detectar exactamente 1 estudiante ya certificado');
        $this->assertEquals(1, $data['summary']['ready_to_certify'], 'Solo el beneficiario existente queda listo para certificar');
    }

    public function test_activity_roster_confirm_skips_unregistered_beneficiary_and_issues_existing_certificate(): void
    {
        $existingNotCertified = Beneficiary::first();
        $newStudentCi = '8765432 LP';

        $csvContent = implode("\n", [
            'CI,NOMBRES,APELLIDOS,CARRERA,CORREO',
            "{$existingNotCertified->document_number},{$existingNotCertified->first_name},{$existingNotCertified->last_name},Informática,test@umsa.bo",
            "{$newStudentCi},Carla Sofia,Mamani Condori,Ingeniería Civil,carla.mamani@umsa.bo",
        ]);

        $file = UploadedFile::fake()->createWithContent('nomina.csv', $csvContent);

        // Primero previsualizar
        $previewRes = $this->actingAs($this->user)
            ->postJson(route('activities.roster.preview', $this->activity), [
                'file' => $file,
                'certificate_type_id' => $this->certType->id,
            ]);

        $previewData = $previewRes->json();
        $this->assertTrue($previewData['can_import']);

        $initialCertCount = $this->activity->certificates()->count();

        // Confirmar emisión masiva
        $confirmRes = $this->actingAs($this->user)
            ->postJson(route('activities.roster.confirm', $this->activity), [
                'certificate_type_id' => $this->certType->id,
                'issue_date' => now()->toDateString(),
                'rows' => $previewData['rows'],
            ]);

        $confirmRes->assertOk();
        $confirmRes->assertJsonFragment(['success' => true]);

        $this->assertDatabaseMissing('beneficiaries', ['document_number' => $newStudentCi]);

        $this->assertEquals($initialCertCount + 1, $this->activity->certificates()->count());

        // Verificar log de auditoría
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'activity_bulk_certified',
        ]);
    }

    public function test_activity_roster_uses_the_provided_ru_to_validate_unit_and_enroll_participant(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $unit = OrganizationalUnit::where('id', '!=', $beneficiary->primary_organizational_unit_id)->firstOrFail();
        $registrationNumber = BeneficiaryRegistrationNumber::create([
            'beneficiary_id' => $beneficiary->id,
            'organizational_unit_id' => $unit->id,
            'registration_number' => '00909090',
        ]);
        $this->activity->update([
            'organizational_unit_id' => $unit->id,
            'target_audience_mode' => Activity::AUDIENCE_SPECIFIC_UNITS,
        ]);
        $this->activity->allowedUnits()->sync([$unit->id]);

        $file = UploadedFile::fake()->createWithContent('nomina.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,RU',
            "{$beneficiary->document_number},{$beneficiary->first_name},{$beneficiary->last_name},00909090",
        ]));
        $preview = app(BeneficiaryImportService::class)->parseAndPreviewForActivity($file, $this->activity);

        $this->assertSame('existing_student', $preview['rows'][0]['status']);
        $this->assertSame('00909090', $preview['rows'][0]['data']['registration_number']);
        $this->assertSame($registrationNumber->id, $preview['rows'][0]['registration_number_id']);

        $result = app(BeneficiaryImportService::class)->enrollParticipantsFromRows($preview['rows'], $this->activity, $this->user);

        $this->assertSame(1, $result['enrolled_count']);
        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
            'registration_number_id' => $registrationNumber->id,
            'career_eligible' => true,
        ]);

        app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $this->activity->id,
            'certificate_type_id' => $this->certType->id,
            'issue_date' => now()->toDateString(),
        ], $this->user);

        $this->assertDatabaseHas('certificates', [
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $this->activity->id,
        ]);
    }

    public function test_activity_enrollment_rejects_unregistered_ci_and_shows_only_the_required_notice(): void
    {
        $unknownDocument = '9876500 LP';
        $file = UploadedFile::fake()->createWithContent('nomina.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,OBSERVACION_EXTRA',
            "{$unknownDocument},Persona,No Registrada,Conservar este dato",
        ]));

        $response = $this->followingRedirects()->actingAs($this->user)
            ->post(route('activities.roster.enroll', $this->activity), ['file' => $file]);

        $response->assertOk()
            ->assertSee('bg-red-50/60')
            ->assertSee($unknownDocument)
            ->assertSee('No registrado')
            ->assertSee('OBSERVACION_EXTRA')
            ->assertSee('Conservar este dato');
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => $unknownDocument]);
        $this->assertDatabaseCount('activity_participants', 0);
    }

    public function test_activity_roster_rejects_an_ru_owned_by_a_different_beneficiary(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $otherBeneficiary = Beneficiary::skip(1)->firstOrFail();
        $unit = OrganizationalUnit::firstOrFail();
        $registrationNumber = BeneficiaryRegistrationNumber::create([
            'beneficiary_id' => $otherBeneficiary->id,
            'organizational_unit_id' => $unit->id,
            'registration_number' => '00808080',
        ]);
        $file = UploadedFile::fake()->createWithContent('nomina.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,RU',
            "{$beneficiary->document_number},{$beneficiary->first_name},{$beneficiary->last_name},00808080",
        ]));

        $preview = app(BeneficiaryImportService::class)->parseAndPreviewForActivity($file, $this->activity);
        $this->assertSame('error', $preview['rows'][0]['status']);
        $this->assertStringContainsString('no corresponde', mb_strtolower($preview['rows'][0]['message']));

        $result = app(BeneficiaryImportService::class)->enrollParticipantsFromRows($preview['rows'], $this->activity, $this->user);

        $this->assertSame(1, $result['error_count']);
        $this->assertDatabaseMissing('activity_participants', ['beneficiary_id' => $beneficiary->id, 'registration_number_id' => $registrationNumber->id]);
    }

    public function test_activity_roster_does_not_create_a_new_ru_for_an_existing_beneficiary(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $registrationNumber = '00707070';
        $file = UploadedFile::fake()->createWithContent('nomina.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,RU',
            "{$beneficiary->document_number},{$beneficiary->first_name},{$beneficiary->last_name},{$registrationNumber}",
        ]));

        $preview = app(BeneficiaryImportService::class)->parseAndPreviewForActivity($file, $this->activity);

        $this->assertSame('error', $preview['rows'][0]['status']);
        $this->assertDatabaseMissing('beneficiary_registration_numbers', ['registration_number' => $registrationNumber]);

        $result = app(BeneficiaryImportService::class)->enrollParticipantsFromRows($preview['rows'], $this->activity, $this->user);

        $this->assertSame(1, $result['error_count']);
        $this->assertDatabaseMissing('beneficiary_registration_numbers', ['registration_number' => $registrationNumber]);
        $this->assertDatabaseMissing('activity_participants', ['beneficiary_id' => $beneficiary->id]);
    }

    public function test_can_download_all_activity_certificates_as_zip(): void
    {
        // Emitir un certificado para la actividad
        $beneficiary = Beneficiary::first();
        app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $this->activity->id,
            'certificate_type_id' => $this->certType->id,
            'issue_date' => now()->toDateString(),
        ], $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('activities.download-zip', $this->activity));

        $response->assertOk();
        $this->assertEquals('application/zip', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.zip', $response->headers->get('Content-Disposition'));

        if ($response->baseResponse instanceof BinaryFileResponse) {
            @unlink($response->baseResponse->getFile()->getPathname());
        }
    }
}
