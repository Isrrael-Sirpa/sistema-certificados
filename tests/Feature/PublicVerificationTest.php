<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateType;
use App\Models\Role;
use App\Models\User;
use App\Services\CertificateService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PublicVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_search_screen_can_be_rendered(): void
    {
        $response = $this->get('/verificar');
        $response->assertStatus(200);
        $response->assertSee('Verificación de Certificados Académicos');
    }

    public function test_public_qr_verification_shows_valid_certificate(): void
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
            'issue_date' => now()->toDateString(),
        ], $user);

        $response = $this->get($certificate->verification_url);
        $response->assertStatus(200);
        $response->assertSee('Certificado Oficial Válido');
        $response->assertSee('VIGENTE');
        $response->assertSee('VIGENTE HASTA '.Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y'));
        $response->assertSee($certificate->certificate_code);
        $response->assertSee($beneficiary->full_name);
        $response->assertSee('Actividad Académica');
        $response->assertSee('Fecha de emisión');
        $response->assertSee('Autoridad emisora');
        $response->assertSee('rounded-md');
        $response->assertSee('Consultar otro certificado');
        $response->assertDontSee('Verificado con el servidor central');
    }

    public function test_public_verification_card_shows_permanent_validity_in_semantic_green(): void
    {
        $baseType = CertificateType::where('code', 'asistencia')->firstOrFail();
        $type = $baseType->replicate();
        $type->name = 'Reconocimiento permanente';
        $type->code = 'reconocimiento_permanente_publico';
        $type->validity_mode = 'permanent';
        $type->has_score = false;
        $type->save();
        $certificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => Beneficiary::firstOrFail()->id,
            'activity_id' => Activity::firstOrFail()->id,
            'certificate_type_id' => $type->id,
        ], User::firstOrFail());

        $this->get(route('verification.show', [
            'token' => $certificate->verification_token,
            'signature' => str_repeat('0', 64),
        ]))->assertNotFound();

        $response = $this->get(route('verification.show', [
            'token' => $certificate->verification_token,
            'signature' => $certificate->verificationSignature(),
        ]))->assertOk();

        $response->assertSee('VIGENTE · PERMANENTE');
        $response->assertSee('Vigencia institucional:');
        $response->assertSee('bg-emerald-50');
        $response->assertDontSee('Fecha de vencimiento');
    }

    public function test_hidden_certificate_cannot_be_found_by_qr_or_manual_code_but_remains_in_admin_list(): void
    {
        $certificate = $this->issueSearchCertificate(Beneficiary::firstOrFail());
        $certificate->beneficiary->update(['first_name' => 'Nombre Oculto Exclusivo', 'last_name' => 'Certificado']);
        $certificate->update(['is_public' => false]);

        $this->get(route('verification.show', $certificate->verification_token))->assertNotFound();
        $this->post(route('verification.search'), ['certificate_code' => $certificate->certificate_code])
            ->assertRedirect()->assertSessionHas('error');
        $this->post(route('verification.search'), ['certificate_code' => 'Nombre Oculto Exclusivo'])
            ->assertRedirect()->assertSessionHas('error');
        $this->actingAs(User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail())
            ->get(route('certificates.index'))
            ->assertOk()
            ->assertSee($certificate->certificate_code)
            ->assertSee('Oculto');
    }

    public function test_visibility_confirmation_dialogs_use_the_alpine_scope_on_both_admin_pages(): void
    {
        $this->issueSearchCertificate(Beneficiary::firstOrFail());
        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->actingAs($admin);

        $this->assertVisibilityDialogIsScoped(
            $this->get(route('certificates.index'))->assertOk()->getContent()
        );
        $this->assertVisibilityDialogIsScoped(
            $this->get(route('activities.show', Activity::firstOrFail()))->assertOk()->getContent()
        );
    }

    public function test_bulk_visibility_is_limited_to_activity_and_does_not_change_certificate_status(): void
    {
        $activity = Activity::firstOrFail();
        $otherActivity = $activity->replicate();
        $otherActivity->name = 'Actividad fuera del conjunto';
        $otherActivity->save();
        $beneficiaries = Beneficiary::orderBy('id')->limit(2)->get();
        $certificate = $this->issueSearchCertificate($beneficiaries[0]);
        $otherCertificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiaries[1]->id,
            'activity_id' => $otherActivity->id,
            'certificate_type_id' => CertificateType::where('code', 'asistencia')->firstOrFail()->id,
        ], User::firstOrFail());

        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->actingAs($admin)->post(route('activities.portal-visibility.bulk', $activity), ['is_public' => false])
            ->assertRedirect(route('activities.show', $activity))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('certificates', ['id' => $certificate->id, 'is_public' => false, 'status' => Certificate::STATUS_VIGENTE]);
        $this->assertDatabaseHas('certificates', ['id' => $otherCertificate->id, 'is_public' => true]);
    }

    public function test_individual_visibility_endpoint_validates_boolean_and_changes_only_the_certificate(): void
    {
        $certificate = $this->issueSearchCertificate(Beneficiary::firstOrFail());
        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();

        $this->actingAs($admin)->patch(route('certificates.portal-visibility.update', $certificate), ['is_public' => 'invalid'])
            ->assertSessionHasErrors('is_public');
        $this->actingAs($admin)->patch(route('certificates.portal-visibility.update', $certificate), ['is_public' => '0'])
            ->assertRedirect();

        $this->assertDatabaseHas('certificates', ['id' => $certificate->id, 'is_public' => false]);
        $this->assertDatabaseMissing('beneficiaries', ['id' => $certificate->beneficiary_id, 'is_public' => false]);
    }

    public function test_general_bulk_visibility_uses_the_filtered_activity_results(): void
    {
        $activity = Activity::firstOrFail();
        $otherActivity = $activity->replicate();
        $otherActivity->name = 'Actividad no filtrada';
        $otherActivity->save();
        $beneficiaries = Beneficiary::orderBy('id')->limit(2)->get();
        $certificate = $this->issueSearchCertificate($beneficiaries[0]);
        $otherCertificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiaries[1]->id,
            'activity_id' => $otherActivity->id,
            'certificate_type_id' => CertificateType::where('code', 'asistencia')->firstOrFail()->id,
        ], User::firstOrFail());
        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();

        $this->actingAs($admin)->post(route('certificates.portal-visibility.bulk'), [
            'is_public' => false,
            'activity_id' => $activity->id,
        ])->assertRedirect()->assertSessionHas('success', 'Se marcaron 1 certificado(s) como ocultos.');

        $this->assertDatabaseHas('certificates', ['id' => $certificate->id, 'is_public' => false]);
        $this->assertDatabaseHas('certificates', ['id' => $otherCertificate->id, 'is_public' => true]);
    }

    public function test_public_qr_verification_shows_expired_when_past_3_years(): void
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
            'issue_date' => '2020-01-01',
        ], $user);

        $response = $this->get($certificate->verification_url);
        $response->assertStatus(200);
        $response->assertSee('Certificado Expirado');
        $response->assertSee('EXPIRADO');
        $response->assertSee('Vencimiento:');
        $response->assertSee('su vigencia reglamentaria ha finalizado');
    }

    public function test_public_qr_verification_shows_revoked_status(): void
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

        $service->revokeCertificate($certificate, $user, 'Certificado duplicado por error');

        $response = $this->get($certificate->verification_url);
        $response->assertStatus(200);
        $response->assertSee('Certificado Revocado / Anulado');
        $response->assertSee('REVOCADO');
        $response->assertDontSee('Certificado duplicado por error');
        $response->assertDontSee('Motivo de revocación:');
    }

    public function test_manual_code_search_redirects_to_verification(): void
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

        $response = $this->post('/verificar/buscar', [
            'certificate_code' => $certificate->certificate_code,
        ]);

        $response->assertRedirect(route('verification.show', [
            'token' => $certificate->verification_token,
            'signature' => $certificate->verificationSignature(),
            'method' => 'manual_code',
        ]));
    }

    public function test_non_existent_token_returns_404_view(): void
    {
        $response = $this->get('/verificar/00000000-0000-0000-0000-000000000000');
        $response->assertStatus(404);
        $response->assertSee('Certificado No Encontrado');
        $response->assertSee('Consultar otro certificado');
        $response->assertSee('rounded-md');
        $response->assertSee('Código o identificador consultado');
    }

    public function test_name_search_requires_every_term_and_opens_a_unique_match(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $beneficiary->update(['first_name' => 'Ana', 'last_name' => 'Gómez']);
        $certificate = $this->issueSearchCertificate($beneficiary);

        $this->post(route('verification.search'), ['certificate_code' => 'gómez ANA'])
            ->assertRedirect(route('verification.show', [
                'token' => $certificate->verification_token,
                'signature' => $certificate->verificationSignature(),
                'method' => 'manual_search',
            ]));
        $this->post(route('verification.search'), ['certificate_code' => 'Ana ApellidoAusente'])
            ->assertRedirect()->assertSessionHas('error');
    }

    public function test_name_search_lists_multiple_certificates_without_loading_their_snapshots(): void
    {
        $beneficiaries = Beneficiary::orderBy('id')->limit(2)->get();
        foreach ($beneficiaries as $index => $beneficiary) {
            $beneficiary->update(['first_name' => 'Ana', 'last_name' => 'Titular '.($index + 1)]);
            $this->issueSearchCertificate($beneficiary);
        }

        $response = $this->post(route('verification.search'), ['certificate_code' => 'Ana']);
        $response->assertOk()->assertSee('Ana Titular 1')->assertSee('Ana Titular 2');
        $results = $response->viewData('searchResults');
        $this->assertCount(2, $results);
        $this->assertArrayNotHasKey('snapshot_data', $results->first()->getAttributes());
    }

    #[TestWith(['ab%'])]
    #[TestWith(['ab_'])]
    #[TestWith(['%Ana%'])]
    public function test_name_search_treats_sql_wildcards_as_literal_text(string $search): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $beneficiary->update(['first_name' => 'Ana', 'last_name' => 'Prueba']);
        $this->issueSearchCertificate($beneficiary);

        $this->post(route('verification.search'), ['certificate_code' => $search])
            ->assertRedirect()->assertSessionHas('error');
    }

    public function test_name_search_can_find_names_containing_literal_wildcards(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $beneficiary->update(['first_name' => 'Ana_100%!', 'last_name' => 'Prueba']);
        $certificate = $this->issueSearchCertificate($beneficiary);

        $this->post(route('verification.search'), ['certificate_code' => 'Ana_100%!'])
            ->assertRedirect(route('verification.show', [
                'token' => $certificate->verification_token,
                'signature' => $certificate->verificationSignature(),
                'method' => 'manual_search',
            ]));
    }

    #[TestWith(['manual_search', 'manual_search'])]
    #[TestWith([['qr_scan'], 'qr_scan'])]
    #[TestWith(['metodo-desconocido-demasiado-largo', 'qr_scan'])]
    public function test_verification_only_records_supported_methods(mixed $method, string $expected): void
    {
        $certificate = $this->issueSearchCertificate(Beneficiary::firstOrFail());
        $this->get(route('verification.show', [
            'token' => $certificate->verification_token,
            'signature' => $certificate->verificationSignature(),
            'method' => $method,
        ]))
            ->assertOk();
        $this->assertDatabaseHas('certificate_verifications', [
            'certificate_id' => $certificate->id,
            'verification_method' => $expected,
        ]);
    }

    private function issueSearchCertificate(Beneficiary $beneficiary): Certificate
    {
        return app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => Activity::firstOrFail()->id,
            'certificate_type_id' => CertificateType::where('code', 'asistencia')->firstOrFail()->id,
        ], User::firstOrFail());
    }

    private function assertVisibilityDialogIsScoped(string $html): void
    {
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $dialog = $xpath->query('//*[@x-show="visibilityForm !== null"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $dialog);
        $this->assertStringContainsString('visibilityForm', $dialog->getAttribute('x-data'));
        $this->assertStringContainsString('visibilityMessage', $dialog->getAttribute('x-data'));
        $this->assertSame(3, substr_count($html, "@click=\"\$dispatch('confirm-visibility'"));
        $this->assertStringContainsString('@confirm-visibility.window="visibilityForm = $event.detail.form; visibilityMessage = $event.detail.message"', $html);
        $cancel = $xpath->query('.//button[normalize-space(.)="Cancelar"]', $dialog)->item(0);
        $confirm = $xpath->query('.//button[normalize-space(.)="Confirmar"]', $dialog)->item(0);

        $this->assertInstanceOf(\DOMElement::class, $cancel);
        $this->assertStringContainsString('@click="visibilityForm = null"', $html);
        $this->assertInstanceOf(\DOMElement::class, $confirm);
        $this->assertStringContainsString('@click="visibilityForm.submit(); visibilityForm = null"', $html);
    }
}
