<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateType;
use App\Models\User;
use App\Services\CertificateService;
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

        $response = $this->get('/verificar/'.$certificate->verification_token);
        $response->assertStatus(200);
        $response->assertSee('Certificado Oficial Válido');
        $response->assertSee('VIGENTE');
        $response->assertSee($certificate->certificate_code);
        $response->assertSee($beneficiary->full_name);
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

        $response = $this->get('/verificar/'.$certificate->verification_token);
        $response->assertStatus(200);
        $response->assertSee('Certificado Expirado');
        $response->assertSee('EXPIRADO');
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

        $response = $this->get('/verificar/'.$certificate->verification_token);
        $response->assertStatus(200);
        $response->assertSee('Certificado Revocado / Anulado');
        $response->assertSee('REVOCADO');
        $response->assertSee('Certificado duplicado por error');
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

        $response->assertRedirect('/verificar/'.$certificate->verification_token.'?method=manual_code');
    }

    public function test_non_existent_token_returns_404_view(): void
    {
        $response = $this->get('/verificar/00000000-0000-0000-0000-000000000000');
        $response->assertStatus(404);
        $response->assertSee('Certificado No Encontrado');
    }

    public function test_name_search_requires_every_term_and_opens_a_unique_match(): void
    {
        $beneficiary = Beneficiary::firstOrFail();
        $beneficiary->update(['first_name' => 'Ana', 'last_name' => 'Gómez']);
        $certificate = $this->issueSearchCertificate($beneficiary);

        $this->post(route('verification.search'), ['certificate_code' => 'gómez ANA'])
            ->assertRedirect(route('verification.show', ['token' => $certificate->verification_token, 'method' => 'manual_search']));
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

    #[TestWith(['%'])]
    #[TestWith(['_'])]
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
            ->assertRedirect(route('verification.show', ['token' => $certificate->verification_token, 'method' => 'manual_search']));
    }

    #[TestWith(['manual_search', 'manual_search'])]
    #[TestWith([['qr_scan'], 'qr_scan'])]
    #[TestWith(['metodo-desconocido-demasiado-largo', 'qr_scan'])]
    public function test_verification_only_records_supported_methods(mixed $method, string $expected): void
    {
        $certificate = $this->issueSearchCertificate(Beneficiary::firstOrFail());
        $this->get(route('verification.show', ['token' => $certificate->verification_token, 'method' => $method]))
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
}
