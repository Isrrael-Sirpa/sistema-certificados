<?php

namespace Tests\Feature;

use App\Models\CertificateTemplate;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificateTemplateDuplicationPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected OrganizationalUnit $unit;

    protected OrganizationalUnit $otherUnit;

    protected CertificateTemplate $centralTemplate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->unit = OrganizationalUnit::where('code', 'quimica_industrial')->firstOrFail();
        $this->otherUnit = OrganizationalUnit::where('code', 'mecanica_industrial')->firstOrFail();
        $this->centralTemplate = CertificateTemplate::whereNull('organizational_unit_id')->firstOrFail();
    }

    public function test_career_manager_sees_duplicate_for_central_and_own_unit_templates_in_both_catalog_views(): void
    {
        $manager = $this->userInUnit(Role::JEFE_CARRERA, $this->unit);
        $ownTemplate = $this->createUnitTemplate($this->unit, 'Plantilla propia de prueba');
        $otherTemplate = $this->createUnitTemplate($this->otherUnit, 'Plantilla de otra unidad');

        $centralContent = $this->actingAs($manager)
            ->get(route('templates.index', ['search' => $this->centralTemplate->name]))
            ->assertOk()
            ->getContent();
        $ownContent = $this->get(route('templates.index', ['search' => $ownTemplate->name]))
            ->assertOk()
            ->getContent();
        $otherContent = $this->get(route('templates.index', ['search' => $otherTemplate->name]))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($centralContent, "targetTemplateId = {$this->centralTemplate->id};"));
        $this->assertSame(1, substr_count($ownContent, "targetTemplateId = {$ownTemplate->id};"));
        $this->assertSame(0, substr_count($otherContent, "targetTemplateId = {$otherTemplate->id};"));
        $this->assertStringContainsString("@click=\"setView('cards')\"", $centralContent);
        $this->assertStringContainsString("viewMode === 'list' && 'sm:flex sm:flex-wrap sm:justify-end'", $centralContent);
    }

    public function test_operator_can_duplicate_own_unit_template_without_changing_it_but_cannot_duplicate_central_template(): void
    {
        $operator = $this->userInUnit(Role::OPERATOR, $this->unit);
        $ownTemplate = $this->createUnitTemplate($this->unit, 'Plantilla local del operador');
        $originalValues = $ownTemplate->only(['name', 'slug', 'organizational_unit_id', 'configuration', 'current_version', 'is_active']);
        $originalUpdatedAt = $ownTemplate->getRawOriginal('updated_at');

        $catalog = $this->actingAs($operator)
            ->get(route('templates.index', ['search' => $ownTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(1, substr_count($catalog, "targetTemplateId = {$ownTemplate->id};"));

        $centralCatalog = $this->get(route('templates.index', ['search' => $this->centralTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(0, substr_count($centralCatalog, "targetTemplateId = {$this->centralTemplate->id};"));

        $this->post(route('templates.duplicate', $ownTemplate), ['name' => 'Copia propia del operador'])
            ->assertRedirect();

        $copy = CertificateTemplate::where('name', 'Copia propia del operador')->firstOrFail();
        $this->assertSame($this->unit->id, $copy->organizational_unit_id);
        $this->assertSame($ownTemplate->configuration, $copy->configuration);
        $this->assertSame($originalValues, $ownTemplate->fresh()->only(array_keys($originalValues)));
        $this->assertSame($originalUpdatedAt, $ownTemplate->fresh()->getRawOriginal('updated_at'));

        $templateCount = CertificateTemplate::count();
        $this->post(route('templates.duplicate', $this->centralTemplate), ['name' => 'Copia central no autorizada'])
            ->assertForbidden();

        $this->assertSame($templateCount, CertificateTemplate::count());
        $this->assertDatabaseMissing('certificate_templates', ['name' => 'Copia central no autorizada']);
    }

    public function test_career_manager_can_duplicate_central_template_into_assigned_unit(): void
    {
        $manager = $this->userInUnit(Role::SECRETARIA, $this->unit);
        $originalValues = $this->centralTemplate->only(['name', 'slug', 'organizational_unit_id', 'configuration', 'current_version', 'is_active']);
        $originalUpdatedAt = $this->centralTemplate->getRawOriginal('updated_at');

        $this->actingAs($manager)
            ->post(route('templates.duplicate', $this->centralTemplate), ['name' => 'Copia central de unidad'])
            ->assertRedirect();

        $copy = CertificateTemplate::where('name', 'Copia central de unidad')->firstOrFail();
        $this->assertSame($this->unit->id, $copy->organizational_unit_id);
        $this->assertSame($this->centralTemplate->configuration, $copy->configuration);
        $this->assertSame($originalValues, $this->centralTemplate->fresh()->only(array_keys($originalValues)));
        $this->assertSame($originalUpdatedAt, $this->centralTemplate->fresh()->getRawOriginal('updated_at'));
    }

    public function test_career_manager_cannot_duplicate_another_units_template_through_either_creation_flow(): void
    {
        $manager = $this->userInUnit(Role::JEFE_CARRERA, $this->unit);
        $otherTemplate = $this->createUnitTemplate($this->otherUnit, 'Plantilla restringida');
        $templateCount = CertificateTemplate::count();

        $this->actingAs($manager)
            ->post(route('templates.duplicate', $otherTemplate), ['name' => 'Copia no autorizada'])
            ->assertForbidden();

        $this->post(route('templates.store'), [
            'name' => 'Copia por asistente no autorizada',
            'category' => $otherTemplate->category,
            'orientation' => $otherTemplate->orientation,
            'creation_mode' => 'duplicate',
            'source_template_id' => $otherTemplate->id,
        ])->assertForbidden();

        $this->assertSame($templateCount, CertificateTemplate::count());
    }

    private function userInUnit(string $roleName, OrganizationalUnit $unit): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'organizational_unit_id' => $unit->id,
        ]);
    }

    private function createUnitTemplate(OrganizationalUnit $unit, string $name): CertificateTemplate
    {
        $this->centralTemplate->refresh();

        return CertificateTemplate::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'category' => $this->centralTemplate->category,
            'organizational_unit_id' => $unit->id,
            'description' => 'Plantilla de prueba',
            'view_path' => $this->centralTemplate->view_path,
            'orientation' => $this->centralTemplate->orientation,
            'configuration' => $this->centralTemplate->configuration,
            'current_version' => 1,
            'is_active' => true,
            'is_default' => false,
            'created_by_user_id' => $this->admin->id,
        ]);
    }
}
