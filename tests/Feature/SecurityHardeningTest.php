<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Support\CssSafe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_operator_without_unit_is_denied(): void
    {
        $operatorRole = Role::where('name', Role::OPERATOR)->firstOrFail();
        $unit = OrganizationalUnit::create([
            'name' => 'Legacy test unit',
            'code' => 'LEG',
            'type' => 'carrera',
            'is_active' => true,
        ]);
        $operator = User::factory()->create([
            'role_id' => $operatorRole->id,
            'organizational_unit_id' => $unit->id,
        ]);
        DB::table('users')
            ->where('id', $operator->id)
            ->update(['organizational_unit_id' => null]);
        $operator->refresh();

        $this->actingAs($operator)->get(route('dashboard'))->assertForbidden();
    }

    public function test_css_values_are_sanitized_and_client_asset_data_is_removed(): void
    {
        $this->assertSame('#abc', CssSafe::color('#abc'));
        $this->assertSame('#000000', CssSafe::color('red; background:url(evil)'));
        $this->assertSame('DejaVu Serif', CssSafe::font('serif; color:red'));
        $this->assertSame(100.0, CssSafe::num('999', 0, 100));

        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $template = CertificateTemplate::firstOrFail();
        $schema = [
            'elements' => [[
                'type' => 'text',
                'content' => 'Seguro',
                'asset_base64' => 'data:image/svg+xml;base64,attacker',
                'styles' => [
                    'font_family' => 'serif; color:red',
                    'text_color' => 'red; background:url(evil)',
                ],
            ]],
        ];

        $this->actingAs($admin)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'schema_json' => json_encode($schema, JSON_THROW_ON_ERROR),
        ])->assertRedirect();

        $savedSchema = $template->fresh()->configuration;
        $this->assertArrayNotHasKey('asset_base64', $savedSchema['elements'][0]);
        $this->assertSame('DejaVu Serif', $savedSchema['elements'][0]['styles']['font_family']);
        $this->assertSame('#000000', $savedSchema['elements'][0]['styles']['text_color']);
    }

    public function test_verification_url_uses_configured_host_instead_of_request_host(): void
    {
        config(['app.url' => 'https://certificados.example.edu/']);
        request()->headers->set('Host', 'attacker.example');

        $certificate = new Certificate(['verification_token' => 'fixed-token']);

        $this->assertSame(
            'https://certificados.example.edu/verificar/fixed-token?signature='.hash_hmac('sha256', 'fixed-token', (string) config('app.key')),
            $certificate->verification_url
        );
    }

    public function test_revoked_certificate_download_returns_gone_without_exposing_reason(): void
    {
        $admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $beneficiary = Beneficiary::create([
            'first_name' => 'Ana',
            'last_name' => 'Prueba',
            'document_type' => 'CI',
            'document_number' => 'SEC-1001',
        ]);
        $activity = Activity::firstOrFail();
        $certificate = Certificate::create([
            'certificate_code' => 'CERT-2026-SEC001',
            'verification_token' => 'c579eac0-a16e-44a4-9234-0dec1e7ac905',
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => CertificateType::firstOrFail()->id,
            'certificate_template_id' => CertificateTemplate::firstOrFail()->id,
            'generated_by_user_id' => $admin->id,
            'issue_date' => now()->toDateString(),
            'expiration_date' => now()->addYear()->toDateString(),
            'status' => Certificate::STATUS_REVOCADO,
            'revoked_at' => now(),
            'revocation_reason' => 'MOTIVO CONFIDENCIAL ÚNICO',
            'is_public' => false,
        ]);

        config(['app.debug' => false]);

        $this->get(route('verification.show', [
            'token' => $certificate->verification_token,
            'signature' => $certificate->verificationSignature(),
        ]))->assertNotFound()
            ->assertDontSee('MOTIVO CONFIDENCIAL ÚNICO');

        $this->actingAs($admin)
            ->get(route('certificates.download', $certificate))
            ->assertGone()
            ->assertDontSee('MOTIVO CONFIDENCIAL ÚNICO');
    }
}
