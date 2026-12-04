<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserOrganizationalUnitValidationTest extends TestCase
{
    use RefreshDatabase;

    public static function unitScopedRoles(): array
    {
        return [
            'operator' => [Role::OPERATOR],
            'secretary' => [Role::SECRETARIA],
            'career head' => [Role::JEFE_CARRERA],
        ];
    }

    #[DataProvider('unitScopedRoles')]
    public function test_store_and_update_require_a_unit_for_non_admin_roles(string $roleName): void
    {
        $adminRole = Role::create(['name' => Role::ADMIN, 'display_name' => 'Administrador']);
        $role = Role::create(['name' => $roleName, 'display_name' => $roleName]);
        $unit = $this->createUnit('ACT', true);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'organizational_unit_id' => null]);
        $target = User::factory()->create(['role_id' => $role->id, 'organizational_unit_id' => $unit->id]);

        $this->actingAs($admin)->postJson(route('users.store'), [
            'name' => 'Usuario nuevo',
            'email' => 'nuevo@example.test',
            'role_id' => $role->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('organizational_unit_id');

        $this->actingAs($admin)->putJson(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role_id' => $role->id,
            'organizational_unit_id' => null,
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('organizational_unit_id');

        $this->assertSame($unit->id, $target->fresh()->organizational_unit_id);
    }

    public function test_store_and_update_reject_inactive_organizational_units(): void
    {
        $adminRole = Role::create(['name' => Role::ADMIN, 'display_name' => 'Administrador']);
        $operatorRole = Role::create(['name' => Role::OPERATOR, 'display_name' => 'Operador']);
        $activeUnit = $this->createUnit('ACT', true);
        $inactiveUnit = $this->createUnit('INACT', false);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'organizational_unit_id' => null]);
        $target = User::factory()->create(['role_id' => $operatorRole->id, 'organizational_unit_id' => $activeUnit->id]);

        $this->actingAs($admin)->postJson(route('users.store'), [
            'name' => 'Usuario nuevo',
            'email' => 'nuevo@example.test',
            'role_id' => $operatorRole->id,
            'organizational_unit_id' => $inactiveUnit->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('organizational_unit_id');

        $this->actingAs($admin)->putJson(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role_id' => $operatorRole->id,
            'organizational_unit_id' => $inactiveUnit->id,
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('organizational_unit_id');

        $this->assertSame($activeUnit->id, $target->fresh()->organizational_unit_id);
    }

    public function test_admin_can_be_created_without_an_organizational_unit(): void
    {
        $adminRole = Role::create(['name' => Role::ADMIN, 'display_name' => 'Administrador']);
        $actor = User::factory()->create(['role_id' => $adminRole->id, 'organizational_unit_id' => null]);

        $this->actingAs($actor)->postJson(route('users.store'), [
            'name' => 'Administrador nuevo',
            'email' => 'admin-nuevo@example.test',
            'role_id' => $adminRole->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_active' => true,
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'admin-nuevo@example.test',
            'role_id' => $adminRole->id,
            'organizational_unit_id' => null,
        ]);
    }

    public function test_model_rejects_non_admin_without_an_organizational_unit(): void
    {
        $operatorRole = Role::create(['name' => Role::OPERATOR, 'display_name' => 'Operador']);

        $this->expectException(ValidationException::class);

        User::factory()->create(['role_id' => $operatorRole->id, 'organizational_unit_id' => null]);
    }

    private function createUnit(string $code, bool $isActive): OrganizationalUnit
    {
        return OrganizationalUnit::create([
            'name' => $code,
            'code' => $code,
            'type' => 'carrera',
            'is_active' => $isActive,
        ]);
    }
}
