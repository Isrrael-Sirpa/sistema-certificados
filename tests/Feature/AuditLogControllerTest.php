<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->operator = User::whereHas('role', fn ($query) => $query->where('name', Role::OPERATOR))->firstOrFail();
    }

    public function test_only_administrators_can_view_audit_logs(): void
    {
        $this->actingAs($this->admin)->get(route('audit.index'))->assertOk();

        $unit = OrganizationalUnit::firstOrFail();
        foreach ([Role::OPERATOR, Role::JEFE_CARRERA, Role::SECRETARIA] as $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $user = User::factory()->create([
                'role_id' => $role->id,
                'organizational_unit_id' => $unit->id,
            ]);

            $this->actingAs($user)->get(route('audit.index'))->assertForbidden();
        }
    }

    public function test_search_matches_certificate_codes_and_user_names_and_offers_a_clear_button(): void
    {
        $codeLog = AuditLog::create([
            'user_id' => $this->admin->id,
            'action' => 'certificate_issued',
            'description' => 'Certificado CERT-2026-0001 emitido',
        ]);
        $userLog = AuditLog::create([
            'user_id' => $this->operator->id,
            'action' => 'activity_updated',
            'description' => 'Se actualizó el calendario académico',
        ]);
        AuditLog::create([
            'action' => 'template_created',
            'description' => 'Plantilla institucional creada',
        ]);

        $codeResponse = $this->actingAs($this->admin)
            ->get(route('audit.index', ['search' => 'CERT-2026-0001']))
            ->assertOk()
            ->assertSee('Limpiar')
            ->assertSee('Mostrando 1 a 1 de 1 registros');

        $this->assertSame([$codeLog->id], $codeResponse->viewData('logs')->getCollection()->pluck('id')->all());

        $userResponse = $this->actingAs($this->admin)
            ->get(route('audit.index', ['search' => $this->operator->name]))
            ->assertOk();

        $this->assertSame([$userLog->id], $userResponse->viewData('logs')->getCollection()->pluck('id')->all());
    }

    public function test_action_filter_uses_spanish_labels_and_excludes_session_and_download_actions(): void
    {
        AuditLog::create(['action' => 'login', 'description' => 'Inicio de sesión histórico']);
        AuditLog::create(['action' => 'logout', 'description' => 'Cierre de sesión histórico']);
        AuditLog::create(['action' => 'certificate_download', 'description' => 'Descarga histórica']);
        AuditLog::create(['action' => 'ORGANIZATIONAL_UNIT_CREATED', 'description' => 'Unidad registrada']);
        AuditLog::create(['action' => 'template_duplicated', 'description' => 'Plantilla duplicada']);

        $response = $this->actingAs($this->admin)->get(route('audit.index'))->assertOk();
        $actionValues = collect($response->viewData('actions'))->pluck('value');

        $this->assertFalse($actionValues->contains('login'));
        $this->assertFalse($actionValues->contains('logout'));
        $this->assertFalse($actionValues->contains('certificate_download'));
        $response->assertSee('Unidad organizativa creada');
        $response->assertSee('Plantilla duplicada');
        $response->assertSee('bg-emerald-100 text-emerald-800');
        $response->assertSee('bg-amber-100 text-amber-800');
    }

    public function test_action_presentation_handles_uppercase_keys_and_unknown_actions(): void
    {
        $presentation = AuditLog::actionPresentation('ORGANIZATIONAL_UNIT_CREATED');

        $this->assertSame('Unidad organizativa creada', $presentation['label']);
        $this->assertSame('bg-emerald-100 text-emerald-800', $presentation['badge_class']);

        $fallback = AuditLog::actionPresentation('FUTURE_ACTION');

        $this->assertSame('Future Action', $fallback['label']);
        $this->assertSame('bg-slate-100 text-slate-700', $fallback['badge_class']);
    }

    public function test_pagination_summary_is_in_spanish(): void
    {
        for ($index = 0; $index < 23; $index++) {
            AuditLog::create([
                'user_id' => $this->admin->id,
                'action' => 'activity_created',
                'description' => 'Actividad de prueba '.$index,
            ]);
        }

        $this->actingAs($this->admin)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Mostrando 1 a 20 de 23 registros');
    }
}
