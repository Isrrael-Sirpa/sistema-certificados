<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\BeneficiaryRegistrationNumber;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\Role;
use App\Models\User;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_certificate_can_be_issued_with_3_year_validity_and_unique_token(): void
    {
        $user = User::first();
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::first();

        $service = app(CertificateService::class);
        $certificate = $service->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
            'issue_date' => '2026-09-15',
        ], $user);

        $this->assertNotNull($certificate->id);
        $this->assertStringStartsWith('CERT-2026-', $certificate->certificate_code);
        $this->assertNotEmpty($certificate->verification_token);
        $this->assertEquals('2026-09-15', $certificate->issue_date->format('Y-m-d'));

        // Comprobar regla de 3 años de vigencia exacta
        $this->assertEquals('2029-09-15', $certificate->expiration_date->format('Y-m-d'));
        $this->assertEquals(Certificate::STATUS_VIGENTE, $certificate->calculated_status);
        $this->assertTrue($certificate->isValid());
        $this->assertFalse($certificate->isExpired());
        $this->assertFalse($certificate->isRevoked());
    }

    public function test_certificate_pdf_can_be_rendered(): void
    {
        $user = User::first();
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();

        $service = app(CertificateService::class);
        $certificate = $service->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
        ], $user);

        $pdfService = app(CertificatePdfService::class);
        $pdf = $pdfService->render($certificate);

        $this->assertNotEmpty($pdf->output());
    }

    public function test_certificate_snapshot_resolves_registration_number_for_activity_unit_and_leaves_it_blank_when_missing(): void
    {
        $user = User::firstOrFail();
        $activity = Activity::firstOrFail();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $configuration = $template->configuration ?? [];
        $configuration['elements'] = [[
            'id' => 'beneficiary-registration-number',
            'type' => 'text',
            'content' => 'R.U. {{beneficiario.ru}}',
        ]];
        $template->update(['configuration' => $configuration]);

        $registeredBeneficiary = Beneficiary::firstOrFail();
        BeneficiaryRegistrationNumber::create([
            'beneficiary_id' => $registeredBeneficiary->id,
            'organizational_unit_id' => $activity->organizational_unit_id,
            'registration_number' => 'RU-2026-001',
        ]);
        $registeredCertificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $registeredBeneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
        ], $user);

        $unregisteredBeneficiary = Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => 'TEST-RU-EMPTY',
            'first_name' => 'Sin',
            'last_name' => 'Registro',
            'primary_organizational_unit_id' => $activity->organizational_unit_id,
        ]);
        $unregisteredCertificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $unregisteredBeneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
        ], $user);

        $this->assertSame('R.U. RU-2026-001', $registeredCertificate->snapshot_data['design_schema']['elements'][0]['resolved_content']);
        $this->assertSame('R.U. ', $unregisteredCertificate->snapshot_data['design_schema']['elements'][0]['resolved_content']);
    }

    public function test_beneficiary_name_elements_can_hide_academic_title_and_expose_separate_name_variables(): void
    {
        $user = User::firstOrFail();
        $beneficiary = Beneficiary::firstOrFail();
        $beneficiary->update(['academic_title' => 'Univ.']);
        $activity = Activity::firstOrFail();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $configuration = $template->configuration ?? [];
        $configuration['elements'] = [
            ['id' => 'beneficiary-title-default', 'type' => 'text', 'content' => '{{beneficiario.nombre}}'],
            ['id' => 'beneficiary-title-hidden', 'type' => 'text', 'content' => '{{beneficiario.nombre}}', 'include_academic_title' => false],
            ['id' => 'beneficiary-name-parts', 'type' => 'text', 'content' => '{{beneficiario.nombre_completo}} | {{beneficiario.grado}}'],
        ];
        $template->update(['configuration' => $configuration]);

        $certificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
        ], $user);
        $elements = collect($certificate->snapshot_data['design_schema']['elements'])->keyBy('id');

        $this->assertSame(true, $elements['beneficiary-title-default']['include_academic_title']);
        $this->assertSame('Univ. '.$beneficiary->full_name, $elements['beneficiary-title-default']['resolved_content']);
        $this->assertSame($beneficiary->full_name, $elements['beneficiary-title-hidden']['resolved_content']);
        $this->assertSame($beneficiary->full_name.' | Univ.', $elements['beneficiary-name-parts']['resolved_content']);
    }

    public function test_activity_certificate_preview_uses_the_pdf_renderer_without_creating_a_certificate(): void
    {
        $activity = Activity::firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $user = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $certificateCount = Certificate::count();

        $this->actingAs($user)
            ->get(route('activities.certificate-preview', ['activity' => $activity, 'template_id' => $template->id]))
            ->assertOk()
            ->assertSee('datos de prueba identificados');

        $this->actingAs($user)
            ->get(route('activities.certificate-preview.pdf', ['activity' => $activity, 'template_id' => $template->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame($certificateCount, Certificate::count());
    }

    public function test_certificate_revocation_updates_status(): void
    {
        $user = User::first();
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();

        $service = app(CertificateService::class);
        $certificate = $service->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
        ], $user);

        $service->revokeCertificate($certificate, $user, 'Error en el nombre del beneficiario');

        $this->assertEquals(Certificate::STATUS_REVOCADO, $certificate->calculated_status);
        $this->assertTrue($certificate->isRevoked());
        $this->assertFalse($certificate->isValid());
    }

    public function test_issued_certificate_remains_immutable_when_template_changes(): void
    {
        $user = User::first();
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::first();

        $originalPrimaryColor = $template->configuration['primary_color'];

        $service = app(CertificateService::class);
        $certificate = $service->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
        ], $user);

        // Snapshot congelado debe existir con el color original
        $this->assertNotNull($certificate->snapshot_data);
        $this->assertEquals($originalPrimaryColor, $certificate->snapshot_data['design_schema']['primary_color']);

        // Ahora simulamos que un administrador modifica la plantilla en el futuro (v2)
        $newConfig = $template->configuration;
        $newConfig['primary_color'] = '#ff0000'; // Cambio drástico a rojo
        $template->update([
            'configuration' => $newConfig,
            'current_version' => 2,
        ]);

        // Recargar certificado emitido
        $certificate->refresh();

        // El certificado emitido DEBE mantener su diseño original inmutable
        $this->assertEquals($originalPrimaryColor, $certificate->snapshot_data['design_schema']['primary_color']);
        $this->assertNotEquals('#ff0000', $certificate->snapshot_data['design_schema']['primary_color']);
    }

    public function test_issued_pdf_keeps_its_original_paper_after_the_template_changes(): void
    {
        $user = User::firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $configuration = $template->configuration ?? [];
        $configuration['page'] = [
            ...($configuration['page'] ?? []),
            'paper_format' => 'legal',
            'orientation' => 'landscape',
            'width_mm' => 355.6,
            'height_mm' => 215.9,
        ];
        $template->update(['orientation' => 'landscape', 'configuration' => $configuration]);

        $certificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => Beneficiary::firstOrFail()->id,
            'activity_id' => Activity::firstOrFail()->id,
            'certificate_type_id' => CertificateType::where('code', 'asistencia')->firstOrFail()->id,
            'certificate_template_id' => $template->id,
        ], $user);
        $originalSnapshot = $certificate->snapshot_data;

        $this->assertSame('legal', $originalSnapshot['paper_format']);
        $this->assertSame(355.6, $originalSnapshot['design_schema']['page']['width_mm']);
        $this->assertSame(215.9, $originalSnapshot['design_schema']['page']['height_mm']);

        $template->update([
            'orientation' => 'portrait',
            'configuration' => array_merge($configuration, [
                'page' => ['paper_format' => 'a4', 'orientation' => 'portrait', 'width_mm' => 210, 'height_mm' => 297],
            ]),
        ]);

        $pdf = app(CertificatePdfService::class)->render($certificate->fresh());
        $pdf->output();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $this->assertEqualsWithDelta(355.6 * 72 / 25.4, $canvas->get_width(), 0.1);
        $this->assertEqualsWithDelta(215.9 * 72 / 25.4, $canvas->get_height(), 0.1);
        $this->assertSame($originalSnapshot, $certificate->fresh()->snapshot_data);
    }

    public function test_manual_signature_block_is_saved_and_rendered_without_a_signature_asset(): void
    {
        $user = User::firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $configuration = $template->configuration ?? [];
        $configuration['elements'] = [[
            'id' => 'manual-signature',
            'type' => 'signature_block',
            'manual_signature' => true,
            'x' => 35,
            'y' => 75,
            'width' => 30,
            'height' => 14,
            'content' => 'Nombre editable',
            'subtitle' => 'Cargo editable',
            'styles' => [
                'signature_line_width' => 72,
                'signature_line_color' => '#123456',
                'signature_line_thickness' => 1.2,
            ],
        ]];
        foreach ([1, 2] as $layoutVersion) {
            $configuration['layout_version'] = $layoutVersion;
            $template->update(['configuration' => $configuration]);

            $certificate = app(CertificateService::class)->issueCertificate([
                'beneficiary_id' => Beneficiary::firstOrFail()->id,
                'activity_id' => Activity::firstOrFail()->id,
                'certificate_type_id' => CertificateType::where('code', $layoutVersion === 1 ? 'asistencia' : 'disertante')->firstOrFail()->id,
                'certificate_template_id' => $template->id,
            ], $user);
            $pdf = app(CertificatePdfService::class)->render($certificate);

            $this->assertNotEmpty($pdf->output());
            $this->assertSame('Nombre editable', $certificate->snapshot_data['design_schema']['elements'][0]['content']);
            $this->assertSame('Cargo editable', $certificate->snapshot_data['design_schema']['elements'][0]['subtitle']);
            $this->assertArrayNotHasKey('asset_id', $certificate->snapshot_data['design_schema']['elements'][0]);
        }
    }
}
