<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ActivityRosterParticipantEnrollmentTest extends TestCase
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
            'name' => 'Congreso Nacional de Robótica 2026',
            'activity_type' => 'Congreso',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'academic_hours' => 30,
            'status' => 'activa',
        ]);
        $this->certType = CertificateType::where('code', 'asistencia')->firstOrFail();
    }

    public function test_roster_import_enrolls_registered_participants_and_blocks_unregistered_ci(): void
    {
        $existingBen = Beneficiary::first();
        $newDoc = '11223344 LP';

        $csv = implode("\n", [
            'CI,NOMBRES,APELLIDOS,CORREO,CARRERA',
            "{$existingBen->document_number},{$existingBen->first_name},{$existingBen->last_name},{$existingBen->email},Ingeniería",
            "{$newDoc},Marcos Antonio,Quisbert Mamani,marcos.quisbert@umsa.bo,Informática",
        ]);

        $file = UploadedFile::fake()->createWithContent('nomina_previa.csv', $csv);

        $response = $this->actingAs($this->user)
            ->post(route('activities.roster.enroll', $this->activity), [
                'file' => $file,
            ]);

        $response->assertRedirect(route('activities.show', $this->activity));
        $response->assertSessionHas('success');

        // Las actividades no pueden crear beneficiarios desde una nómina.
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => $newDoc]);

        // Verificar que ambos están inscritos en la nómina de la actividad con status 'inscrito'
        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $existingBen->id,
            'status' => 'inscrito',
        ]);

        // Asegurar que NO se emitieron certificados aún
        $this->assertEquals(0, $this->activity->certificates()->count());
    }

    public function test_xlsx_roster_preview_accepts_windows_generic_mime_and_reads_the_first_sheet(): void
    {
        if (! class_exists(\PharData::class)) {
            $this->markTestSkipped('La extensión Phar de PHP no está instalada en este entorno.');
        }

        $beneficiary = Beneficiary::firstOrFail();
        $xlsxPath = tempnam(sys_get_temp_dir(), 'activity-roster-').'.xlsx';
        $archive = new \PharData($xlsxPath, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS, null, \Phar::ZIP);
        $archive->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>CI</t></is></c><c r="B1" t="inlineStr"><is><t>NOMBRES</t></is></c><c r="C1" t="inlineStr"><is><t>APELLIDOS</t></is></c></row><row r="2"><c r="A2" t="inlineStr"><is><t>'.$beneficiary->document_number.'</t></is></c><c r="B2" t="inlineStr"><is><t>'.$beneficiary->first_name.'</t></is></c><c r="C2" t="inlineStr"><is><t>'.$beneficiary->last_name.'</t></is></c></row></sheetData></worksheet>');
        unset($archive);

        try {
            $file = new UploadedFile($xlsxPath, 'nomina.xlsx', 'application/octet-stream', null, true);
            $this->actingAs($this->user)
                ->postJson(route('activities.roster.preview', $this->activity), ['file' => $file])
                ->assertOk()
                ->assertJsonPath('rows.0.data.document_number', $beneficiary->document_number);
        } finally {
            if (file_exists($xlsxPath)) {
                unlink($xlsxPath);
            }
        }
    }

    public function test_invalid_xlsx_upload_returns_a_specific_file_error_instead_of_the_generic_message(): void
    {
        $file = UploadedFile::fake()->createWithContent('nomina.xlsx', 'Esto no es un libro Excel');

        $response = $this->actingAs($this->user)
            ->from(route('activities.show', $this->activity))
            ->post(route('activities.roster.enroll', $this->activity), ['file' => $file]);

        $response->assertRedirect(route('activities.show', $this->activity))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'archivo .xlsx'));
    }

    public function test_binary_xls_upload_explains_that_the_legacy_format_cannot_be_read_without_a_reader(): void
    {
        $file = UploadedFile::fake()->createWithContent('nomina.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".'contenido');

        $this->actingAs($this->user)
            ->from(route('activities.show', $this->activity))
            ->post(route('activities.roster.enroll', $this->activity), ['file' => $file])
            ->assertRedirect(route('activities.show', $this->activity))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'formato binario Excel 97'));
    }

    public function test_can_add_participant_manually_from_padron(): void
    {
        $ben = Beneficiary::first();

        $response = $this->actingAs($this->user)
            ->post(route('activities.participants.add-manual', $this->activity), [
                'beneficiary_id' => $ben->id,
                'role' => 'Expositor',
            ]);

        $response->assertRedirect(route('activities.show', $this->activity));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben->id,
            'role' => 'Expositor',
            'status' => 'inscrito',
        ]);

        // Si intentamos agregarlo de nuevo, redirige con info o warning sin duplicar
        $dupResponse = $this->actingAs($this->user)
            ->post(route('activities.participants.add-manual', $this->activity), [
                'beneficiary_id' => $ben->id,
            ]);

        $dupResponse->assertRedirect(route('activities.show', $this->activity));
        $this->assertEquals(1, $this->activity->participants()->where('beneficiary_id', $ben->id)->count());
    }

    public function test_scoreless_activity_ignores_submitted_scores_on_add_and_update(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $this->activity->update(['certificate_type_id' => $this->certType->id, 'min_passing_score' => null]);

        $this->actingAs($this->user)->post(route('activities.participants.add-manual', $this->activity), [
            'beneficiary_id' => $beneficiary->id,
            'score' => 95,
            'score_label' => 'Con excelencia',
        ])->assertRedirect();

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
            'score' => null,
            'score_label' => null,
        ]);

        $this->actingAs($this->user)->patch(route('activities.participants.update', [$this->activity, $beneficiary]), [
            'role' => 'Participante',
            'score' => 90,
            'score_label' => 'Aprobado',
        ])->assertRedirect();

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
            'score' => null,
            'score_label' => null,
        ]);
    }

    public function test_scoreless_activity_import_does_not_persist_submitted_scores(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $this->activity->update(['certificate_type_id' => $this->certType->id, 'min_passing_score' => null]);
        $file = UploadedFile::fake()->createWithContent('notas.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,NOTA,MENCION',
            "{$beneficiary->document_number},{$beneficiary->first_name},{$beneficiary->last_name},95,Con excelencia",
        ]));

        $this->actingAs($this->user)->post(route('activities.roster.enroll', $this->activity), ['file' => $file])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
            'score' => null,
            'score_label' => null,
        ]);
    }

    public function test_scoreless_activity_hides_score_inputs_and_roster_column(): void
    {
        $this->activity->update(['certificate_type_id' => $this->certType->id, 'min_passing_score' => null]);

        $this->actingAs($this->user)->get(route('activities.show', $this->activity))
            ->assertOk()
            ->assertDontSee('Calificación / Nota')
            ->assertDontSee('Calificación Numérica')
            ->assertDontSee('Mención o Texto');
    }

    public function test_resolution_observation_keeps_its_existing_warning_presentation(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $this->activity->participants()->attach($beneficiary->id, [
            'role' => 'Participante',
            'status' => 'observado',
            'career_eligible' => false,
            'ineligibility_reason' => 'Carrera no autorizada según Resolución RF-TEST',
        ]);

        $this->actingAs($this->user)
            ->get(route('activities.show', $this->activity))
            ->assertOk()
            ->assertSee('OBSERVADO (Resolución)')
            ->assertSee('Carrera no autorizada según Resolución RF-TEST');
    }

    public function test_can_remove_participant_from_activity_roster(): void
    {
        $ben = Beneficiary::first();
        $this->activity->participants()->attach($ben->id, [
            'role' => 'Participante',
            'status' => 'inscrito',
        ]);

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben->id,
        ]);

        $response = $this->actingAs($this->user)
            ->delete(route('activities.participants.remove', [$this->activity, $ben]));

        $response->assertRedirect(route('activities.show', $this->activity));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben->id,
        ]);
    }

    public function test_can_issue_certificates_to_enrolled_participants(): void
    {
        $ben1 = Beneficiary::first();
        $ben2 = Beneficiary::skip(1)->first();

        $this->activity->participants()->attach($ben1->id, [
            'role' => 'Participante',
            'status' => 'inscrito',
        ]);
        $this->activity->participants()->attach($ben2->id, [
            'role' => 'Expositor',
            'status' => 'inscrito',
        ]);

        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->user)
            ->post(route('activities.participants.issue-certificates', $this->activity), [
                'certificate_type_id' => $this->certType->id,
                'issue_date' => now()->toDateString(),
                'certificate_template_id' => $template?->id,
            ]);

        $response->assertRedirect(route('activities.show', $this->activity));
        $response->assertSessionHas('success');

        // Ambos deben tener ahora certificado emitido y status 'certificado'
        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben1->id,
            'status' => 'certificado',
        ]);

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben2->id,
            'status' => 'certificado',
        ]);

        // Certificados generados en certificates table
        $this->assertEquals(2, $this->activity->certificates()->count());

        $this->assertDatabaseHas('certificates', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben1->id,
            'status' => Certificate::STATUS_VIGENTE,
        ]);

        $this->assertDatabaseHas('certificates', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $ben2->id,
            'status' => Certificate::STATUS_VIGENTE,
        ]);
    }

    public function test_can_save_visual_template_and_activity_customizations(): void
    {
        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->user)
            ->post(route('activities.certificate-config', $this->activity), [
                'certificate_template_id' => $template?->id,
                'custom_title' => 'DIPLOMA DE EXCELENCIA ACADÉMICA',
                'modality' => 'Virtual',
                'resolution_number' => 'Resolución HCF N° 890/2026',
            ]);

        $response->assertRedirect(route('activities.show', $this->activity));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('activity_certificate_configs', [
            'activity_id' => $this->activity->id,
            'certificate_template_id' => $template?->id,
            'custom_title' => 'DIPLOMA DE EXCELENCIA ACADÉMICA',
        ]);

        $this->activity->refresh();
        $config = $this->activity->certificateConfig;
        $this->assertEquals('Virtual', $config->custom_fields_schema['modalidad']);
        $this->assertEquals('Resolución HCF N° 890/2026', $config->custom_fields_schema['resolucion']);
    }
}
