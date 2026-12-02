<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BeneficiaryBulkImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('is_active', true)->first();
    }

    public function test_can_download_official_template_file(): void
    {
        $response = $this->actingAs($this->user)
            ->get(route('beneficiaries.template.download'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="plantilla_beneficiarios_ft_umsa.csv"', $response->headers->get('Content-Disposition'));

        $content = $response->getContent();
        $this->assertStringContainsString('CI;NOMBRES;APELLIDOS;TITULO_GRADO;CARRERA_UNIDAD', $content);
        $this->assertStringContainsString(';RU', $content);
        $this->assertStringContainsString('Licenciatura en Informática', $content);
    }

    public function test_import_form_opens_without_a_preview_or_legacy_preview_summary(): void
    {
        $this->actingAs($this->user)->get(route('beneficiaries.import'))
            ->assertOk()
            ->assertSee('Seleccione o arrastre el archivo')
            ->assertSee('CI')
            ->assertSee('Carrera o Unidad de participación')
            ->assertSee('Título/Grado')
            ->assertSee('RU')
            ->assertDontSee('Undefined array key');

        $this->withSession(['beneficiary_bulk_import_data' => [
            'rows' => [['status' => 'ready', 'data' => ['document_number' => 'LEGACY']]],
            'summary' => ['ready' => 1],
        ]])->get(route('beneficiaries.import'))
            ->assertOk()
            ->assertSee('Seleccione o arrastre el archivo')
            ->assertDontSee('new_count');
    }

    public function test_ci_import_does_not_reuse_a_different_document_type_with_the_same_number(): void
    {
        Beneficiary::create([
            'document_type' => 'PASSPORT',
            'document_number' => '123456',
            'first_name' => 'Persona',
            'last_name' => 'Pasaporte',
        ]);
        $file = UploadedFile::fake()->createWithContent('ci.csv', "CI,NOMBRES,APELLIDOS\n123456,Persona,CI");

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), ['file' => $file]);
        $preview = session('beneficiary_bulk_import_data');

        $this->assertSame(1, $preview['summary']['new_count']);
        $this->assertSame('new', $preview['rows'][0]['category']);
        $this->post(route('beneficiaries.import.store'))->assertSessionHas('success');
        $this->assertDatabaseHas('beneficiaries', ['document_type' => 'CI', 'document_number' => '123456']);
        $this->assertDatabaseHas('beneficiaries', ['document_type' => 'PASSPORT', 'document_number' => '123456']);
    }

    public function test_can_preview_and_import_valid_csv_file(): void
    {
        $csvContent = implode("\n", [
            'CI,NOMBRES,APELLIDOS,TITULO_GRADO,CARRERA_UNIDAD,CORREO,TELEFONO',
            '1000001,Alvaro Mateo,Mamani Flores,Univ.,Licenciatura en Informática,alvaro@umsa.bo,70000001',
            '1000002,Beatriz Jimena,Condori Quispe,Univ.,Ingeniería Electrónica,beatriz@umsa.bo,70000002',
        ]);

        $file = UploadedFile::fake()->createWithContent('alumnos.csv', $csvContent);

        // 1. Preview
        $response = $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), [
                'file' => $file,
            ]);

        $response->assertRedirect(route('beneficiaries.import'));
        $this->assertTrue(session()->has('beneficiary_bulk_import_data'));

        $preview = session('beneficiary_bulk_import_data');
        $this->assertEquals(2, $preview['summary']['ready']);
        $this->assertEquals(0, $preview['summary']['duplicate_skip']);
        $this->assertEquals(0, $preview['summary']['error']);

        // 2. Execute import
        $storeResponse = $this->actingAs($this->user)
            ->post(route('beneficiaries.import.store'));

        $storeResponse->assertRedirect(route('beneficiaries.index'));
        $storeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('beneficiaries', [
            'document_number' => '1000001',
            'first_name' => 'Alvaro Mateo',
            'last_name' => 'Mamani Flores',
        ]);

        $this->assertDatabaseHas('beneficiaries', [
            'document_number' => '1000002',
            'first_name' => 'Beatriz Jimena',
            'last_name' => 'Condori Quispe',
        ]);
        $this->assertDatabaseMissing('beneficiary_registration_numbers', [
            'beneficiary_id' => Beneficiary::where('document_number', '1000001')->value('id'),
        ]);

        // Verificar registro en AuditLog
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'beneficiaries_bulk_imported',
        ]);
    }

    public function test_existing_ci_is_reused_without_overwriting_and_new_ru_is_added(): void
    {
        $unit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $existing = Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => '8492019',
            'first_name' => 'Juan Original',
            'last_name' => 'Perez Original',
            'institution_or_department' => 'Carrera Antigua',
            'email' => 'original@example.com',
            'phone' => null,
        ]);

        $csvContent = implode("\n", [
            'CI;NOMBRES;APELLIDOS;CARRERA;CORREO;TELEFONO;Reg. Univ.',
            '8492019;Juan Modificado;Perez Modificado;Carrera de Mecánica Automotriz;nuevo@example.com;70000001;000123',
            '9999001;Nuevo Estudiante;Gomez;Mecánica Automotriz;;;;',
        ]);

        $file = UploadedFile::fake()->createWithContent('nomina.csv', $csvContent);

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), [
            'file' => $file,
        ]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertEquals(2, $preview['summary']['ready']);
        $this->assertEquals(0, $preview['summary']['duplicate_skip']);
        $this->assertSame(1, $preview['summary']['new_count']);
        $this->assertSame(1, $preview['summary']['complemented_count']);
        $this->assertSame('000123', $preview['rows'][0]['data']['registration_number']);
        $this->assertSame('complemented', $preview['rows'][0]['category']);
        $this->assertSame('new', $preview['rows'][1]['category']);

        $this->actingAs($this->user)->post(route('beneficiaries.import.store'))->assertSessionHas('success');

        $existing->refresh();
        $this->assertSame('Juan Original', $existing->first_name);
        $this->assertSame('Perez Original', $existing->last_name);
        $this->assertSame('original@example.com', $existing->email);
        $this->assertSame('Carrera Antigua', $existing->institution_or_department);
        $this->assertSame('70000001', $existing->phone);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $existing->id,
            'organizational_unit_id' => $unit->id,
            'registration_number' => '000123',
        ]);
        $this->assertDatabaseHas('beneficiaries', ['document_number' => '9999001', 'first_name' => 'Nuevo Estudiante']);
    }

    public function test_ru_header_aliases_are_imported_as_text_with_leading_zeroes(): void
    {
        $unit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $cases = [
            ['RU', '000111'],
            ['Reg. Univ.', '000222'],
            ['Registro Universitario', '000333'],
        ];

        foreach ($cases as $index => [$header, $registrationNumber]) {
            $documentNumber = 'ru-alias-'.$index;
            $file = UploadedFile::fake()->createWithContent('ru.csv', implode("\n", [
                "CI,NOMBRES,APELLIDOS,CARRERA,{$header}",
                "{$documentNumber},Ana,Prueba,ATM,{$registrationNumber}",
            ]));

            $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), [
                'file' => $file,
            ]);

            $preview = session('beneficiary_bulk_import_data');
            $this->assertSame(1, $preview['summary']['ready']);
            $this->assertSame($registrationNumber, $preview['rows'][0]['data']['registration_number']);

            $this->actingAs($this->user)->post(route('beneficiaries.import.store'))->assertSessionHas('success');
            $beneficiaryId = Beneficiary::where('document_number', strtoupper($documentNumber))->value('id');
            $this->assertDatabaseHas('beneficiary_registration_numbers', [
                'beneficiary_id' => $beneficiaryId,
                'organizational_unit_id' => $unit->id,
                'registration_number' => $registrationNumber,
            ]);
        }
    }

    public function test_ru_already_owned_by_another_beneficiary_is_rejected_with_reason(): void
    {
        $unit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $owner = Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => 'ru-owner',
            'first_name' => 'RU',
            'last_name' => 'Owner',
        ]);
        $owner->registrationNumbers()->create([
            'organizational_unit_id' => $unit->id,
            'registration_number' => 'RU-OCUPADO',
        ]);
        $file = UploadedFile::fake()->createWithContent('ru-duplicado.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,CARRERA,RU',
            'ru-attempt,Nuevo,Beneficiario,ATM,RU-OCUPADO',
        ]));

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), [
            'file' => $file,
        ]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertSame('error', $preview['rows'][0]['status']);
        $this->assertStringContainsString('ya pertenece a otro beneficiario', $preview['rows'][0]['message']);
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => 'RU-ATTEMPT']);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $owner->id,
            'registration_number' => 'RU-OCUPADO',
        ]);
    }

    public function test_duplicate_ru_inside_file_observes_and_blocks_all_rows(): void
    {
        $unit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $file = UploadedFile::fake()->createWithContent('ru-repetido.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,CARRERA,RU',
            'ru-first,Ana,Primera,ATM,RU-REPETIDO',
            'ru-second,Ana,Segunda,ATM,RU-REPETIDO',
        ]));

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), [
            'file' => $file,
        ]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertSame(['observed', 'observed'], array_column($preview['rows'], 'status'));
        $this->assertSame(2, $preview['summary']['observed_count']);
        $this->assertStringContainsString('RU RU-REPETIDO repetido en filas 2, 3', $preview['rows'][0]['message']);
        $this->assertStringContainsString('RU RU-REPETIDO repetido en filas 2, 3', $preview['rows'][1]['message']);
        $this->get(route('beneficiaries.import'))->assertOk()
            ->assertSee('RU observado')
            ->assertDontSee('RU RU-REPETIDO repetido en filas 2, 3');
        $this->actingAs($this->user)->post(route('beneficiaries.import.store'))->assertSessionHas('warning');
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => 'RU-FIRST']);
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => 'RU-SECOND']);
        $this->assertDatabaseCount('beneficiary_registration_numbers', 0);
    }

    public function test_duplicate_documents_with_identity_conflicts_observe_every_involved_row(): void
    {
        $file = UploadedFile::fake()->createWithContent('ci-repetido.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,CARRERA,RU',
            'ci-repetido,Ana,Primera,ATM,RU-CI-MIX',
            'ci-repetido,Beatriz,Segunda,ATM,RU-CI-ONLY',
            'ci-otro,Claudia,Tercera,ATM,RU-CI-MIX',
        ]));

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertSame(['observed', 'observed', 'observed'], array_column($preview['rows'], 'status'));
        $this->assertSame(3, $preview['summary']['observed_count']);
        $this->assertSame(['RU y CI observados', 'CI observado', 'RU observado'], array_column($preview['rows'], 'observation_label'));
        foreach (array_slice($preview['rows'], 0, 2) as $row) {
            $this->assertSame('observed', $row['category']);
            $this->assertStringContainsString('Documento CI-REPETIDO repetido en filas 2, 3', $row['message']);
            $this->assertStringContainsString('Contradicción de identidad', $row['message']);
        }
        $this->get(route('beneficiaries.import'))->assertOk()
            ->assertSee('RU y CI observados')
            ->assertSee('CI observado')
            ->assertSee('RU observado')
            ->assertDontSee('Documento CI-REPETIDO repetido en filas 2, 3');

        $this->post(route('beneficiaries.import.store'))->assertSessionHas('warning');
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => 'CI-REPETIDO']);
        $this->assertDatabaseMissing('beneficiaries', ['document_number' => 'CI-OTRO']);
    }

    public function test_reimporting_same_file_reports_existing_beneficiaries_without_changes(): void
    {
        $fileContents = implode("\n", [
            'CI,NOMBRES,APELLIDOS,CARRERA,RU',
            'repeat-one,Ana,Prueba,ATM,RU-REIMPORTAR',
        ]);
        $file = UploadedFile::fake()->createWithContent('repetir.csv', $fileContents);

        $this->actingAs($this->user)->post(route('beneficiaries.import.preview'), ['file' => $file]);
        $preview = session('beneficiary_bulk_import_data');
        $this->assertSame(1, $preview['summary']['new_count']);
        $this->post(route('beneficiaries.import.store'))->assertSessionHas('success');
        $beneficiaryId = Beneficiary::where('document_number', 'REPEAT-ONE')->value('id');

        $secondFile = UploadedFile::fake()->createWithContent('repetir.csv', $fileContents);
        $this->post(route('beneficiaries.import.preview'), ['file' => $secondFile]);
        $secondPreview = session('beneficiary_bulk_import_data');
        $this->assertSame(1, $secondPreview['summary']['already_registered_count']);
        $this->assertSame('already_registered', $secondPreview['rows'][0]['category']);
        $this->assertSame('Beneficiario ya registrado, sin cambios', $secondPreview['rows'][0]['message']);
        $this->get(route('beneficiaries.import'))->assertOk()
            ->assertSee('Beneficiario ya registrado, sin cambios')
            ->assertSee('Ya registrados, sin cambios')
            ->assertSee('Observados');

        $this->post(route('beneficiaries.import.store'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, '1 beneficiarios ya registrados sin cambios'));
        $this->assertSame(1, Beneficiary::where('document_number', 'REPEAT-ONE')->count());
        $this->assertSame($beneficiaryId, Beneficiary::where('document_number', 'REPEAT-ONE')->value('id'));
        $this->assertDatabaseCount('beneficiary_registration_numbers', 1);
    }

    public function test_unit_user_reuses_existing_ci_and_can_import_ru_only_for_own_unit(): void
    {
        $unit = OrganizationalUnit::where('code', 'ATM')->firstOrFail();
        $otherUnit = OrganizationalUnit::where('code', 'TOP')->firstOrFail();
        $secretaryRole = Role::firstOrCreate(['name' => Role::SECRETARIA], ['display_name' => 'Secretaria']);
        $unitUser = User::factory()->create([
            'role_id' => $secretaryRole->id,
            'organizational_unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $existing = Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => 'unit-existing',
            'first_name' => 'Nombre Original',
            'last_name' => 'Apellido Original',
            'primary_organizational_unit_id' => $otherUnit->id,
            'email' => 'original@example.com',
        ]);
        $existing->registrationNumbers()->create([
            'organizational_unit_id' => $otherUnit->id,
            'registration_number' => 'RU-OTRA-UNIDAD',
        ]);
        $file = UploadedFile::fake()->createWithContent('reutilizar-ci.csv', implode("\n", [
            'CI,NOMBRES,APELLIDOS,RU',
            'unit-existing,,,ATM-000909',
        ]));

        $this->actingAs($unitUser)->get(route('beneficiaries.import'))->assertOk()
            ->assertDontSee('registration_unit_id')
            ->assertDontSee('Selecciona la unidad para los RU');
        $this->post(route('beneficiaries.import.preview'), [
            'file' => $file,
            'registration_unit_id' => $unit->id,
        ])->assertRedirect(route('beneficiaries.import'));

        $preview = session('beneficiary_bulk_import_data');
        $this->assertSame(1, $preview['summary']['ready']);
        $this->post(route('beneficiaries.import.store'))->assertSessionHas('success');

        $existing->refresh();
        $this->assertSame(1, Beneficiary::where('document_number', 'unit-existing')->count());
        $this->assertSame('Nombre Original', $existing->first_name);
        $this->assertSame('Apellido Original', $existing->last_name);
        $this->assertSame('original@example.com', $existing->email);
        $this->assertSame($otherUnit->id, $existing->primary_organizational_unit_id);
        $this->assertDatabaseHas('beneficiary_registration_numbers', [
            'beneficiary_id' => $existing->id,
            'organizational_unit_id' => $unit->id,
            'registration_number' => 'ATM-000909',
        ]);

        $this->post(route('beneficiaries.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('ru-otra-unidad.csv', "CI,NOMBRES,APELLIDOS,RU\nforeign,Otro,Estudiante,ATM-000910"),
            'registration_unit_id' => $otherUnit->id,
        ])->assertForbidden();
    }

    public function test_intelligent_header_mapping_recognizes_synonyms(): void
    {
        $csvContent = implode("\n", [
            'CARNET;NOMBRES_ESTUDIANTE;APELLIDOS;CARRERA;E-MAIL',
            '7778889;Carlos David;Rojas Salazar;Licenciatura en Informática;carlos@umsa.bo',
        ]);

        $file = UploadedFile::fake()->createWithContent('variacion_columnas.csv', $csvContent);

        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertEquals(1, $preview['summary']['ready']);
        $this->assertEquals('7778889', $preview['rows'][0]['data']['document_number']);
        $this->assertEquals('Carlos David', $preview['rows'][0]['data']['first_name']);
        $this->assertEquals('Rojas Salazar', $preview['rows'][0]['data']['last_name']);
        $this->assertEquals('Licenciatura en Informática', $preview['rows'][0]['data']['institution_or_department']);
    }

    public function test_rows_with_missing_mandatory_fields_are_marked_as_error(): void
    {
        $csvContent = implode("\n", [
            'CI;NOMBRES;APELLIDOS',
            ';Pedro;Sin Carnet',       // Sin CI
            '5555555;;Sin Nombre',     // Sin Nombre
            '6666666;Laura;Valida',    // Válido
        ]);

        $file = UploadedFile::fake()->createWithContent('con_errores.csv', $csvContent);

        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertEquals(1, $preview['summary']['ready']);
        $this->assertEquals(2, $preview['summary']['error']);

        // Al ejecutar, solo se importa el 1 válido
        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.store'));

        $this->assertDatabaseHas('beneficiaries', ['document_number' => '6666666']);
        $this->assertDatabaseMissing('beneficiaries', ['first_name' => 'Sin Carnet']);
    }

    public function test_cancel_preview_clears_session(): void
    {
        session(['beneficiary_bulk_import_data' => ['rows' => []]]);

        $response = $this->actingAs($this->user)
            ->post(route('beneficiaries.import.cancel'));

        $response->assertRedirect(route('beneficiaries.import'));
        $this->assertFalse(session()->has('beneficiary_bulk_import_data'));
    }

    public function test_can_import_beneficiaries_from_xlsx_file(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'test_xlsx_').'.xlsx';
        $archive = new \PharData($tempPath, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS, null, \Phar::ZIP);

        // xl/sharedStrings.xml
        $sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="6" uniqueCount="6">'
            .'<si><t>CI</t></si>'
            .'<si><t>NOMBRES</t></si>'
            .'<si><t>APELLIDOS</t></si>'
            .'<si><t>8899112</t></si>'
            .'<si><t>Gabriel</t></si>'
            .'<si><t>Mendoza</t></si>'
            .'</sst>';
        $archive->addFromString('xl/sharedStrings.xml', $sharedStringsXml);

        // xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'
            .'<row r="1">'
            .'<c r="A1" t="s"><v>0</v></c>'
            .'<c r="B1" t="s"><v>1</v></c>'
            .'<c r="C1" t="s"><v>2</v></c>'
            .'</row>'
            .'<row r="2">'
            .'<c r="A2" t="s"><v>3</v></c>'
            .'<c r="B2" t="s"><v>4</v></c>'
            .'<c r="C2" t="s"><v>5</v></c>'
            .'</row>'
            .'</sheetData>'
            .'</worksheet>';
        $archive->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        unset($archive);

        $file = new UploadedFile($tempPath, 'alumnos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertNotNull($preview);
        $this->assertEquals(1, $preview['summary']['ready']);
        $this->assertEquals('8899112', $preview['rows'][0]['data']['document_number']);
        $this->assertEquals('Gabriel', $preview['rows'][0]['data']['first_name']);
        $this->assertEquals('Mendoza', $preview['rows'][0]['data']['last_name']);

        @unlink($tempPath);
    }

    public function test_can_import_single_column_full_names_with_bolivian_departments(): void
    {
        $csvContent = implode("\n", [
            "Nombre\tCI\tCorreo Electrónico\tCarrera o Facultad",
            "Ana Lucía Quispe Mamani\t7845123 LP\tana.quispe@universidad.edu.bo\tMedicina",
            "Carlos Eduardo Rojas Fernández\t6547891 CB\tcarlos.rojas@universidad.edu.bo\tIngeniería de Sistemas",
            "María Fernanda Choque Apaza\t8912345 LP\tmaria.choque@universidad.edu.bo\tDerecho",
            "José Luis Villarroel Paredes\t5678123 SC\tjose.villarroel@universidad.edu.bo\tIngeniería Civil",
            "Valeria Nicole Flores Ticona\t9123456 LP\tvaleria.flores@universidad.edu.bo\tPsicología",
        ]);

        $file = UploadedFile::fake()->createWithContent('alumnos_reales.csv', $csvContent);

        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertNotNull($preview);
        $this->assertEquals(5, $preview['summary']['ready']);
        $this->assertEquals(0, $preview['summary']['error']);

        // Verificar separación del primer estudiante
        $row1 = $preview['rows'][0]['data'];
        $this->assertEquals('7845123 LP', $row1['document_number']);
        $this->assertEquals('Ana Lucía', $row1['first_name']);
        $this->assertEquals('Quispe Mamani', $row1['last_name']);
        $this->assertEquals('Medicina', $row1['institution_or_department']);
        $this->assertEquals('ana.quispe@universidad.edu.bo', $row1['email']);

        // Verificar segundo estudiante
        $row2 = $preview['rows'][1]['data'];
        $this->assertEquals('6547891 CB', $row2['document_number']);
        $this->assertEquals('Carlos Eduardo', $row2['first_name']);
        $this->assertEquals('Rojas Fernández', $row2['last_name']);
        $this->assertEquals('Ingeniería de Sistemas', $row2['institution_or_department']);

        // Confirmar guardado definitivo
        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.store'));

        $this->assertDatabaseHas('beneficiaries', [
            'document_number' => '7845123 LP',
            'first_name' => 'Ana Lucía',
            'last_name' => 'Quispe Mamani',
            'institution_or_department' => 'Medicina',
        ]);
    }

    public function test_can_import_with_arbitrary_column_order_separate_paterno_materno_and_extra_columns(): void
    {
        // Orden arbitrario con columnas extra: Correo, Observación, CI, Semestre, Materno, Nombres, Paterno
        $csvContent = implode("\n", [
            'Correo;Observacion;CI;Semestre;Apellido Materno;Nombres;Apellido Paterno',
            'lucas@umsa.bo;Aprobado;1234567 CB;8vo;Mamani;Lucas Daniel;Flores',
        ]);

        $file = UploadedFile::fake()->createWithContent('desordenado.csv', $csvContent);

        $this->actingAs($this->user)
            ->post(route('beneficiaries.import.preview'), ['file' => $file]);

        $preview = session('beneficiary_bulk_import_data');
        $this->assertNotNull($preview);
        $this->assertEquals(1, $preview['summary']['ready']);
        $this->assertEquals(0, $preview['summary']['error']);

        $row = $preview['rows'][0]['data'];
        $this->assertEquals('1234567 CB', $row['document_number']);
        $this->assertEquals('Lucas Daniel', $row['first_name']);
        $this->assertEquals('Flores Mamani', $row['last_name']);
        $this->assertEquals('lucas@umsa.bo', $row['email']);
        $this->assertEquals('Univ.', $row['academic_title']);
        $this->assertEquals('Facultad de Tecnología - UMSA', $row['institution_or_department']);
    }
}
