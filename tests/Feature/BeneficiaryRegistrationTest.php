<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BeneficiaryRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public static function scopedRoles(): array
    {
        return [
            'jefe de carrera' => [Role::JEFE_CARRERA, 'carrera'],
            'secretaria de carrera' => [Role::SECRETARIA, 'carrera'],
            'jefe de departamento' => [Role::JEFE_CARRERA, 'departamento'],
            'secretaria de departamento' => [Role::SECRETARIA, 'departamento'],
            'operador con unidad' => [Role::OPERATOR, 'carrera'],
        ];
    }

    #[DataProvider('scopedRoles')]
    public function test_unit_registration_has_fixed_unit_and_rejects_foreign_students(string $role, string $unitType): void
    {
        [$ownUnit, $otherUnit] = $this->makeUnits($unitType);
        $user = $this->makeUser($role, $ownUnit);
        $response = $this->actingAs($user)->get(route('beneficiaries.create'))->assertOk();
        $this->assertSame([$ownUnit->id], $response->viewData('units')->modelKeys());
        $xpath = $this->formDocument($response->getContent());
        $this->assertSame(0, $xpath->query('//select[@name="primary_organizational_unit_id"]')->length);
        $this->assertSame($ownUnit->name, $xpath->query('//input[@id="primary_organizational_unit_id" and @readonly]')->item(0)?->getAttribute('value'));
        $this->assertSame($ownUnit->name, $this->formState($xpath)['unitName']);

        $this->post(route('beneficiaries.store'), $this->registrationData())->assertSessionHas('success');
        $this->assertDatabaseHas('beneficiaries', ['document_number' => '000921-A LP', 'primary_organizational_unit_id' => $ownUnit->id]);
        $this->post(route('beneficiaries.store'), [...$this->registrationData('000922 LP'), 'primary_organizational_unit_id' => $otherUnit->id])->assertForbidden();
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => '000922 LP']);
    }

    public function test_administrator_can_register_students_in_any_career_or_department(): void
    {
        [$career, $otherCareer] = $this->makeUnits();
        $department = OrganizationalUnit::create(['name' => 'Departamento de Computación', 'code' => 'DCS', 'type' => 'departamento', 'is_active' => true]);
        $response = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.create'))->assertOk();
        $this->assertEqualsCanonicalizing([$career->id, $otherCareer->id, $department->id], $response->viewData('units')->modelKeys());
        $xpath = $this->formDocument($response->getContent());
        $this->assertSame(1, $xpath->query('//select[@name="primary_organizational_unit_id" and @required]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="registration_number"]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="registration_number" and @required]')->length);
        $this->assertSame(0, $xpath->query('//select[contains(@name, "registration")]')->length);
        $this->assertSame(0, $xpath->query('//*[contains(text(), "+ Agregar RU de otra unidad")]')->length);
        foreach ([$otherCareer, $department] as $unit) {
            $document = '90000'.$unit->id;
            $this->post(route('beneficiaries.store'), [...$this->registrationData($document), 'primary_organizational_unit_id' => $unit->id])->assertSessionHas('success');
            $this->assertDatabaseHas('beneficiaries', ['document_number' => $document, 'primary_organizational_unit_id' => $unit->id]);
        }
    }

    public function test_registration_number_and_unit_selector_share_one_form_section(): void
    {
        $this->makeUnits();
        $response = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.create'))->assertOk();
        $xpath = $this->formDocument($response->getContent());
        $section = $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " ft-form-section ")][.//h3[contains(., "Registro Universitario y unidad")]]')->item(0);

        $this->assertNotNull($section);
        $this->assertSame(1, $xpath->query('.//input[@name="registration_number"]', $section)->length);
        $this->assertSame(1, $xpath->query('.//select[@name="primary_organizational_unit_id"]', $section)->length);
        $this->assertSame(1, $xpath->query('.//span[contains(concat(" ", normalize-space(@class), " "), " ft-section-number ")]', $section)->length);
    }

    public function test_changing_unit_does_not_reset_registration_number_state(): void
    {
        $this->makeUnits();
        $response = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.create'))->assertOk();
        $xpath = $this->formDocument($response->getContent());
        $registrationInput = $xpath->query('//input[@name="registration_number"]')->item(0);
        $unitSelector = $xpath->query('//select[@name="primary_organizational_unit_id"]')->item(0);
        $root = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ft-form-page ")]')->item(0);

        $this->assertNotNull($registrationInput);
        $this->assertNotNull($unitSelector);
        $this->assertNotNull($root);
        $this->assertSame('registrationNumber', $registrationInput->getAttribute('x-model'));
        $this->assertFalse($unitSelector->hasAttribute('@change'));

        $script = <<<'JS'
let input = '';
process.stdin.on('data', chunk => input += chunk);
process.stdin.on('end', () => {
    const state = new Function('return (' + input + ')')();
    state.registrationNumber = '123456';
    state.unitId = '2';
    process.stdout.write(state.registrationNumber);
});
JS;
        $process = new Process(['node', '-e', $script], base_path(), null, $root->getAttribute('x-data'));
        $process->mustRun();

        $this->assertSame('123456', $process->getOutput());
    }

    public function test_identity_and_official_unit_are_required_for_manual_registration(): void
    {
        $this->actingAs($this->makeUser(Role::ADMIN))->post(route('beneficiaries.store'), ['document_type' => 'CI'])
            ->assertSessionHasErrors(['document_number', 'first_name', 'last_name', 'primary_organizational_unit_id' => 'Seleccione la carrera o departamento al que pertenece el beneficiario.']);
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_registration_number_is_optional_when_creating_a_beneficiary(): void
    {
        [$unit] = $this->makeUnits();
        $data = $this->registrationData();
        unset($data['registration_number']);

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), [...$data, 'primary_organizational_unit_id' => $unit->id])
            ->assertSessionHas('success');

        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 0);
    }

    public function test_registration_number_is_optional_when_editing_a_beneficiary(): void
    {
        [$unit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id]);
        $data = $this->registrationData();
        unset($data['registration_number']);

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->put(route('beneficiaries.update', $beneficiary), [...$data, 'primary_organizational_unit_id' => $unit->id])
            ->assertSessionHas('success');

        $this->assertDatabaseCount('beneficiary_registration_numbers', 0);
    }

    public function test_existing_document_without_ru_reuses_beneficiary_and_only_fills_empty_fields(): void
    {
        [$unit] = $this->makeUnits();
        $student = Beneficiary::create([
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $unit->id,
            'email' => 'original@example.com',
            'phone' => null,
        ]);
        $data = [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $unit->id,
            'first_name' => 'Nombre distinto',
            'email' => 'nuevo@example.com',
            'phone' => '70000000',
            'registration_number' => '   ',
        ];

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), $data)
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertSame('Ana', $student->first_name);
        $this->assertSame('original@example.com', $student->email);
        $this->assertSame('70000000', $student->phone);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 0);
    }

    public function test_registration_numbers_keep_leading_zeroes_and_profile_shows_their_units(): void
    {
        [$unit] = $this->makeUnits();
        $data = $this->registrationData('RU-001234');
        $data['registration_number'] = '001234';

        $response = $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), [...$data, 'primary_organizational_unit_id' => $unit->id]);

        $beneficiary = Beneficiary::where('document_number', 'RU-001234')->firstOrFail();
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $beneficiary->id,
            'organizational_unit_id' => $unit->id,
            'registration_number' => '001234',
        ]);
        $response->assertRedirect(route('beneficiaries.show', $beneficiary));
        $this->get(route('beneficiaries.show', $beneficiary))->assertOk()->assertSee('001234')->assertSee($unit->name);
    }

    public function test_editing_adds_a_registration_number_without_removing_the_existing_one(): void
    {
        [$firstUnit, $secondUnit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $firstUnit->id]);
        $existing = $beneficiary->registrationNumbers()->create([
            'organizational_unit_id' => $firstUnit->id,
            'registration_number' => '000111',
        ]);
        $data = $this->registrationData();
        $data['primary_organizational_unit_id'] = $secondUnit->id;
        $data['registration_number'] = '000222';

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->put(route('beneficiaries.update', $beneficiary), $data)
            ->assertSessionHas('success');

        $this->assertDatabaseCount('beneficiary_registration_numbers', 2);
        $this->assertDatabaseHas('beneficiary_registration_numbers', ['id' => $existing->id, 'registration_number' => '000111']);
        $this->assertDatabaseHas('beneficiary_registration_numbers', ['beneficiary_id' => $beneficiary->id, 'organizational_unit_id' => $secondUnit->id, 'registration_number' => '000222']);
    }

    public function test_super_admin_can_correct_existing_ru_and_move_it_to_another_unit(): void
    {
        [$sourceUnit, $targetUnit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $sourceUnit->id]);
        $registrationNumber = $beneficiary->registrationNumbers()->create([
            'organizational_unit_id' => $sourceUnit->id,
            'registration_number' => '000111',
        ]);

        $this->actingAs($this->makeUser(Role::ADMIN))->put(route('beneficiaries.update', $beneficiary), [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $targetUnit->id,
            'registration_number_id' => $registrationNumber->id,
            'registration_number' => '000222',
        ])->assertSessionHas('success');

        $this->assertDatabaseCount('beneficiary_registration_numbers', 1);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'id' => $registrationNumber->id,
            'organizational_unit_id' => $targetUnit->id,
            'registration_number' => '000222',
        ]);
    }

    public function test_super_admin_cannot_change_ru_to_one_owned_by_another_beneficiary(): void
    {
        [$unit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData('doc-edit'), 'primary_organizational_unit_id' => $unit->id]);
        $ru = $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $unit->id, 'registration_number' => 'RU-ORIGINAL']);
        $owner = Beneficiary::create([...$this->registrationData('doc-owner'), 'primary_organizational_unit_id' => $unit->id]);
        $owner->registrationNumbers()->create(['organizational_unit_id' => $unit->id, 'registration_number' => 'RU-OCUPADO']);

        $this->actingAs($this->makeUser(Role::ADMIN))->put(route('beneficiaries.update', $beneficiary), [
            ...$this->registrationData('doc-edit'),
            'primary_organizational_unit_id' => $unit->id,
            'registration_number_id' => $ru->id,
            'registration_number' => 'RU-OCUPADO',
        ])->assertSessionHasErrors('registration_number');

        $this->assertSame('Este RU ya está registrado y no se puede asignar nuevamente.', session('errors')->first('registration_number'));

        $this->assertDatabaseHas('beneficiary_registration_numbers', ['id' => $ru->id, 'registration_number' => 'RU-ORIGINAL']);
    }

    public function test_super_admin_cannot_move_ru_to_unit_already_assigned_to_another_ru_of_same_beneficiary(): void
    {
        [$sourceUnit, $targetUnit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $sourceUnit->id]);
        $ruToMove = $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $sourceUnit->id, 'registration_number' => 'RU-MOVER']);
        $existingTargetRu = $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $targetUnit->id, 'registration_number' => 'RU-DESTINO']);

        $this->actingAs($this->makeUser(Role::ADMIN))->put(route('beneficiaries.update', $beneficiary), [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $targetUnit->id,
            'registration_number_id' => $ruToMove->id,
            'registration_number' => 'RU-MOVER',
        ])->assertSessionHasErrors(['registration_number' => 'Este beneficiario ya tiene un RU registrado en la unidad seleccionada.']);

        $this->assertDatabaseHas('beneficiary_registration_numbers', ['id' => $ruToMove->id, 'organizational_unit_id' => $sourceUnit->id]);
        $this->assertDatabaseHas('beneficiary_registration_numbers', ['id' => $existingTargetRu->id, 'organizational_unit_id' => $targetUnit->id]);
    }

    public function test_super_admin_can_edit_personal_details_without_creating_duplicate_ru(): void
    {
        [$unit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id]);
        $ru = $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $unit->id, 'registration_number' => '000123']);

        $this->actingAs($this->makeUser(Role::ADMIN))->put(route('beneficiaries.update', $beneficiary), [
            ...$this->registrationData(),
            'first_name' => 'Nombre editado',
            'primary_organizational_unit_id' => $unit->id,
            'registration_number_id' => $ru->id,
            'registration_number' => '000123',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('beneficiaries', ['id' => $beneficiary->id, 'first_name' => 'Nombre editado']);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 1);
        $this->assertDatabaseHas('beneficiary_registration_numbers', ['id' => $ru->id, 'registration_number' => '000123']);
    }

    public function test_unit_user_can_reuse_existing_document_to_add_ru_to_own_unit_only(): void
    {
        [$ownUnit, $otherUnit] = $this->makeUnits();
        $student = Beneficiary::create([
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $otherUnit->id,
            'email' => 'original@example.com',
        ]);
        $student->registrationNumbers()->create(['organizational_unit_id' => $otherUnit->id, 'registration_number' => 'RU-PRIVADO']);
        $user = $this->makeUser(Role::SECRETARIA, $ownUnit);

        $this->actingAs($user)->post(route('beneficiaries.store'), [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $ownUnit->id,
            'first_name' => 'Nombre alterado',
            'email' => 'otro@example.com',
            'registration_number' => '000777',
        ])->assertRedirect(route('beneficiaries.show', $student));

        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertDatabaseHas('beneficiaries', ['id' => $student->id, 'first_name' => 'Ana', 'email' => 'original@example.com']);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $student->id,
            'organizational_unit_id' => $ownUnit->id,
            'registration_number' => '000777',
        ]);
        $this->get(route('beneficiaries.show', $student))->assertOk()->assertSee('000777')->assertDontSee('RU-PRIVADO')->assertDontSee('Editar Beneficiario');
        $listing = $this->get(route('beneficiaries.index'))->assertOk();
        $this->assertTrue($listing->viewData('beneficiaries')->contains('id', $student->id));
        $this->assertFalse($listing->viewData('beneficiaries')->firstWhere('id', $student->id)->registrationNumbers->contains('registration_number', 'RU-PRIVADO'));
        $this->assertStringNotContainsString(route('beneficiaries.edit', $student), $listing->getContent());
        $foreignRuSearch = $this->get(route('beneficiaries.index', ['search' => 'RU-PRIVADO']))->assertOk();
        $this->assertFalse($foreignRuSearch->viewData('beneficiaries')->contains('id', $student->id));
    }

    public function test_unit_user_sees_own_unit_in_list_and_profile_instead_of_beneficiary_primary_unit(): void
    {
        $geodesia = OrganizationalUnit::create(['name' => 'Geodesia', 'code' => 'GEO', 'type' => 'carrera', 'is_active' => true]);
        $automotive = OrganizationalUnit::create(['name' => 'Mecánica Automotriz', 'code' => 'ATM', 'type' => 'carrera', 'is_active' => true]);
        $beneficiary = Beneficiary::create([
            ...$this->registrationData('caso-909090'),
            'first_name' => 'Estudiante',
            'last_name' => 'Prueba RU',
            'primary_organizational_unit_id' => $geodesia->id,
        ]);
        $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $automotive->id, 'registration_number' => '909090']);
        $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $geodesia->id, 'registration_number' => '818181']);
        $user = $this->makeUser(Role::SECRETARIA, $automotive);

        $listing = $this->actingAs($user)->get(route('beneficiaries.index'))->assertOk();
        $this->assertSame(1, $listing->viewData('beneficiaries')->total());
        $listing->assertSee('Mecánica Automotriz')->assertDontSee('Geodesia');

        $this->get(route('beneficiaries.show', $beneficiary))
            ->assertOk()
            ->assertSee('Mecánica Automotriz')
            ->assertSee('909090')
            ->assertDontSee('Geodesia')
            ->assertDontSee('818181');

        $adminListing = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.index'))->assertOk();
        $adminBeneficiary = $adminListing->viewData('beneficiaries')->firstWhere('id', $beneficiary->id);
        $this->assertSame('Geodesia', $adminBeneficiary->primaryOrganizationalUnit->name);
    }

    public function test_unit_listing_search_and_pagination_only_include_beneficiaries_with_its_ru(): void
    {
        [$unit, $otherUnit] = $this->makeUnits();
        $unitBeneficiaries = [];
        for ($index = 1; $index <= 16; $index++) {
            $beneficiary = Beneficiary::create([
                ...$this->registrationData("atm-{$index}"),
                'first_name' => 'Estudiante',
                'last_name' => 'Automotriz',
                'primary_organizational_unit_id' => $otherUnit->id,
            ]);
            $beneficiary->registrationNumbers()->create([
                'organizational_unit_id' => $unit->id,
                'registration_number' => "ATM-{$index}",
            ]);
            $unitBeneficiaries[] = $beneficiary;
        }

        $unlinkedBeneficiary = Beneficiary::create([
            ...$this->registrationData('sin-ru'),
            'first_name' => 'Estudiante',
            'last_name' => 'Automotriz',
            'primary_organizational_unit_id' => $unit->id,
        ]);

        $response = $this->actingAs($this->makeUser(Role::SECRETARIA, $unit))
            ->get(route('beneficiaries.index', ['search' => 'Automotriz']))
            ->assertOk();
        $this->assertSame(16, $response->viewData('beneficiaries')->total());
        $this->assertCount(15, $response->viewData('beneficiaries')->items());
        $this->assertFalse($response->viewData('beneficiaries')->contains('id', $unlinkedBeneficiary->id));

        $secondPage = $this->get(route('beneficiaries.index', ['search' => 'Automotriz', 'page' => 2]))->assertOk();
        $this->assertSame(16, $secondPage->viewData('beneficiaries')->total());
        $this->assertCount(1, $secondPage->viewData('beneficiaries')->items());
        $this->assertTrue(collect($unitBeneficiaries)->contains('id', $secondPage->viewData('beneficiaries')->first()->id));
    }

    public function test_registration_number_and_beneficiary_unit_pair_must_be_unique(): void
    {
        [$firstUnit, $secondUnit] = $this->makeUnits();
        $firstBeneficiary = Beneficiary::create([...$this->registrationData('doc-one'), 'primary_organizational_unit_id' => $firstUnit->id]);
        $firstBeneficiary->registrationNumbers()->create(['organizational_unit_id' => $firstUnit->id, 'registration_number' => 'RU-UNICO']);
        $secondBeneficiary = Beneficiary::create([...$this->registrationData('doc-two'), 'primary_organizational_unit_id' => $firstUnit->id]);
        $secondExistingNumber = $secondBeneficiary->registrationNumbers()->create(['organizational_unit_id' => $firstUnit->id, 'registration_number' => 'RU-DOS']);
        $user = $this->makeUser(Role::ADMIN);

        $this->actingAs($user)->post(route('beneficiaries.store'), [
            ...$this->registrationData('doc-three'),
            'primary_organizational_unit_id' => $firstUnit->id,
            'registration_number' => 'RU-UNICO',
        ])->assertSessionHasErrors('registration_number');

        $this->put(route('beneficiaries.update', $secondBeneficiary), [
            ...$this->registrationData('doc-two'),
            'primary_organizational_unit_id' => $firstUnit->id,
            'registration_number' => 'RU-NUEVO',
        ])->assertSessionHasErrors('registration_number');

        $this->assertDatabaseCount('beneficiaries', 2);
    }

    public function test_beneficiary_search_matches_registration_number(): void
    {
        [$unit] = $this->makeUnits();
        $beneficiary = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id]);
        $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $unit->id, 'registration_number' => 'RU-BUSCABLE-009']);

        $response = $this->actingAs($this->makeUser(Role::ADMIN))
            ->get(route('beneficiaries.index', ['search' => 'BUSCABLE-009']))
            ->assertOk();

        $this->assertTrue($response->viewData('beneficiaries')->contains('id', $beneficiary->id));
    }

    public function test_super_admin_unit_filter_matches_primary_or_ru_unit_without_duplicate_beneficiaries(): void
    {
        [$selectedUnit, $otherUnit] = $this->makeUnits();
        $primaryMatch = Beneficiary::create([
            ...$this->registrationData('filter-primary'),
            'primary_organizational_unit_id' => $selectedUnit->id,
        ]);
        $primaryMatch->registrationNumbers()->create([
            'organizational_unit_id' => $otherUnit->id,
            'registration_number' => 'RU-OTHER-PRIMARY',
        ]);

        $ruMatch = Beneficiary::create([
            ...$this->registrationData('filter-ru'),
            'primary_organizational_unit_id' => $otherUnit->id,
        ]);
        $ruMatch->registrationNumbers()->create([
            'organizational_unit_id' => $selectedUnit->id,
            'registration_number' => 'RU-SELECTED-UNIT',
        ]);

        $noMatch = Beneficiary::create([
            ...$this->registrationData('filter-none'),
            'primary_organizational_unit_id' => $otherUnit->id,
        ]);
        $noMatch->registrationNumbers()->create([
            'organizational_unit_id' => $otherUnit->id,
            'registration_number' => 'RU-NOT-SELECTED',
        ]);

        $response = $this->actingAs($this->makeUser(Role::ADMIN))
            ->get(route('beneficiaries.index', ['unit_id' => $selectedUnit->id]))
            ->assertOk();
        $beneficiaries = $response->viewData('beneficiaries');

        $this->assertSame(2, $beneficiaries->total());
        $this->assertEqualsCanonicalizing(
            [$primaryMatch->id, $ruMatch->id],
            $beneficiaries->getCollection()->modelKeys()
        );
        $this->assertFalse($beneficiaries->contains('id', $noMatch->id));
    }

    public function test_super_admin_listing_shows_codes_for_primary_and_all_ru_units(): void
    {
        $primaryUnit = OrganizationalUnit::create(['name' => 'Topografía', 'code' => 'TOP', 'type' => 'carrera', 'is_active' => true]);
        $firstRuUnit = OrganizationalUnit::create(['name' => 'Mecánica Automotriz', 'code' => 'ATM', 'type' => 'carrera', 'is_active' => true]);
        $secondRuUnit = OrganizationalUnit::create(['name' => 'Electromecánica', 'code' => 'ELT', 'type' => 'carrera', 'is_active' => true]);
        $beneficiary = Beneficiary::create([
            ...$this->registrationData('filter-codes'),
            'primary_organizational_unit_id' => $primaryUnit->id,
        ]);
        $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $firstRuUnit->id, 'registration_number' => 'RU-ATM']);
        $beneficiary->registrationNumbers()->create(['organizational_unit_id' => $secondRuUnit->id, 'registration_number' => 'RU-ELT']);

        $response = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.index'))->assertOk();
        $xpath = $this->formDocument($response->getContent());
        $row = $xpath->query('//tr[.//a[@href="'.route('beneficiaries.show', $beneficiary).'"]]')->item(0);

        $this->assertNotNull($row);
        $this->assertStringContainsString('[TOP]', $row->textContent);
        $this->assertStringContainsString('[ATM]', $row->textContent);
        $this->assertStringContainsString('[ELT]', $row->textContent);
        $unitCell = $xpath->query('./td[5]', $row)->item(0);
        $this->assertNotNull($unitCell);
        $unitCodes = array_map(
            fn (\DOMElement $unitCode): string => trim($unitCode->textContent),
            iterator_to_array($unitCell->getElementsByTagName('span'))
        );
        $this->assertSame(['[TOP]', '[ATM]', '[ELT]'], $unitCodes);
        $this->assertStringNotContainsString('Topografía', $unitCell->textContent);
        $this->assertSame('Todas las unidades', $xpath->query('//select[@name="unit_id"]/option[1]')->item(0)?->textContent);
    }

    public function test_unit_scoped_user_cannot_add_a_registration_number_for_another_unit(): void
    {
        [$ownUnit, $otherUnit] = $this->makeUnits();
        $user = $this->makeUser(Role::SECRETARIA, $ownUnit);

        $this->actingAs($user)->post(route('beneficiaries.store'), [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $otherUnit->id,
            'registration_number' => 'RU-FOREIGN',
        ])->assertForbidden();

        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_unit_users_cannot_edit_beneficiaries_even_in_their_own_unit(): void
    {
        [$ownUnit, $otherUnit] = $this->makeUnits();
        $student = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $ownUnit->id]);
        $user = $this->makeUser(Role::SECRETARIA, $ownUnit);
        $studentName = $student->first_name;
        $this->actingAs($user)->get(route('beneficiaries.edit', $student))->assertForbidden();
        $this->put(route('beneficiaries.update', $student), [...$this->registrationData(), 'primary_organizational_unit_id' => $otherUnit->id])->assertForbidden();
        $this->put(route('beneficiaries.update', $student), [...$this->registrationData(), 'first_name' => 'Nombre corregido', 'primary_organizational_unit_id' => $ownUnit->id])->assertForbidden();
        $this->assertDatabaseHas('beneficiaries', ['id' => $student->id, 'first_name' => $studentName]);
    }

    public function test_existing_document_reuses_its_beneficiary_without_overwriting_populated_data(): void
    {
        [$ownUnit, $otherUnit] = $this->makeUnits();
        $student = Beneficiary::create([
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $ownUnit->id,
            'email' => 'original@example.com',
        ]);
        $data = [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $otherUnit->id,
            'first_name' => 'Nombre enviado',
            'last_name' => 'Apellido enviado',
            'email' => 'nuevo@example.com',
            'phone' => '70000000',
            'registration_number' => 'RU-OTRA-CARRERA',
        ];

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), $data)
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertSame('Ana', $student->first_name);
        $this->assertSame('Quispe Mamani', $student->last_name);
        $this->assertSame('original@example.com', $student->email);
        $this->assertSame('70000000', $student->phone);
        $this->assertSame($ownUnit->id, $student->primary_organizational_unit_id);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $student->id,
            'organizational_unit_id' => $otherUnit->id,
            'registration_number' => 'RU-OTRA-CARRERA',
        ]);
    }

    public function test_existing_document_cannot_add_another_ru_to_a_unit_that_already_has_one(): void
    {
        [$unit] = $this->makeUnits();
        $student = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id]);
        $student->registrationNumbers()->create(['organizational_unit_id' => $unit->id, 'registration_number' => 'RU-ANTERIOR']);
        $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), [
                ...$this->registrationData(),
                'primary_organizational_unit_id' => $unit->id,
                'registration_number' => 'RU-ANTERIOR',
            ])
            ->assertSessionHasErrors('registration_number');

        $data = [
            ...$this->registrationData(),
            'primary_organizational_unit_id' => $unit->id,
            'registration_number' => 'RU-NUEVO',
        ];

        $this->post(route('beneficiaries.store'), $data)
            ->assertSessionHasErrors('registration_number');

        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 1);
    }

    public function test_ru_owned_by_another_beneficiary_is_rejected(): void
    {
        [$firstUnit, $secondUnit] = $this->makeUnits();
        $owner = Beneficiary::create([...$this->registrationData('doc-owner'), 'primary_organizational_unit_id' => $firstUnit->id]);
        $owner->registrationNumbers()->create(['organizational_unit_id' => $firstUnit->id, 'registration_number' => 'RU-PROTEGIDO']);
        $data = [
            ...$this->registrationData('doc-attempt'),
            'primary_organizational_unit_id' => $secondUnit->id,
            'registration_number' => 'RU-PROTEGIDO',
        ];

        $this->actingAs($this->makeUser(Role::ADMIN))
            ->post(route('beneficiaries.store'), $data)
            ->assertSessionHasErrors('registration_number');

        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 1);
    }

    public function test_editing_preserves_an_existing_inactive_unit(): void
    {
        [$unit] = $this->makeUnits();
        $student = Beneficiary::create([...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id]);
        $unit->update(['is_active' => false]);
        $response = $this->actingAs($this->makeUser(Role::ADMIN))->get(route('beneficiaries.edit', $student))->assertOk();
        $this->assertTrue($response->viewData('units')->contains('id', $unit->id));
        $this->assertSame($unit->name, $this->formState($this->formDocument($response->getContent()))['unitName']);
        $this->put(route('beneficiaries.update', $student), [...$this->registrationData(), 'primary_organizational_unit_id' => $unit->id])->assertSessionHas('success');
        $this->assertSame($unit->id, $student->fresh()->primary_organizational_unit_id);
    }

    public function test_validation_restores_identity_unit_and_opens_optional_fields_with_errors(): void
    {
        [$unit] = $this->makeUnits();
        $name = "Ana D'Ávila";
        $this->actingAs($this->makeUser(Role::ADMIN))->from(route('beneficiaries.create'))
            ->post(route('beneficiaries.store'), [...$this->registrationData(), 'first_name' => $name, 'primary_organizational_unit_id' => $unit->id, 'registration_number' => 'RU-VALOR-CONSERVADO', 'email' => 'correo-invalido'])->assertSessionHasErrors('email');
        $response = $this->withCookie(config('session.cookie'), session()->getId())->get(route('beneficiaries.create'))->assertOk();
        $state = $this->formState($this->formDocument($response->getContent()));
        $this->assertSame($name.' Quispe Mamani', $state['fullName']);
        $this->assertSame('000921-A LP', $state['documentNumber']);
        $this->assertSame($unit->name, $state['unitName']);
        $this->assertTrue($state['detailsOpen']);
        $this->assertSame('RU-VALOR-CONSERVADO', $this->formDocument($response->getContent())->query('//input[@name="registration_number"]')->item(0)?->getAttribute('value'));
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_accounts_without_assigned_unit_cannot_register_and_guests_must_sign_in(): void
    {
        $this->get(route('beneficiaries.create'))->assertRedirect(route('login'));
        $role = Role::firstOrCreate(['name' => Role::JEFE_CARRERA], ['display_name' => Role::JEFE_CARRERA]);
        $user = User::factory()->make([
            'role_id' => $role->id,
            'organizational_unit_id' => null,
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('beneficiaries.create'))->assertForbidden();
        $this->post(route('beneficiaries.store'), $this->registrationData())->assertForbidden();
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    /** @return array{OrganizationalUnit, OrganizationalUnit} */
    private function makeUnits(string $type = 'carrera'): array
    {
        return [
            OrganizationalUnit::create(['name' => $type === 'carrera' ? 'Química Industrial' : 'Departamento de Ciencias Básicas', 'code' => $type === 'carrera' ? 'QUI' : 'DCB', 'type' => $type, 'is_active' => true]),
            OrganizationalUnit::create(['name' => 'Mecánica Industrial', 'code' => 'MEC', 'type' => 'carrera', 'is_active' => true]),
        ];
    }

    private function makeUser(string $name, ?OrganizationalUnit $unit = null): User
    {
        $role = Role::firstOrCreate(['name' => $name], ['display_name' => $name]);

        return User::factory()->create(['role_id' => $role->id, 'organizational_unit_id' => $unit?->id, 'is_active' => true]);
    }

    /** @return array{document_type: string, document_number: string, first_name: string, last_name: string, registration_number: string} */
    private function registrationData(string $document = '000921-A LP'): array
    {
        $unitId = auth()->user()?->organizational_unit_id ?? OrganizationalUnit::query()->value('id');

        return [
            'document_type' => 'CI',
            'document_number' => $document,
            'first_name' => 'Ana',
            'last_name' => 'Quispe Mamani',
            'registration_number' => 'RU-'.$document,
            'primary_organizational_unit_id' => $unitId,
        ];
    }

    private function formDocument(string $html): \DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($document);
    }

    /** @return array{fullName: string, documentNumber: string, unitName: string, detailsOpen: bool} */
    private function formState(\DOMXPath $xpath): array
    {
        $root = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ft-form-page ")]')->item(0);
        $this->assertNotNull($root);
        $script = <<<'JS'
let input = '';
process.stdin.on('data', chunk => input += chunk);
process.stdin.on('end', () => {
    const state = new Function('return (' + input + ')')();
    process.stdout.write(JSON.stringify({fullName: state.fullName, documentNumber: state.documentNumber, unitName: state.unitName, detailsOpen: state.detailsOpen}));
});
JS;
        $process = new Process(['node', '-e', $script], base_path(), null, $root->getAttribute('x-data'));
        $process->mustRun();

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
}
