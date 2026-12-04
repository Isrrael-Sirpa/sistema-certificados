<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCertificateConfig;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\InstitutionalAsset;
use App\Models\Role;
use App\Models\User;
use App\Services\AssetManagerService;
use App\Services\CertificateLayoutService;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use App\Services\PaperSizeService;
use App\Services\TemplateEngineService;
use Barryvdh\DomPDF\PDF;
use Database\Seeders\CertificateTemplatesSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CertificateTemplateDesignerTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $operatorUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->adminUser = User::whereHas('role', fn ($q) => $q->where('name', Role::ADMIN))->first();
        $this->operatorUser = User::whereHas('role', fn ($q) => $q->where('name', Role::OPERATOR))->first();
    }

    public function test_admin_can_view_templates_catalog(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('templates.index'));
        $response->assertStatus(200);
        $response->assertSee('Catálogo de Plantillas Institucionales');
        $response->assertSee('Última edición');
        $response->assertDontSee('Aplicar filtros');
        $response->assertSee('target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('target="_blank" rel="noopener noreferrer" :action="\'/plantillas/\' + targetTemplateId + \'/duplicar\'', false);
        $response->assertDontSee('Tamaño de papel');
        $response->assertDontSee('Orientación');
    }

    public function test_twelve_predefined_templates_have_letter_layouts_and_editable_composition_elements(): void
    {
        $definitions = app(TemplateEngineService::class)->getInitialTemplateDefinitions();
        $this->assertCount(12, $definitions);
        $this->assertCount(5, array_filter($definitions, fn (array $definition): bool => $definition['orientation'] === 'portrait'));
        $this->assertCount(7, array_filter($definitions, fn (array $definition): bool => $definition['orientation'] === 'landscape'));
        $this->assertCount(12, array_unique(array_map(fn (array $definition): string => $definition['configuration']['theme'], $definitions)));

        foreach ($definitions as $definition) {
            $schema = $definition['configuration'];
            $page = $schema['page'];
            $paper = app(PaperSizeService::class)->resolve('letter', $definition['orientation']);
            $elements = $schema['elements'];
            $signatures = array_values(array_filter($elements, fn (array $element): bool => ($element['type'] ?? null) === 'signature_block'));
            $logos = array_values(array_filter($elements, fn (array $element): bool => ($element['type'] ?? null) === 'logo'));
            $qrCodes = array_values(array_filter($elements, fn (array $element): bool => ($element['type'] ?? null) === 'qr'));
            $photoFrames = array_values(array_filter($elements, fn (array $element): bool => ($element['name'] ?? '') === 'Marco vacío para fotografía impresa'));

            $this->assertSame('letter', $page['paper_format']);
            $this->assertSame('predefined', $schema['layout_profile']);
            $this->assertSame($paper['width_mm'], $page['width_mm']);
            $this->assertSame($paper['height_mm'], $page['height_mm']);
            $this->assertCount(2, $logos);
            $this->assertCount(1, $qrCodes);
            $this->assertContains('assets/institutional/logo_umsa.svg', array_column($logos, 'asset_path'));
            $this->assertContains('assets/institutional/logo_ft_umsa.svg', array_column($logos, 'asset_path'));
            $this->assertContains(count($signatures), [1, 2, 3]);
            $this->assertSame([], array_filter($elements, fn (array $element): bool => ($element['type'] ?? null) === 'stamp'));
            $this->assertSame([], array_filter($signatures, fn (array $element): bool => empty($element['manual_signature']) || ! empty($element['asset_path']) || ($element['content'] ?? null) !== '' || ($element['subtitle'] ?? null) !== ''));
            $this->assertSame([], array_filter($elements, fn (array $element): bool => ($element['is_locked'] ?? false) === true));
            $this->assertStringContainsString('{{actividad.nombre}}', json_encode($elements));
            $this->assertSame('#0b063f', $schema['primary_color']);
            $this->assertSame('#950d1f', $schema['secondary_color']);

            if ($photoFrames !== []) {
                $frame = $photoFrames[0];
                $this->assertEqualsWithDelta(40, $frame['width'] * $page['width_mm'] / 100, 0.01);
                $this->assertEqualsWithDelta(50, $frame['height'] * $page['height_mm'] / 100, 0.01);
                $this->assertGreaterThan(70, $frame['x']);
                $this->assertLessThan(20, $frame['y']);
                $this->assertEqualsWithDelta(18, (100 - $frame['x'] - $frame['width']) * $page['width_mm'] / 100, 0.01);
            }

            $signatureGroupStart = min(array_map(fn (array $element): float => $element['x'] * $page['width_mm'] / 100, $signatures));
            $signatureGroupEnd = max(array_map(fn (array $element): float => ($element['x'] + $element['width']) * $page['width_mm'] / 100, $signatures));
            $this->assertEqualsWithDelta($page['width_mm'] / 2, ($signatureGroupStart + $signatureGroupEnd) / 2, 0.01);
        }

        $photoTemplates = array_filter($definitions, fn (array $definition): bool => count(array_filter($definition['configuration']['elements'], fn (array $element): bool => ($element['name'] ?? '') === 'Marco vacío para fotografía impresa')) === 1);
        $this->assertGreaterThanOrEqual(4, count($photoTemplates));
    }

    public function test_fill_data_migration_repairs_frames_and_full_canvas_backgrounds_without_changing_other_shapes(): void
    {
        $schema = [
            'elements' => [
                ['type' => 'shape', 'name' => 'Marco exterior', 'x' => 2, 'y' => 2, 'width' => 96, 'height' => 96, 'styles' => ['fill' => '#000000']],
                ['type' => 'shape', 'name' => 'Fondo de certificado', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 100, 'styles' => ['fill' => '#000000']],
                ['type' => 'shape', 'name' => 'Rectángulo intencional', 'x' => 10, 'y' => 10, 'width' => 30, 'height' => 30, 'styles' => ['fill' => '#000000']],
            ],
        ];
        $template = CertificateTemplate::create([
            'name' => 'Plantilla para migración de rellenos',
            'slug' => 'plantilla-migracion-rellenos',
            'category' => 'test',
            'view_path' => 'certificates.templates.engine',
            'orientation' => 'landscape',
            'configuration' => $schema,
            'current_version' => 1,
            'is_active' => true,
            'is_default' => false,
        ]);
        $template->versions()->create([
            'version_number' => 1,
            'name' => 'Versión 1.0',
            'orientation' => 'landscape',
            'design_schema' => $schema,
        ]);

        $migrationFiles = glob(database_path('migrations/*_correct_black_fill_in_certificate_template_frames.php'));
        $this->assertNotFalse($migrationFiles);
        $this->assertNotEmpty($migrationFiles);
        $migration = require $migrationFiles[0];
        $migration->up();

        $template->refresh();

        $this->assertSame(2, $template->current_version);
        $this->assertSame('transparent', $template->configuration['elements'][0]['styles']['fill']);
        $this->assertSame('#ffffff', $template->configuration['elements'][1]['styles']['fill']);
        $this->assertSame('#000000', $template->configuration['elements'][2]['styles']['fill']);
        $this->assertSame(2, $template->versions()->count());
    }

    public function test_predefined_creation_keeps_its_letter_orientation_and_original_element_positions(): void
    {
        $definition = collect(app(TemplateEngineService::class)->getInitialTemplateDefinitions())->firstWhere('slug', 'institucional-vertical');

        $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Nueva plantilla vertical de prueba',
            'category' => $definition['category'],
            'orientation' => 'landscape',
            'paper_format' => 'legal',
            'creation_mode' => 'predefined',
            'base_template_slug' => $definition['slug'],
        ])->assertRedirect();

        $template = CertificateTemplate::where('name', 'Nueva plantilla vertical de prueba')->firstOrFail();
        $this->assertSame('portrait', $template->orientation);
        $this->assertSame('letter', $template->configuration['page']['paper_format']);
        $geometry = fn (array $elements): array => array_map(fn (array $element): array => [$element['id'], (float) $element['x'], (float) $element['y'], (float) $element['width'], (float) $element['height']], $elements);
        $this->assertSame($geometry($definition['configuration']['elements']), $geometry($template->configuration['elements']));
    }

    public function test_template_seeder_versions_only_unmodified_original_presets(): void
    {
        $engine = app(TemplateEngineService::class);
        $layouts = app(CertificateLayoutService::class);
        $legacyDefinitions = collect($engine->getLegacyTemplateDefinitions())->keyBy('slug');
        $original = CertificateTemplate::where('slug', 'institucional-clasica')->firstOrFail();
        $legacyDefinition = $legacyDefinitions->get($original->slug);
        $legacySchema = $layouts->improve($engine->normalizeSchema($legacyDefinition['configuration'], $legacyDefinition['orientation']), $legacyDefinition['orientation']);
        $original->update([
            'name' => $legacyDefinition['name'],
            'category' => $legacyDefinition['category'],
            'orientation' => $legacyDefinition['orientation'],
            'description' => $legacyDefinition['description'],
            'view_path' => $legacyDefinition['view_path'],
            'configuration' => $legacySchema,
            'current_version' => 1,
            'is_active' => true,
            'is_default' => true,
        ]);
        $originalVersion = $original->versions()->where('version_number', 1)->firstOrFail();
        $originalVersion->update([
            'orientation' => $legacyDefinition['orientation'],
            'design_schema' => $legacySchema,
            'change_summary' => 'Plantilla inicial institucional preconfigurada para el Vicedecanato',
        ]);
        $legacyVersionSnapshot = $originalVersion->fresh()->design_schema;

        $customized = CertificateTemplate::where('slug', 'academica-elegante')->firstOrFail();
        $customizedSchema = $customized->configuration;
        $customizedSchema['elements'][0]['x'] = 42;
        $customized->update(['configuration' => $customizedSchema]);
        $customizedVersion = $customized->versions()->where('version_number', 1)->firstOrFail();
        $customizedVersion->update(['change_summary' => 'Diseño personalizado']);

        app(CertificateTemplatesSeeder::class)->run();

        $original->refresh();
        $this->assertSame(2, $original->current_version);
        $this->assertSame('letter', $original->configuration['page']['paper_format']);
        $this->assertSame($legacyVersionSnapshot, $original->versions()->where('version_number', 1)->firstOrFail()->design_schema);
        $this->assertSame($original->configuration, $original->versions()->where('version_number', 2)->firstOrFail()->design_schema);

        $customized->refresh();
        $this->assertSame(1, $customized->current_version);
        $this->assertSame($customizedSchema, $customized->configuration);
        $this->assertSame('Diseño personalizado', $customized->versions()->where('version_number', 1)->firstOrFail()->change_summary);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_seeding_recognizes_real_main_presets_and_preserves_manual_edits(bool $customized): void
    {
        $legacy = json_decode(file_get_contents(base_path('tests/Fixtures/legacy-institutional-template.json')), true, 512, JSON_THROW_ON_ERROR);
        $template = CertificateTemplate::where('slug', $legacy['slug'])->firstOrFail();
        $schema = $legacy['configuration'];
        foreach ($schema['elements'] as &$element) {
            if (isset($element['asset_url'])) {
                $element['asset_url'] = 'https://previous.example.edu/'.ltrim($element['asset_path'], '/');
            }
        }
        unset($element);
        if ($customized) {
            $schema['elements'][0]['x'] += 1;
        }

        $template->update([
            'name' => $legacy['name'],
            'category' => $legacy['category'],
            'description' => $legacy['description'],
            'orientation' => $legacy['orientation'],
            'view_path' => $legacy['view_path'],
            'configuration' => $schema,
            'current_version' => 1,
        ]);
        $template->versions()->where('version_number', 1)->update([
            'orientation' => $legacy['orientation'],
            'design_schema' => json_encode($schema, JSON_THROW_ON_ERROR),
            'change_summary' => 'Plantilla inicial institucional preconfigurada para el Vicedecanato',
        ]);

        app(CertificateTemplatesSeeder::class)->run();

        $template->refresh();
        $this->assertSame($customized ? 1 : 2, $template->current_version);
        $this->assertSame($schema, $template->versions()->where('version_number', 1)->firstOrFail()->design_schema);
        if ($customized) {
            $this->assertSame($schema, $template->configuration);
        } else {
            $this->assertSame('letter', $template->configuration['page']['paper_format']);
            $this->assertSame($template->configuration, $template->versions()->where('version_number', 2)->firstOrFail()->design_schema);
        }

        app(CertificateTemplatesSeeder::class)->run();
        $this->assertSame($customized ? 1 : 2, $template->fresh()->versions()->count());
    }

    public function test_template_seeder_updates_only_untouched_revision_two_presets(): void
    {
        $engine = app(TemplateEngineService::class);
        $definitions = collect($engine->getInitialTemplateDefinitions())->keyBy('slug');
        $clean = CertificateTemplate::where('slug', 'institucional-clasica')->firstOrFail();
        $this->prepareRevisionTwoPreset($clean, $definitions->get($clean->slug));
        $originalVersion = $clean->versions()->where('version_number', 1)->firstOrFail()->design_schema;

        $customized = CertificateTemplate::where('slug', 'academica-elegante')->firstOrFail();
        $this->prepareRevisionTwoPreset($customized, $definitions->get($customized->slug));
        $customConfiguration = $customized->configuration;
        $customConfiguration['elements'][0]['x'] = 41.25;
        $customized->update(['configuration' => $customConfiguration]);

        app(CertificateTemplatesSeeder::class)->run();

        $clean->refresh();
        $this->assertSame(3, $clean->current_version);
        $this->assertSame(3, $clean->configuration['preset_revision']);
        $this->assertSame($originalVersion, $clean->versions()->where('version_number', 1)->firstOrFail()->design_schema);
        $this->assertSame($clean->configuration, $clean->versions()->where('version_number', 3)->firstOrFail()->design_schema);

        $customized->refresh();
        $this->assertSame(2, $customized->current_version);
        $this->assertSame($customConfiguration, $customized->configuration);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function prepareRevisionTwoPreset(CertificateTemplate $template, array $definition): void
    {
        $configuration = $template->configuration;
        $configuration['preset_revision'] = 2;
        $template->update([
            'orientation' => $definition['orientation'],
            'description' => $definition['description'],
            'configuration' => $configuration,
            'current_version' => 2,
        ]);
        $template->versions()->create([
            'version_number' => 2,
            'name' => 'Versión 2.0 (Renovación visual)',
            'orientation' => $definition['orientation'],
            'design_schema' => $configuration,
            'change_summary' => 'Renovación visual de plantilla institucional; se conserva el historial previo.',
            'created_by_user_id' => $this->adminUser->id,
        ]);
    }

    public function test_predefined_layouts_render_in_live_preview_and_pdf(): void
    {
        $templates = CertificateTemplate::whereIn('slug', collect(app(TemplateEngineService::class)->getInitialTemplateDefinitions())->pluck('slug'))->get();
        $this->assertCount(12, $templates);

        foreach ($templates as $template) {
            $this->actingAs($this->adminUser)
                ->post(route('templates.live-preview', $template), [
                    'orientation' => $template->orientation,
                    'paper_format' => 'letter',
                ])
                ->assertOk()
                ->assertSee('alt="QR"', false);

            $this->actingAs($this->adminUser)
                ->get(route('templates.preview', $template))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_admin_can_create_new_template_with_initial_version(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Plantilla Congreso Virtual 2026',
            'category' => 'seminario',
            'orientation' => 'landscape',
            'description' => 'Diseño especial para congreso de tecnología',
            'base_template_slug' => 'seminario-congreso',
        ]);

        $template = CertificateTemplate::where('name', 'Plantilla Congreso Virtual 2026')->first();
        $this->assertNotNull($template);
        $this->assertEquals(1, $template->current_version);
        $this->assertEquals(1, $template->versions()->count());

        $response->assertRedirect(route('templates.designer', $template));
    }

    public function test_saved_signature_layout_is_preserved_in_live_preview_and_pdf(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $schema = [
            'layout_version' => 2,
            'page' => ['paper_format' => 'a4', 'content_margin_mm' => 12],
            'elements' => [],
        ];
        for ($index = 1; $index <= 6; $index++) {
            $schema['elements'][] = [
                'id' => "signature-{$index}",
                'type' => 'signature_block',
                'name' => "Firma {$index}",
                'manual_signature' => true,
                'content' => "Autoridad de prueba {$index}",
                'subtitle' => "Cargo de prueba {$index}",
                'x' => 10 + ($index - 1) * 12,
                'y' => 72,
                'width' => 10,
                'height' => 8,
                'is_locked' => false,
                'styles' => [
                    'signature_name_size' => 13,
                    'signature_title_size' => 10,
                    'signature_line_color' => '#123456',
                ],
            ];
        }

        $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => 'a4',
            'schema_json' => json_encode($schema),
        ])->assertSessionHas('success');

        $savedSchema = $template->fresh()->configuration;
        $this->assertCount(6, $savedSchema['elements']);
        $this->assertSame('Autoridad de prueba 6', $savedSchema['elements'][5]['content']);
        $this->assertSame('Cargo de prueba 6', $savedSchema['elements'][5]['subtitle']);
        $this->assertSame($schema['elements'][5]['styles'], $savedSchema['elements'][5]['styles']);

        $this->post(route('templates.live-preview', $template), [
            'orientation' => $template->orientation,
            'paper_format' => 'a4',
        ])->assertOk()
            ->assertSee('Autoridad de prueba 6')
            ->assertSee('Cargo de prueba 6');

        $this->get(route('templates.preview', $template))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame($savedSchema['elements'], $template->fresh()->configuration['elements']);
        $this->assertSame(1, $template->fresh()->current_version);
    }

    public function test_admin_can_update_designer_and_increment_version(): void
    {
        $template = CertificateTemplate::first();

        $schema = $template->configuration;
        $schema['primary_color'] = '#123456';
        $schema['award_intro'] = 'Test Intro';

        $response = $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'description' => 'Descripción actualizada',
            'schema' => $schema,
            'create_new_version' => 1,
            'change_summary' => 'Ajuste de color y encabezado',
        ]);

        $response->assertSessionHas('success');

        $template->refresh();
        $this->assertEquals(2, $template->current_version);
        $this->assertCount(2, $template->versions);
        $this->assertEquals('#123456', $template->configuration['primary_color']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'template_updated',
            'entity_type' => CertificateTemplate::class,
            'entity_id' => $template->id,
            'user_id' => $this->adminUser->id,
        ]);
    }

    public function test_admin_can_duplicate_template(): void
    {
        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->adminUser)->post(route('templates.duplicate', $template), [
            'name' => 'Plantilla Duplicada Especial',
        ]);

        $duplicated = CertificateTemplate::where('name', 'Plantilla Duplicada Especial')->first();
        $this->assertNotNull($duplicated);
        $this->assertEquals(1, $duplicated->current_version);
        $this->assertEquals($template->configuration['primary_color'], $duplicated->configuration['primary_color']);

        $response->assertRedirect(route('templates.designer', $duplicated));
    }

    public function test_cannot_delete_template_with_issued_certificates(): void
    {
        $template = CertificateTemplate::first();
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();

        $service = app(CertificateService::class);
        $service->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
        ], $this->adminUser);

        $response = $this->actingAs($this->adminUser)->delete(route('templates.destroy', $template));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('certificate_templates', ['id' => $template->id]);
    }

    public function test_activity_certificate_config_can_be_saved(): void
    {
        $activity = Activity::first();
        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->adminUser)->post(route('activities.certificate-config', $activity), [
            'certificate_template_id' => $template->id,
            'custom_title' => 'DIPLOMA DE HONOR',
            'custom_body_text' => 'Texto personalizado para {{beneficiario.nombre}} en {{actividad.nombre}}',
            'primary_color' => '#2563eb',
            'resolution_number' => 'RF-99/2026',
            'modality' => 'Presencial',
        ]);

        $response->assertSessionHas('success');

        $activity->refresh();
        $this->assertNotNull($activity->certificateConfig);
        $this->assertEquals('DIPLOMA DE HONOR', $activity->certificateConfig->custom_title);
        $this->assertEquals('#2563eb', $activity->certificateConfig->primary_color);
        $this->assertEquals('RF-99/2026', $activity->certificateConfig->custom_fields_schema['resolucion']);
    }

    public function test_draft_preview_renders_pdf_stream(): void
    {
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->adminUser)->post(route('certificates.preview-draft'), [
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
            'issue_date' => now()->toDateString(),
            'special_note' => 'Nota de prueba',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_institutional_assets_catalog_can_be_viewed_and_filtered(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('assets.index', ['type' => 'logo']));
        $response->assertStatus(200);
        $response->assertSee('Biblioteca de Identidad Universitaria');
        $response->assertSee('Escudo Oficial UMSA');
    }

    public function test_institutional_asset_file_route_serves_existing_image_and_pdf_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('assets/institutional/logo-test.png', 'image-bytes');
        Storage::disk('public')->put('assets/institutional/legacy-logo.png', 'legacy-image-bytes');
        Storage::disk('public')->put('assets/institutional/resolution-test.pdf', '%PDF-1.4 test');

        $image = InstitutionalAsset::create([
            'name' => 'Logo de prueba',
            'type' => InstitutionalAsset::TYPE_LOGO,
            'file_path' => 'assets/institutional/logo-test.png',
            'mime_type' => 'image/png',
            'is_active' => true,
        ]);
        $document = InstitutionalAsset::create([
            'name' => 'Resolución de prueba',
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file_path' => 'assets/institutional/resolution-test.pdf',
            'mime_type' => 'application/pdf',
            'is_active' => true,
        ]);
        $legacyImage = InstitutionalAsset::create([
            'name' => 'Logo heredado',
            'type' => InstitutionalAsset::TYPE_LOGO,
            'file_path' => 'assets/institutional/legacy-logo.png',
            'mime_type' => null,
            'is_active' => true,
        ]);

        $imageResponse = $this->actingAs($this->adminUser)->get(route('assets.file', $image));
        $imageResponse->assertOk();
        $imageResponse->assertHeader('content-type', 'image/png');

        $this->actingAs($this->adminUser)
            ->get(route('assets.file', $legacyImage))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $pdfResponse = $this->actingAs($this->adminUser)->get(route('assets.file', $document));
        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('content-type', 'application/pdf');

        $this->app['auth']->logout();
        $this->get(route('assets.file', $image))->assertRedirect(route('login'));
    }

    public function test_admin_can_upload_a_pdf_resource_and_consult_it_from_its_saved_record(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $response = $this->actingAs($this->adminUser)->post(route('assets.store'), [
            'name' => 'Manual normativo',
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file' => UploadedFile::fake()->createWithContent('manual.pdf', '%PDF-1.4 prueba'),
        ]);

        $response->assertRedirect();
        $asset = InstitutionalAsset::where('name', 'Manual normativo')->firstOrFail();
        $this->assertSame('application/pdf', $asset->mime_type);
        $this->assertNull(app(AssetManagerService::class)->getAssetBase64($asset->id));
        Storage::disk('local')->assertExists($asset->file_path);
        Storage::disk('public')->assertMissing($asset->file_path);

        $this->actingAs($this->adminUser)
            ->get(route('assets.file', $asset))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_designer_provides_real_asset_urls_and_marks_documents_as_non_insertable(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('assets/institutional/designer-logo.png', 'actual-image');
        Storage::disk('public')->put('assets/institutional/designer-guide.pdf', '%PDF-1.4 guide');

        $image = InstitutionalAsset::create([
            'name' => 'Imagen real del diseñador',
            'type' => InstitutionalAsset::TYPE_LOGO,
            'file_path' => 'assets/institutional/designer-logo.png',
            'mime_type' => 'image/png',
            'is_active' => true,
        ]);
        $document = InstitutionalAsset::create([
            'name' => 'Documento de referencia',
            'type' => InstitutionalAsset::TYPE_DECORATIVE,
            'file_path' => 'assets/institutional/designer-guide.pdf',
            'mime_type' => 'application/pdf',
            'is_active' => true,
        ]);

        $library = $this->actingAs($this->adminUser)->get(route('assets.index'));
        $library->assertOk();
        $library->assertSee('src="'.$image->url.'"', false);
        $library->assertSee('href="'.$document->url.'"', false);
        $library->assertSee('Abrir documento');

        $response = $this->actingAs($this->adminUser)->get(route('templates.designer', CertificateTemplate::first()));
        $response->assertOk();
        $response->assertSee('filteredVisualAssets', false);
        $response->assertSee('isVisualAsset(item)', false);
        $response->assertSee('Consultar', false);
        $response->assertSee('Este archivo es un documento de consulta', false);
        $this->assertSame(route('assets.file', $image), $image->url);
    }

    public function test_draft_preview_with_custom_logos_and_watermark_renders_pdf(): void
    {
        $beneficiary = Beneficiary::first();
        $activity = Activity::first();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $template = CertificateTemplate::first();
        $logo = InstitutionalAsset::where('type', InstitutionalAsset::TYPE_LOGO)->first();
        $watermark = InstitutionalAsset::where('type', InstitutionalAsset::TYPE_WATERMARK)->first();

        $response = $this->actingAs($this->adminUser)->post(route('certificates.preview-draft'), [
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $activity->id,
            'certificate_type_id' => $type->id,
            'certificate_template_id' => $template->id,
            'issue_date' => now()->toDateString(),
            'logo_left_id' => $logo?->id,
            'logo_right_id' => $logo?->id,
            'watermark_asset_id' => $watermark?->id,
            'special_note' => 'Acreditación con honores',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_designer_loads_with_element_studio_and_assets(): void
    {
        $template = CertificateTemplate::first();

        $response = $this->actingAs($this->adminUser)->get(route('templates.designer', $template));
        $response->assertStatus(200);
        $response->assertSee('Diseñador Visual de Certificados');
        $response->assertSee('Lienzo');
        $response->assertSee('pageWidthMm +');
        $response->assertSee('contenteditable="true"', false);
        $response->assertDontSee('Variables Dinámicas:');
        $response->assertSee('Biblioteca');
        $response->assertSee('Capas');
        $response->assertSee('Colores del documento');
        $response->assertSee('Datos de muestra del certificado');
        $response->assertSee('Registro U. (R.U.)');
        $response->assertSee('Documento R.U.');
        $response->assertSee('Texto Libre');
        $response->assertSee('Texto estático o personalizado');
        $response->assertSee('data-lucide="award"', false);
        $response->assertSee('data-lucide="layout-dashboard"', false);
        $response->assertSee('Incluir grado académico / prefijo');
        $response->assertSee('include_academic_title !== false', false);
        $response->assertSee('@dblclick.stop="focusTextContent(el.id)"', false);
        $response->assertSee('focusTextContent(id)');
        $response->assertSee('editor.focus({ preventScroll: true })', false);
        $response->assertSee("editor.scrollIntoView({ behavior: 'smooth', block: 'center' })", false);
        $response->assertSee('sampleData.beneficiaryRegistrationNumber');
        $response->assertSee('beneficiario.ru');
        $response->assertSee('@pointerdown.self="startMarquee($event)"', false);
        $response->assertSee('Duplicar selección');
        $response->assertSee('Ajustar bloque de firmas');
        $response->assertDontSee('Agrupar');
        $response->assertDontSee('Desagrupar');
    }

    public function test_admin_can_create_blank_canvas_template(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Plantilla Lienzo Limpio 2026',
            'category' => 'academica',
            'orientation' => 'landscape',
            'creation_mode' => 'blank',
        ]);

        $template = CertificateTemplate::where('name', 'Plantilla Lienzo Limpio 2026')->first();
        $this->assertNotNull($template);
        $this->assertEquals(1, $template->current_version);
        $this->assertIsArray($template->configuration);
        $this->assertArrayHasKey('elements', $template->configuration);
        $this->assertEmpty($template->configuration['elements']);
        $this->assertSame('blank', $template->configuration['layout_profile']);

        $response->assertRedirect(route('templates.designer', $template));
    }

    public function test_new_template_saves_selected_paper_in_schema_and_initial_version(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Plantilla Legal Apaisada',
            'category' => 'academica',
            'orientation' => 'landscape',
            'paper_format' => 'legal',
            'creation_mode' => 'blank',
        ]);

        $template = CertificateTemplate::where('name', 'Plantilla Legal Apaisada')->firstOrFail();
        $version = $template->currentVersionRecord();
        $this->assertSame('landscape', $template->orientation);
        $this->assertSame('legal', $template->configuration['page']['paper_format']);
        $this->assertSame(355.6, $template->configuration['page']['width_mm']);
        $this->assertSame(215.9, $template->configuration['page']['height_mm']);
        $this->assertSame($template->configuration['page'], $version->design_schema['page']);
        $this->assertSame('landscape', $version->orientation);
        $response->assertRedirect(route('templates.designer', $template));
    }

    public function test_template_creation_rejects_custom_paper_formats(): void
    {
        $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Plantilla de Medida Libre',
            'category' => 'academica',
            'orientation' => 'portrait',
            'paper_format' => 'custom',
            'creation_mode' => 'blank',
        ])->assertSessionHasErrors('paper_format');

        $this->assertDatabaseMissing('certificate_templates', ['name' => 'Plantilla de Medida Libre']);
    }

    public function test_designer_paper_change_persists_dimensions_without_moving_elements(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $schema = [
            'layout_version' => 2,
            'page' => ['paper_format' => 'a4', 'orientation' => 'landscape', 'width_mm' => 297, 'height_mm' => 210],
            'elements' => [[
                'id' => 'custom-title', 'type' => 'text', 'name' => 'Título personalizado', 'content' => 'Conservar posición',
                'x' => 17.5, 'y' => 26.25, 'width' => 42, 'height' => 9, 'is_visible' => true, 'is_locked' => false,
                'styles' => ['font_size' => 18, 'text_color' => '#123456'],
            ]],
        ];

        $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => 'portrait',
            'paper_format' => 'letter',
            'schema_json' => json_encode($schema),
            'create_new_version' => 1,
        ])->assertSessionHas('success');

        $template->refresh();
        $element = $template->configuration['elements'][0];
        $this->assertSame('portrait', $template->orientation);
        $this->assertSame('letter', $template->configuration['page']['paper_format']);
        $this->assertSame(215.9, $template->configuration['page']['width_mm']);
        $this->assertSame(279.4, $template->configuration['page']['height_mm']);
        $this->assertSame([17.5, 26.25, 42, 9], [$element['x'], $element['y'], $element['width'], $element['height']]);
        $this->assertSame(['font_size' => 18, 'text_color' => '#123456'], $element['styles']);
        $this->assertSame($template->configuration['page'], $template->currentVersionRecord()->design_schema['page']);
    }

    public function test_wizard_duplicate_preserves_source_element_geometry_and_properties(): void
    {
        $source = CertificateTemplate::firstOrFail();
        $schema = [
            'layout_version' => 2,
            'page' => ['paper_format' => 'legal', 'orientation' => 'portrait', 'width_mm' => 215.9, 'height_mm' => 355.6],
            'elements' => [[
                'id' => 'preserved', 'type' => 'text', 'content' => 'Duplicado intacto', 'x' => 14, 'y' => 23,
                'width' => 38, 'height' => 7, 'rotation' => 4, 'styles' => ['font_size' => 17, 'letter_spacing' => 1.2],
            ]],
        ];
        $source->update(['orientation' => 'portrait', 'configuration' => $schema]);

        $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Copia Legal Conservada',
            'category' => 'academica',
            'orientation' => 'portrait',
            'paper_format' => 'legal',
            'creation_mode' => 'duplicate',
            'source_template_id' => $source->id,
        ])->assertRedirect();

        $copy = CertificateTemplate::where('name', 'Copia Legal Conservada')->firstOrFail();
        $this->assertSame($schema['elements'], $copy->configuration['elements']);
        $this->assertSame('legal', $copy->configuration['page']['paper_format']);
        $this->assertSame(215.9, $copy->configuration['page']['width_mm']);
        $this->assertSame(355.6, $copy->configuration['page']['height_mm']);
    }

    public function test_admin_can_create_template_by_duplicating_existing(): void
    {
        $source = CertificateTemplate::first();

        $response = $this->actingAs($this->adminUser)->post(route('templates.store'), [
            'name' => 'Plantilla Clonada del Sistema',
            'category' => 'capacitacion',
            'orientation' => 'landscape',
            'creation_mode' => 'duplicate',
            'source_template_id' => $source->id,
        ]);

        $template = CertificateTemplate::where('name', 'Plantilla Clonada del Sistema')->first();
        $this->assertNotNull($template);
        $this->assertEquals(1, $template->current_version);
        $this->assertIsArray($template->configuration);
        $this->assertEquals($source->configuration['primary_color'], $template->configuration['primary_color']);

        $response->assertRedirect(route('templates.designer', $template));
    }

    public function test_admin_can_save_designer_using_schema_json(): void
    {
        $template = CertificateTemplate::first();

        $schemaPayload = [
            'primary_color' => '#003366',
            'secondary_color' => '#d4af37',
            'border_style' => 'ornamental-double',
            'font_family' => 'Helvetica',
            'elements' => [
                [
                    'id' => 'el_test_title',
                    'type' => 'header_title',
                    'name' => 'TÍTULO TEST',
                    'x' => 10,
                    'y' => 12,
                    'width' => 80,
                    'height' => 8,
                    'z_index' => 20,
                    'opacity' => 1,
                    'is_visible' => true,
                    'is_locked' => false,
                    'is_mandatory' => false,
                    'content' => 'UNIVERSIDAD MAYOR DE SAN ANDRÉS TEST',
                    'styles' => [
                        'font_size' => 16,
                        'font_weight' => 'bold',
                        'text_align' => 'center',
                    ],
                ],
                [
                    'id' => 'el_test_qr',
                    'type' => 'qr_code',
                    'name' => 'QR TEST',
                    'x' => 85,
                    'y' => 75,
                    'width' => 10,
                    'height' => 15,
                    'z_index' => 25,
                    'opacity' => 1,
                    'is_visible' => true,
                    'is_locked' => false,
                    'is_mandatory' => false,
                ],
            ],
        ];

        $response = $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'schema_json' => json_encode($schemaPayload),
            'create_new_version' => 1,
        ]);

        $response->assertSessionHas('success');

        $template->refresh();
        $this->assertEquals(2, $template->current_version);
        $this->assertEquals('#003366', $template->configuration['primary_color']);
        $this->assertCount(2, $template->configuration['elements']);
        $this->assertEquals('el_test_title', $template->configuration['elements'][0]['id']);
    }

    public function test_designer_autosave_updates_the_current_revision_without_creating_a_new_version(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $initialVersion = $template->current_version;
        $versionCount = $template->versions()->count();
        $designer = $this->actingAs($this->adminUser)->get(route('templates.designer', $template))->assertOk();
        $revision = $designer->viewData('designerRevision');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $revision);
        $schema = $template->configuration;
        $schema['elements'][0]['content'] = 'Autoguardado del diseñador';

        $response = $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $schema['page']['paper_format'],
            'schema_json' => json_encode($schema),
            'expected_revision' => $revision,
            'autosave' => true,
            'create_new_version' => false,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['revision', 'version'])
            ->assertJsonPath('version', $initialVersion);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $response->json('revision'));
        $this->assertSame($initialVersion, $template->fresh()->current_version);
        $this->assertSame($versionCount, $template->versions()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'template_updated')->where('entity_type', CertificateTemplate::class)->where('entity_id', $template->id)->count());
        $this->assertSame('Autoguardado del diseñador', $template->fresh()->configuration['elements'][0]['content']);
    }

    public function test_repeated_revision_saves_without_autosave_flag_share_one_audit_entry_for_five_minutes(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $revision = $this->actingAs($this->adminUser)
            ->get(route('templates.designer', $template))
            ->assertOk()
            ->viewData('designerRevision');

        foreach (['Primer cambio', 'Segundo cambio'] as $content) {
            $schema = $template->fresh()->configuration;
            $schema['elements'][0]['content'] = $content;
            $this->putJson(route('templates.designer.update', $template), [
                'name' => $template->name,
                'category' => $template->category,
                'orientation' => $template->orientation,
                'paper_format' => $schema['page']['paper_format'],
                'schema_json' => json_encode($schema),
                'expected_revision' => $revision,
            ])->assertRedirect();

            $revision = $this->get(route('templates.designer', $template))
                ->assertOk()
                ->viewData('designerRevision');
        }

        $this->assertSame(1, AuditLog::query()
            ->where('action', 'template_updated')
            ->where('user_id', $this->adminUser->id)
            ->where('entity_type', CertificateTemplate::class)
            ->where('entity_id', $template->id)
            ->count());
    }

    public function test_designer_autosave_persists_consecutive_changes_using_the_latest_server_revision(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $versionCount = $template->versions()->count();
        $revision = $this->actingAs($this->adminUser)
            ->get(route('templates.designer', $template))
            ->assertOk()
            ->viewData('designerRevision');
        $schema = $template->configuration;
        $schema['elements'][0]['content'] = 'Primer cambio pendiente';

        $firstResponse = $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $schema['page']['paper_format'],
            'schema_json' => json_encode($schema),
            'expected_revision' => $revision,
            'autosave' => true,
        ])->assertOk();

        $schema['elements'][0]['content'] = 'Segundo cambio pendiente';
        $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $schema['page']['paper_format'],
            'schema_json' => json_encode($schema),
            'expected_revision' => $firstResponse->json('revision'),
            'autosave' => true,
        ])->assertOk();

        $this->assertSame('Segundo cambio pendiente', $template->fresh()->configuration['elements'][0]['content']);
        $this->assertSame($versionCount, $template->versions()->count());
    }

    public function test_designer_autosave_rejects_a_second_tab_with_a_stale_revision_without_overwriting(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $revision = $this->actingAs($this->adminUser)
            ->get(route('templates.designer', $template))
            ->assertOk()
            ->viewData('designerRevision');
        $firstSchema = $template->configuration;
        $firstSchema['elements'][0]['content'] = 'Cambio guardado desde la primera pestaña';
        $secondSchema = $template->configuration;
        $secondSchema['elements'][0]['content'] = 'Cambio obsoleto desde la segunda pestaña';

        $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $firstSchema['page']['paper_format'],
            'schema_json' => json_encode($firstSchema),
            'expected_revision' => $revision,
            'autosave' => true,
        ])->assertOk();

        $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $secondSchema['page']['paper_format'],
            'schema_json' => json_encode($secondSchema),
            'expected_revision' => $revision,
            'autosave' => true,
        ])->assertStatus(409);

        $this->assertSame('Cambio guardado desde la primera pestaña', $template->fresh()->configuration['elements'][0]['content']);
    }

    public function test_designer_view_uses_autosave_and_keeps_version_creation_as_a_separate_action(): void
    {
        $template = CertificateTemplate::firstOrFail();

        $response = $this->actingAs($this->adminUser)->get(route('templates.designer', $template))->assertOk();

        $response->assertDontSee('Guardar cambios')
            ->assertSee('Crear nueva versión')
            ->assertSee('scheduleAutoSave(1500)', false)
            ->assertSee('startResize($event, el.id)', false)
            ->assertSee("updateElementDimensionCm(selectedElement, 'width'", false)
            ->assertSee("updateElementDimensionCm(selectedElement, 'height'", false)
            ->assertSee('Respaldo local · sincronización pendiente')
            ->assertSee('shapePresets');
    }

    public function test_designer_autosave_persists_new_shapes_and_their_editable_styles(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $revision = $this->actingAs($this->adminUser)
            ->get(route('templates.designer', $template))
            ->assertOk()
            ->viewData('designerRevision');
        $schema = $template->configuration;
        $schema['elements'] = [
            [
                'id' => 'triangle-test',
                'type' => 'shape',
                'shape' => 'triangle',
                'name' => 'Triángulo',
                'x' => 21,
                'y' => 32,
                'width' => 18,
                'height' => 24,
                'styles' => ['fill' => '#123456', 'border_color' => '#abcdef', 'border_width' => 2, 'border_style' => 'solid'],
            ],
            [
                'id' => 'line-test',
                'type' => 'shape',
                'shape' => 'line_dashed',
                'name' => 'Línea discontinua',
                'x' => 42,
                'y' => 55,
                'width' => 30,
                'height' => 2,
                'styles' => ['fill' => 'transparent', 'border_color' => '#654321', 'border_width' => 1.5, 'border_style' => 'dashed'],
            ],
        ];

        $this->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $schema['page']['paper_format'],
            'schema_json' => json_encode($schema),
            'expected_revision' => $revision,
            'autosave' => true,
        ])->assertOk();

        $savedShapes = $template->fresh()->configuration['elements'];
        $this->assertSame(['triangle', 'line_dashed'], array_column($savedShapes, 'shape'));
        $this->assertSame('#123456', $savedShapes[0]['styles']['fill']);
        $this->assertSame(1.5, $savedShapes[1]['styles']['border_width']);
        $this->assertSame('dashed', $savedShapes[1]['styles']['border_style']);
    }

    public function test_designer_autosave_returns_409_when_revision_is_stale(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $configuration = $template->configuration;
        $versionCount = $template->versions()->count();
        $configuration['elements'][0]['content'] = 'Cambio que no debe guardarse';

        $response = $this->actingAs($this->adminUser)->putJson(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'paper_format' => $configuration['page']['paper_format'],
            'schema_json' => json_encode($configuration),
            'expected_revision' => str_repeat('0', 64),
            'autosave' => true,
            'create_new_version' => false,
        ]);

        $response->assertStatus(409)->assertJsonPath('message', 'La plantilla cambió en el servidor. Se conservaron los cambios locales; recarga el diseñador antes de volver a guardar.');
        $this->assertSame($template->configuration, $template->fresh()->configuration);
        $this->assertSame($versionCount, $template->versions()->count());
    }

    public function test_designer_persists_the_academic_hours_visibility_option(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $schema = [
            'elements' => [[
                'id' => 'body-hours',
                'type' => 'body_text',
                'content' => 'Actividad con {{actividad.horas}} horas.',
                'include_academic_hours' => false,
                'x' => 10,
                'y' => 20,
                'width' => 80,
                'height' => 10,
            ]],
        ];

        $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'schema_json' => json_encode($schema),
        ])->assertSessionHas('success');

        $this->assertFalse($template->fresh()->configuration['elements'][0]['include_academic_hours']);
    }

    public function test_asset_manager_resolves_base64_data_uris(): void
    {
        $assetManager = app(AssetManagerService::class);
        $asset = InstitutionalAsset::first();

        $this->assertNotNull($asset);
        $base64 = $assetManager->getAssetBase64($asset->id);
        $this->assertNotNull($base64);
        $this->assertStringStartsWith('data:image/', $base64);
    }

    public function test_designer_uses_registered_active_types_and_their_score_policies(): void
    {
        $type = CertificateType::create([
            'code' => 'calificacion-especial', 'name' => 'Certificado de Calificación Especial',
            'is_active' => true, 'has_score' => true, 'min_passing_score' => 95,
            'score_scale' => 'Sobre 100 puntos', 'validity_mode' => 'years', 'default_validity_years' => 5,
        ]);
        $inactive = CertificateType::create(['code' => 'archivado', 'name' => 'Tipo archivado', 'is_active' => false]);

        $this->actingAs($this->adminUser)->get(route('templates.designer', CertificateTemplate::first()))
            ->assertOk()
            ->assertViewHas('certificateTypes', function (Collection $types) use ($type, $inactive): bool {
                return $types->contains('id', $type->id)
                    && ! $types->contains('id', $inactive->id)
                    && $types->firstWhere('id', $type->id)->min_passing_score === 95.0;
            });
    }

    public function test_pdf_preview_uses_the_selected_type_score_zero_and_sample_dates_without_creating_a_certificate(): void
    {
        $type = CertificateType::where('code', 'aprobacion')->firstOrFail();
        $type->update(['has_score' => true, 'validity_mode' => 'years', 'default_validity_years' => 5]);
        $certificateCount = Certificate::count();
        $pdf = \Mockery::mock(PDF::class);
        $pdf->shouldReceive('stream')->once()->andReturn(response('PDF de muestra', 200, ['Content-Type' => 'application/pdf']));
        $this->mock(CertificatePdfService::class)->shouldReceive('render')->once()
            ->with(\Mockery::on(function (Certificate $preview) use ($type): bool {
                return ! $preview->exists && ! $preview->beneficiary->exists
                    && $preview->certificateType->id === $type->id
                    && (float) $preview->score === 0.0
                    && $preview->score_label === 'Requiere refuerzo'
                    && $preview->issue_date->toDateString() === '2026-10-29'
                    && $preview->expiration_date->toDateString() === '2031-10-29';
            }))->andReturn($pdf);

        $this->actingAs($this->adminUser)->get(route('templates.preview', [
            'template' => CertificateTemplate::first(), 'certificate_type_id' => $type->id,
            'score' => '0', 'score_label' => 'Requiere refuerzo', 'issue_date' => '2026-10-29', 'validity_type' => 'years',
        ]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseCount('certificates', $certificateCount);
    }

    public function test_pdf_preview_renders_unsaved_schema_without_persisting_template_or_certificate_changes(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $originalConfiguration = $template->configuration;
        $versionCount = $template->versions()->count();
        $certificateCount = Certificate::count();
        $schema = $originalConfiguration;
        $schema['elements'][0]['content'] = 'PDF con cambios no guardados';
        $pdf = \Mockery::mock(PDF::class);
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.7 muestra');
        $pdf->shouldNotReceive('stream');
        $this->mock(CertificatePdfService::class)->shouldReceive('render')->once()
            ->with(\Mockery::on(fn (Certificate $preview): bool => $preview->certificateTemplate->configuration['elements'][0]['content'] === 'PDF con cambios no guardados'))
            ->andReturn($pdf);

        $response = $this->actingAs($this->adminUser)->postJson(route('templates.preview', $template), [
            'issue_date' => '2026-10-29',
            'validity_type' => 'years',
            'schema_json' => json_encode($schema),
        ]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('server-timing');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame('%PDF-1.7 muestra', $response->getContent());
        $this->assertSame($originalConfiguration, $template->fresh()->configuration);
        $this->assertSame($versionCount, $template->versions()->count());
        $this->assertDatabaseCount('certificates', $certificateCount);
    }

    public function test_pdf_preview_clears_notes_and_expiration_for_an_unscored_permanent_type(): void
    {
        $type = CertificateType::where('code', 'reconocimiento')->firstOrFail();
        $type->update(['has_score' => false, 'validity_mode' => 'permanent']);
        $pdf = \Mockery::mock(PDF::class);
        $pdf->shouldReceive('stream')->once()->andReturn(response('PDF', 200, ['Content-Type' => 'application/pdf']));
        $this->mock(CertificatePdfService::class)->shouldReceive('render')->once()
            ->with(\Mockery::on(fn (Certificate $preview): bool => $preview->certificateType->id === $type->id
                && $preview->score === null && $preview->score_label === null && $preview->isPermanent()
                && $preview->expiration_date === null))->andReturn($pdf);

        $this->actingAs($this->adminUser)->get(route('templates.preview', [
            'template' => CertificateTemplate::first(), 'certificate_type_id' => $type->id,
            'score' => 88, 'score_label' => 'Dato que no debe aparecer', 'issue_date' => '2026-10-29',
        ]))->assertOk();
    }

    public function test_pdf_preview_requires_a_valid_score_and_a_date_for_custom_expiration(): void
    {
        $this->mock(CertificatePdfService::class)->shouldNotReceive('render');
        $template = CertificateTemplate::first();
        $this->actingAs($this->adminUser)->get(route('templates.preview', ['template' => $template, 'score' => 101]))
            ->assertSessionHasErrors('score');
        $this->get(route('templates.preview', ['template' => $template, 'validity_type' => 'custom', 'issue_date' => '2026-10-29']))
            ->assertSessionHasErrors('expiration_date');
        $this->get(route('templates.preview', ['template' => $template, 'validity_type' => 'custom', 'issue_date' => '2026-10-29', 'expiration_date' => '2026-10-28']))
            ->assertSessionHasErrors('expiration_date');
    }

    public function test_saving_academic_blocks_preserves_visibility_rules_and_issued_snapshots(): void
    {
        $template = CertificateTemplate::first();
        $issued = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => Beneficiary::first()->id,
            'activity_id' => Activity::first()->id,
            'certificate_type_id' => CertificateType::where('code', 'asistencia')->firstOrFail()->id,
            'certificate_template_id' => $template->id,
        ], $this->adminUser);
        $snapshot = $issued->snapshot_data;
        $this->assertArrayHasKey('design_schema', $snapshot);
        $schema = $template->configuration;
        $schema['elements'] = [[
            'id' => 'grade', 'type' => 'text', 'content' => 'Calificación: {{certificado.puntaje}} puntos',
            'data_field' => 'qualification', 'visibility_rule' => 'with_score',
            'x' => 12, 'y' => 58, 'width' => 76, 'height' => 4, 'styles' => ['font_size' => 14],
        ]];
        $this->actingAs($this->adminUser)->put(route('templates.designer.update', $template), [
            'name' => $template->name, 'category' => $template->category, 'orientation' => $template->orientation,
            'schema_json' => json_encode($schema), 'create_new_version' => false,
        ])->assertSessionHas('success');
        $this->assertSame('with_score', $template->fresh()->configuration['elements'][0]['visibility_rule']);
        $this->assertSame('qualification', $template->fresh()->configuration['elements'][0]['data_field']);
        $this->assertSame($snapshot, $issued->fresh()->snapshot_data);
    }

    public function test_document_visibility_matches_score_and_validity_including_zero_and_manual_hiding(): void
    {
        foreach ([
            [0, null, 'years', ['GRADE', 'TEMPORAL'], ['PERMANENT']],
            [null, 'Excelente', 'years', ['GRADE', 'TEMPORAL'], ['PERMANENT']],
            [null, null, 'years', ['TEMPORAL'], ['GRADE', 'PERMANENT']],
            [null, null, 'permanent', ['PERMANENT'], ['GRADE', 'TEMPORAL']],
        ] as [$score, $label, $validity, $visible, $hidden]) {
            $certificate = new Certificate(['score' => $score, 'score_label' => $label, 'validity_type' => $validity, 'expiration_date' => $validity === 'permanent' ? null : '2029-01-01']);
            $certificate->setRelation('activity', null);
            $elements = [];
            foreach (['GRADE' => 'with_score', 'PERMANENT' => 'permanent', 'TEMPORAL' => 'temporary', 'LEGACY' => 'always', 'HIDDEN' => 'always'] as $text => $rule) {
                $elements[] = ['type' => 'text', 'content' => $text, 'visibility_rule' => $rule, 'is_visible' => $text !== 'HIDDEN', 'x' => 10, 'y' => 50, 'width' => 80, 'height' => 4];
            }
            $html = view('certificates.templates.engine', ['certificate' => $certificate, 'schema' => ['elements' => $elements], 'orientation' => 'landscape'])->render();
            foreach ([...$visible, 'LEGACY'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            foreach ([...$hidden, 'HIDDEN'] as $text) {
                $this->assertStringNotContainsString($text, $html);
            }
        }
    }

    public function test_grade_blocks_respect_the_activity_pdf_score_visibility_option(): void
    {
        $certificate = new Certificate(['score' => 85, 'validity_type' => 'permanent']);
        $activity = new Activity;
        $activity->setRelation('certificateConfig', new ActivityCertificateConfig(['show_score_on_pdf' => false]));
        $certificate->setRelation('activity', $activity);
        $schema = ['elements' => [['type' => 'text', 'content' => 'HIDDEN-GRADE', 'visibility_rule' => 'with_score', 'x' => 10, 'y' => 50, 'width' => 80, 'height' => 4]]];
        $html = view('certificates.templates.engine', ['certificate' => $certificate, 'schema' => $schema, 'orientation' => 'landscape'])->render();
        $this->assertStringNotContainsString('HIDDEN-GRADE', $html);
    }
}
