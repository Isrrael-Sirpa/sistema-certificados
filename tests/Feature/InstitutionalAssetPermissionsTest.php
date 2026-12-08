<?php

namespace Tests\Feature;

use App\Models\CertificateTemplate;
use App\Models\InstitutionalAsset;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\AssetManagerService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionalAssetPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected OrganizationalUnit $aeronautica;

    protected OrganizationalUnit $mecanica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->adminUser = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->aeronautica = OrganizationalUnit::where('code', 'AER')->firstOrFail();
        $this->mecanica = OrganizationalUnit::where('code', 'ETM')->firstOrFail();
    }

    public function test_uploads_are_shared_with_the_same_unit_across_roles_and_hidden_from_other_units(): void
    {
        Storage::fake('public');
        $director = $this->userInUnit(Role::JEFE_CARRERA, $this->aeronautica);
        $secretary = $this->userInUnit(Role::SECRETARIA, $this->aeronautica);
        $otherUnitSecretary = $this->userInUnit(Role::SECRETARIA, $this->mecanica);
        $asset = $this->createUnitAsset($director, $this->aeronautica, 'Recurso de Aeronáutica');
        $sameUnitTemplate = $this->createUnitTemplate($this->aeronautica);
        $otherUnitTemplate = $this->createUnitTemplate($this->mecanica);

        $sameUnitLibrary = $this->actingAs($secretary)->get(route('assets.index'));
        $sameUnitLibrary->assertOk()->assertSee($asset->name);
        $sameUnitLibrary->assertDontSee('action="'.route('assets.destroy', $asset).'"', false);
        $this->get(route('assets.file', $asset))->assertOk();
        $sameUnitDesigner = $this->get(route('templates.designer', $sameUnitTemplate));
        $sameUnitDesigner->assertOk();
        $this->assertTrue($sameUnitDesigner->viewData('allAssets')->contains('id', $asset->id));

        $otherUnitLibrary = $this->actingAs($otherUnitSecretary)->get(route('assets.index'));
        $otherUnitLibrary->assertOk()->assertDontSee($asset->name);
        $this->get(route('assets.file', $asset))->assertNotFound();
        $otherUnitDesigner = $this->get(route('templates.designer', $otherUnitTemplate));
        $otherUnitDesigner->assertOk();
        $this->assertFalse($otherUnitDesigner->viewData('allAssets')->contains('id', $asset->id));
    }

    public function test_any_authenticated_role_can_upload_and_new_resources_keep_the_uploaders_unit(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $operator = $this->userInUnit(Role::OPERATOR, $this->aeronautica);

        $this->actingAs($operator)->post(route('assets.store'), [
            'name' => 'Sello de Operaciones',
            'type' => InstitutionalAsset::TYPE_STAMP,
            'is_mandatory' => true,
            'file' => UploadedFile::fake()->image('sello.png'),
        ])->assertRedirect();

        $asset = InstitutionalAsset::where('name', 'Sello de Operaciones')->firstOrFail();
        $this->assertSame($operator->id, $asset->created_by_user_id);
        $this->assertSame($this->aeronautica->id, $asset->organizational_unit_id);
        $this->assertFalse($asset->is_global);
        $this->assertFalse($asset->is_mandatory);
        Storage::disk('local')->assertExists($asset->file_path);
        Storage::disk('public')->assertMissing($asset->file_path);
        $this->assertSame('local', $asset->storageDisk());
        $dataUri = app(AssetManagerService::class)->getAssetBase64($asset->id);
        $this->assertStringStartsWith('data:image/png;base64,', $dataUri);
        $this->assertSame($dataUri, app(AssetManagerService::class)->getAssetBase64($asset->file_path));
        $this->get(route('assets.file', $asset))->assertOk()->assertHeader('content-type', 'image/png');
        $this->get(route('assets.index'))->assertOk()->assertSee($asset->name);

        $template = CertificateTemplate::firstOrFail();
        $template->organizational_unit_id = $this->aeronautica->id;
        $template->save();

        $designer = $this->get(route('templates.designer', $template));
        $designer->assertOk();
        $this->assertTrue($designer->viewData('allAssets')->contains('id', $asset->id));

        $templateConfiguration = $template->configuration;
        $this->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $templateConfiguration['page']['paper_format'] ?? 'a4',
            'schema_json' => json_encode($templateConfiguration),
        ])->assertSessionHas('success');

        $this->get(route('templates.designer', CertificateTemplate::whereNull('organizational_unit_id')->firstOrFail()))
            ->assertForbidden();
        $this->get(route('templates.create'))->assertOk();

        $otherUnitSecretary = $this->userInUnit(Role::SECRETARIA, $this->mecanica);
        $this->actingAs($otherUnitSecretary)->get(route('assets.file', $asset))->assertNotFound();
        $this->assertNull(app(AssetManagerService::class)->getAssetBase64($asset->id));
        $this->assertNull(app(AssetManagerService::class)->getAssetBase64($asset->file_path));
        $this->actingAsGuest()->get(route('assets.file', $asset))->assertRedirect(route('login'));
        $this->actingAs($operator)->delete(route('assets.destroy', $asset))->assertRedirect();
        Storage::disk('local')->assertMissing($asset->file_path);
        $this->assertDatabaseMissing('institutional_assets', ['id' => $asset->id]);
    }

    public function test_unit_asset_deletion_remains_restricted_while_superadmin_can_delete_across_units(): void
    {
        Storage::fake('public');
        $director = $this->userInUnit(Role::JEFE_CARRERA, $this->aeronautica);
        $secretary = $this->userInUnit(Role::SECRETARIA, $this->aeronautica);
        $unitAsset = $this->createUnitAsset($director, $this->aeronautica, 'Marco compartido');
        $otherUnitSecretary = $this->userInUnit(Role::SECRETARIA, $this->mecanica);

        $this->actingAs($secretary)->get(route('assets.index'))
            ->assertOk()
            ->assertDontSee('action="'.route('assets.destroy', $unitAsset).'"', false);
        $this->delete(route('assets.destroy', $unitAsset))->assertForbidden();
        $this->actingAs($otherUnitSecretary)->delete(route('assets.destroy', $unitAsset))->assertNotFound();

        $mandatoryAsset = $this->createUnitAsset($director, $this->aeronautica, 'Recurso obligatorio de unidad');
        $mandatoryAsset->is_mandatory = true;
        $mandatoryAsset->save();
        $this->actingAs($director)->delete(route('assets.destroy', $mandatoryAsset))
            ->assertRedirect()
            ->assertSessionHas('error');
        Storage::disk('public')->assertExists($mandatoryAsset->file_path);
        $this->assertModelExists($mandatoryAsset);

        $this->actingAs($director)->delete(route('assets.destroy', $unitAsset))->assertRedirect();
        $this->assertDatabaseMissing('institutional_assets', ['id' => $unitAsset->id]);

        $crossUnitAsset = $this->createUnitAsset($director, $this->aeronautica, 'Recurso de unidad para Super Admin');
        $this->actingAs($this->adminUser)->get(route('assets.index'))
            ->assertOk()
            ->assertSee('action="'.route('assets.destroy', $crossUnitAsset).'"', false);
        Storage::disk('public')->assertExists($crossUnitAsset->file_path);

        $this->delete(route('assets.destroy', $crossUnitAsset))
            ->assertRedirect()
            ->assertSessionHas('success');
        Storage::disk('public')->assertMissing($crossUnitAsset->file_path);
        $this->assertDatabaseMissing('institutional_assets', ['id' => $crossUnitAsset->id]);

        $this->actingAs($this->adminUser)->post(route('assets.store'), [
            'name' => 'Marco global UMSA',
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file' => UploadedFile::fake()->image('marco-global.png'),
        ])->assertRedirect();
        $globalAsset = InstitutionalAsset::where('name', 'Marco global UMSA')->firstOrFail();
        $this->assertSame($this->adminUser->id, $globalAsset->created_by_user_id);
        $this->assertNull($globalAsset->organizational_unit_id);
        $this->assertTrue($globalAsset->is_global);
        $otherUnitSecretary = $this->userInUnit(Role::SECRETARIA, $this->mecanica);
        $this->actingAs($secretary)->get(route('assets.index'))->assertOk()->assertSee($globalAsset->name);
        $this->actingAs($otherUnitSecretary)->get(route('assets.index'))->assertOk()->assertSee($globalAsset->name);
        $this->delete(route('assets.destroy', $globalAsset))->assertForbidden();
        $this->actingAs($this->adminUser)->delete(route('assets.destroy', $globalAsset))->assertRedirect();
        $this->assertDatabaseMissing('institutional_assets', ['id' => $globalAsset->id]);
    }

    public function test_failed_asset_registration_removes_the_uploaded_private_file(): void
    {
        Storage::fake('local');
        $this->expectException(QueryException::class);

        try {
            app(AssetManagerService::class)->storeAsset(
                UploadedFile::fake()->image('sello.png'),
                ['name' => 'Registro fallido', 'type' => null],
                $this->adminUser,
            );
        } finally {
            $this->assertSame([], Storage::disk('local')->allFiles());
            $this->assertDatabaseMissing('institutional_assets', ['name' => 'Registro fallido']);
        }
    }

    public function test_existing_unowned_resources_remain_global_and_cannot_be_deleted_by_unit_users(): void
    {
        $secretary = $this->userInUnit(Role::SECRETARIA, $this->aeronautica);
        $legacyAsset = InstitutionalAsset::create([
            'name' => 'Recurso oficial heredado',
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file_path' => 'assets/institutional/legacy-official.png',
            'mime_type' => 'image/png',
        ])->refresh();

        $this->assertTrue($legacyAsset->is_global);
        $this->actingAs($secretary)->get(route('assets.index'))->assertOk()->assertSee($legacyAsset->name);
        $this->delete(route('assets.destroy', $legacyAsset))->assertForbidden();
    }

    private function userInUnit(string $roleName, OrganizationalUnit $unit): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'organizational_unit_id' => $unit->id,
        ]);
    }

    private function createUnitTemplate(OrganizationalUnit $unit): CertificateTemplate
    {
        return CertificateTemplate::create([
            'name' => 'Plantilla privada '.$unit->code,
            'slug' => 'plantilla-privada-'.$unit->code,
            'category' => 'institucional',
            'orientation' => 'landscape',
            'organizational_unit_id' => $unit->id,
            'configuration' => ['elements' => []],
            'current_version' => 1,
            'is_active' => true,
        ]);
    }

    private function createUnitAsset(User $owner, ?OrganizationalUnit $unit, string $name, bool $isGlobal = false): InstitutionalAsset
    {
        $path = 'assets/institutional/'.str($name)->slug().'.png';
        Storage::disk('public')->put($path, 'asset-content');

        return InstitutionalAsset::create([
            'name' => $name,
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file_path' => $path,
            'mime_type' => 'image/png',
            'created_by_user_id' => $owner->id,
            'organizational_unit_id' => $unit?->id,
            'is_global' => $isGlobal,
            'is_active' => true,
        ]);
    }
}
