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
        $this->unit = OrganizationalUnit::where('code', 'QMC')->firstOrFail();
        $this->otherUnit = OrganizationalUnit::where('code', 'MEI')->firstOrFail();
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

    public function test_operator_can_duplicate_central_template_and_edit_only_its_unit_copy(): void
    {
        $operator = $this->userInUnit(Role::OPERATOR, $this->unit);
        $ownTemplate = $this->createUnitTemplate($this->unit, 'Plantilla local del operador');
        $otherTemplate = $this->createUnitTemplate($this->otherUnit, 'Plantilla de otra unidad');
        $centralOriginalValues = $this->centralTemplate->only(['name', 'slug', 'organizational_unit_id', 'configuration', 'current_version', 'is_active']);
        $centralOriginalUpdatedAt = $this->centralTemplate->getRawOriginal('updated_at');

        $centralCatalog = $this->actingAs($operator)
            ->get(route('templates.index', ['search' => $this->centralTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(1, substr_count($centralCatalog, "targetTemplateId = {$this->centralTemplate->id};"));
        $this->assertStringContainsString('Duplicar plantilla', $centralCatalog);
        $this->assertStringContainsString('Ver PDF', $centralCatalog);
        $this->assertStringContainsString("@click=\"setView('cards')\"", $centralCatalog);
        $this->assertStringContainsString("@click=\"setView('list')\"", $centralCatalog);
        $this->assertStringContainsString("viewMode === 'list' && 'sm:flex sm:flex-wrap sm:justify-end'", $centralCatalog);

        $ownCatalog = $this->get(route('templates.index', ['search' => $ownTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(1, substr_count($ownCatalog, "targetTemplateId = {$ownTemplate->id};"));
        $this->assertStringContainsString('Abrir diseñador', $ownCatalog);

        $otherCatalog = $this->get(route('templates.index', ['search' => $otherTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(0, substr_count($otherCatalog, "targetTemplateId = {$otherTemplate->id};"));

        $this->post(route('templates.duplicate', $ownTemplate), ['name' => 'Copia propia del operador'])
            ->assertRedirect();

        $ownCopy = CertificateTemplate::where('name', 'Copia propia del operador')->firstOrFail();
        $this->assertSame($this->unit->id, $ownCopy->organizational_unit_id);

        $duplicateResponse = $this->post(route('templates.duplicate', $this->centralTemplate), ['name' => 'Copia central del operador']);

        $centralCopy = CertificateTemplate::where('name', 'Copia central del operador')->firstOrFail();
        $duplicateResponse->assertRedirect(route('templates.designer', $centralCopy));
        $this->assertSame($this->unit->id, $centralCopy->organizational_unit_id);
        $this->assertSame($this->centralTemplate->configuration, $centralCopy->configuration);

        $updatedSchema = $centralCopy->configuration;
        $updatedSchema['primary_color'] = '#123456';
        $this->put(route('templates.designer.update', $centralCopy), [
            'name' => $centralCopy->name,
            'category' => $centralCopy->category,
            'orientation' => $centralCopy->orientation,
            'description' => $centralCopy->description,
            'schema' => $updatedSchema,
            'create_new_version' => 1,
            'change_summary' => 'Personalización de unidad',
        ])->assertSessionHas('success');

        $this->assertSame('#123456', $centralCopy->fresh()->configuration['primary_color']);
        $this->put(route('templates.designer.update', $this->centralTemplate), [])
            ->assertForbidden();
        $this->delete(route('templates.destroy', $this->centralTemplate))
            ->assertForbidden();
        $this->post(route('templates.duplicate', $otherTemplate), ['name' => 'Copia de otra unidad'])
            ->assertForbidden();

        $this->assertSame($centralOriginalValues, $this->centralTemplate->fresh()->only(array_keys($centralOriginalValues)));
        $this->assertSame($centralOriginalUpdatedAt, $this->centralTemplate->fresh()->getRawOriginal('updated_at'));
        $this->assertDatabaseMissing('certificate_templates', ['name' => 'Copia de otra unidad']);
    }

    public function test_operator_with_inactive_unit_cannot_duplicate_central_template(): void
    {
        $this->unit->update(['is_active' => false]);
        $operator = $this->userInUnit(Role::OPERATOR, $this->unit);

        $this->actingAs($operator)
            ->get(route('templates.index'))
            ->assertForbidden();

        $this->post(route('templates.duplicate', $this->centralTemplate), ['name' => 'Copia desde unidad inactiva'])
            ->assertForbidden();

        $this->assertDatabaseMissing('certificate_templates', ['name' => 'Copia desde unidad inactiva']);
    }

    public function test_authenticated_user_with_active_unit_can_duplicate_shared_template_into_that_unit(): void
    {
        $unitUser = $this->userInUnit('Personal de unidad', $this->unit);

        $catalog = $this->actingAs($unitUser)
            ->get(route('templates.index', ['search' => $this->centralTemplate->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(1, substr_count($catalog, "targetTemplateId = {$this->centralTemplate->id};"));

        $this->post(route('templates.duplicate', $this->centralTemplate), ['name' => 'Copia de personal de unidad'])
            ->assertRedirect();

        $copy = CertificateTemplate::where('name', 'Copia de personal de unidad')->firstOrFail();
        $this->assertSame($this->unit->id, $copy->organizational_unit_id);
        $this->assertSame($this->centralTemplate->configuration, $copy->configuration);
    }

    public function test_operator_can_create_and_manage_only_templates_in_its_own_unit(): void
    {
        $operator = $this->userInUnit(Role::OPERATOR, $this->unit);
        $otherTemplate = $this->createUnitTemplate($this->otherUnit, 'Plantilla privada de otra unidad');

        $this->actingAs($operator)
            ->get(route('templates.index'))
            ->assertOk()
            ->assertSee('Nueva plantilla');

        $this->get(route('templates.create'))
            ->assertOk()
            ->assertSee($this->unit->name)
            ->assertSee('disabled aria-disabled="true"', false)
            ->assertSee('name="organizational_unit_id" value="'.$this->unit->id.'"', false)
            ->assertDontSee('Institucional · Compartida con todas las unidades');

        $this->post(route('templates.store'), [
            'name' => 'Plantilla privada del operador',
            'category' => 'institucional',
            'orientation' => 'landscape',
            'paper_format' => 'a4',
            'creation_mode' => 'blank',
            'organizational_unit_id' => $this->otherUnit->id,
            'is_global' => true,
        ])->assertRedirect();

        $template = CertificateTemplate::where('name', 'Plantilla privada del operador')->firstOrFail();
        $this->assertSame($this->unit->id, $template->organizational_unit_id);
        $this->get(route('templates.designer', $template))->assertOk();
        $this->get(route('templates.edit', $template))->assertRedirect(route('templates.designer', $template));
        $this->put(route('templates.update', $template), ['name' => 'Plantilla del operador editada'])
            ->assertRedirect(route('templates.designer', $template));

        $schema = $template->fresh()->configuration;
        $schema['primary_color'] = '#123456';
        $this->put(route('templates.designer.update', $template), [
            'name' => 'Plantilla del operador editada',
            'category' => $template->category,
            'orientation' => $template->orientation,
            'schema' => $schema,
            'create_new_version' => 1,
            'change_summary' => 'Diseño de unidad',
        ])->assertSessionHas('success');

        $template = $template->fresh();
        $this->assertSame('#123456', $template->configuration['primary_color']);
        $ownCatalog = $this->get(route('templates.index', ['search' => $template->name]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('<details class="border-t border-border pt-3">', $ownCatalog);
        $this->assertStringContainsString('Eliminar', $ownCatalog);

        $otherOperator = $this->userInUnit(Role::OPERATOR, $this->otherUnit);
        $otherUnitCatalog = $this->actingAs($otherOperator)
            ->get(route('templates.index', ['search' => $template->name]))
            ->assertOk()
            ->getContent();
        $this->assertSame(0, substr_count($otherUnitCatalog, "targetTemplateId = {$template->id};"));
        $this->get(route('templates.designer', $template))->assertForbidden();
        $this->put(route('templates.update', $template), ['name' => 'Cambio no autorizado'])
            ->assertForbidden();
        $this->delete(route('templates.destroy', $template))->assertForbidden();
        $this->get(route('templates.designer', $otherTemplate))->assertOk();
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
