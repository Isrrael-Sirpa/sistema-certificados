<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\User;
use App\Services\CertificateLayoutService;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use App\Services\CertificateSnapshotService;
use App\Services\TemplateEngineService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_layout_refresh_preserves_previous_versions_and_certificates_and_is_idempotent(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $type = CertificateType::where('code', 'asistencia')->firstOrFail();
        $issued = app(CertificateService::class)->issueCertificate(['beneficiary_id' => Beneficiary::first()->id, 'activity_id' => Activity::first()->id, 'certificate_type_id' => $type->id, 'certificate_template_id' => $template->id], User::first());
        $snapshot = $issued->snapshot_data;
        $originalVersion = $template->versions()->first()->design_schema;
        $legacy = $template->configuration;
        unset($legacy['layout_version']);
        $template->update(['configuration' => $legacy]);

        $this->artisan('certificates:improve-layouts', ['--template' => [$template->id]])->assertExitCode(0);
        $this->assertSame(1, $template->fresh()->current_version);
        $this->artisan('certificates:improve-layouts', ['--template' => [$template->id], '--apply' => true])->assertExitCode(0);
        $this->assertSame(2, $template->fresh()->current_version);
        $this->assertSame(2, $template->fresh()->configuration['layout_version']);
        $this->assertSame($originalVersion, $template->versions()->where('version_number', 1)->first()->design_schema);
        $this->assertSame($snapshot, $issued->fresh()->snapshot_data);
        $this->artisan('certificates:improve-layouts', ['--template' => [$template->id], '--apply' => true])->assertExitCode(0);
        $this->assertSame(2, $template->versions()->count());
    }

    public function test_composition_preserves_locked_elements_assets_and_custom_text(): void
    {
        $engine = app(TemplateEngineService::class);
        $schema = $engine->normalizeSchema($engine->getInitialTemplateDefinitions()[0]['configuration']);
        $schema['elements'][0]['is_locked'] = true;
        $locked = $schema['elements'][0];
        $schema['elements'][] = ['id' => 'custom-note', 'type' => 'text', 'content' => 'Texto propio conservado', 'x' => 10, 'y' => 20, 'width' => 20, 'height' => 4];
        $improved = app(CertificateLayoutService::class)->improve($schema, 'landscape');
        $this->assertSame($locked, $improved['elements'][0]);
        $this->assertContains('Texto propio conservado', array_column($improved['elements'], 'content'));
        foreach ($improved['elements'] as $element) {
            $this->assertGreaterThanOrEqual(0, $element['x']);
            $this->assertGreaterThanOrEqual(0, $element['y']);
            $this->assertLessThanOrEqual(100.01, $element['x'] + $element['width']);
            $this->assertLessThanOrEqual(100.01, $element['y'] + $element['height']);
        }
    }

    public function test_layout_refresh_distributes_one_to_six_signatures_in_balanced_rows(): void
    {
        $expectedX = [
            1 => [22],
            2 => [22, 52],
            3 => [22, 42, 62],
            4 => [22, 52, 22, 52],
            5 => [22, 52, 22, 52, 37],
            6 => [22, 52, 22, 52, 22, 52],
        ];
        $expectedY = [
            1 => [81],
            2 => [81, 81],
            3 => [81, 81, 81],
            4 => [72, 72, 81, 81],
            5 => [69, 69, 75, 75, 81],
            6 => [69, 69, 75, 75, 81, 81],
        ];
        $layouts = app(CertificateLayoutService::class);

        foreach ($expectedX as $count => $xPositions) {
            $elements = [];
            for ($index = 0; $index < $count; $index++) {
                $elements[] = [
                    'id' => "signature-{$index}",
                    'type' => $index % 2 === 0 ? 'signature' : 'signature_block',
                    'name' => "Firma {$index}",
                    'manual_signature' => true,
                    'content' => "Autoridad {$index}",
                    'subtitle' => "Cargo {$index}",
                    'x' => 10,
                    'y' => 20,
                    'width' => 20,
                    'height' => 8,
                    'styles' => ['signature_name_size' => 13, 'signature_title_size' => 10, 'signature_line_color' => '#123456'],
                ];
            }

            $schema = $layouts->improve(['page' => ['content_margin_mm' => 12], 'elements' => $elements], 'landscape');
            $signatures = array_values(array_filter($schema['elements'], fn (array $element): bool => in_array($element['type'], ['signature', 'signature_block'], true)));

            $this->assertCount($count, $signatures);
            foreach ($signatures as $index => $signature) {
                $this->assertEqualsWithDelta($xPositions[$index], $signature['x'], 0.01);
                $this->assertEqualsWithDelta($expectedY[$count][$index], $signature['y'], 0.01);
                $this->assertSame("Autoridad {$index}", $signature['content']);
                $this->assertSame("Cargo {$index}", $signature['subtitle']);
                $this->assertSame(['signature_name_size' => 13, 'signature_title_size' => 10, 'signature_line_color' => '#123456'], $signature['styles']);
            }
        }
    }

    public function test_layout_refresh_leaves_locked_signature_position_and_properties_unchanged(): void
    {
        $locked = [
            'id' => 'locked-signature',
            'type' => 'signature_block',
            'name' => 'Firma protegida',
            'manual_signature' => true,
            'content' => 'Autoridad bloqueada',
            'subtitle' => 'Cargo protegido',
            'x' => 17,
            'y' => 64,
            'width' => 19,
            'height' => 9,
            'is_locked' => true,
            'styles' => ['signature_name_size' => 14, 'signature_title_size' => 10, 'signature_line_color' => '#654321'],
        ];
        $schema = app(CertificateLayoutService::class)->improve([
            'page' => ['content_margin_mm' => 12],
            'elements' => [$locked, [
                'id' => 'movable-signature',
                'type' => 'signature_block',
                'x' => 10,
                'y' => 20,
                'width' => 20,
                'height' => 8,
                'styles' => ['signature_name_size' => 11],
            ]],
        ], 'landscape');
        $signatures = array_values(array_filter($schema['elements'], fn (array $element): bool => in_array($element['type'], ['signature', 'signature_block'], true)));

        $this->assertSame($locked, $signatures[0]);
        $this->assertNotSame([$locked['x'], $locked['y']], [$signatures[1]['x'], $signatures[1]['y']]);
    }

    public function test_every_initial_template_renders_on_one_a4_page_with_canonical_styles(): void
    {
        foreach (CertificateTemplate::all() as $template) {
            $certificate = $this->sampleCertificate($template);
            $pdf = app(CertificatePdfService::class)->render($certificate);
            $bytes = $pdf->output();
            $this->assertStringStartsWith('%PDF-', $bytes);
            $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count(), $template->name);
            $html = view('certificates.templates.engine', ['certificate' => $certificate, 'schema' => $template->configuration, 'orientation' => $template->orientation])->render();
            $this->assertStringContainsString('font-weight:bold', $html);
            if ($directory = getenv('CERTIFICATE_LAYOUT_REVIEW_DIR')) {
                file_put_contents($directory.'/'.$template->slug.'.pdf', $bytes);
                if (in_array($template->slug, ['institucional-clasica', 'institucional-vertical'], true)) {
                    file_put_contents($directory.'/muestra-'.$template->orientation.'.pdf', $bytes);
                }
            }
            unset($pdf, $bytes, $html, $certificate);
            gc_collect_cycles();
        }
    }

    public function test_new_renderer_reads_styles_and_renders_editable_bands(): void
    {
        $certificate = $this->sampleCertificate(CertificateTemplate::first());
        $schema = ['layout_version' => 2, 'border_style' => 'none', 'elements' => [
            ['id' => 'title', 'type' => 'text', 'content' => 'Título visible', 'x' => 10, 'y' => 10, 'width' => 80, 'height' => 10, 'styles' => ['font_size' => 28, 'font_weight' => 'bold', 'text_color' => '#950d1f', 'fit_text' => false]],
            ['id' => 'band', 'type' => 'shape', 'shape' => 'rectangle', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 5, 'rotation' => 0, 'styles' => ['fill' => '#110b51']],
        ]];
        $html = view('certificates.templates.engine', ['certificate' => $certificate, 'schema' => $schema, 'orientation' => 'landscape'])->render();
        $this->assertStringContainsString('color:#950d1f', $html);
        $this->assertStringContainsString('background:#110b51', $html);
        $this->assertMatchesRegularExpression('/font-size:28\.[0-9]+pt/', $html);
    }

    public function test_renderer_keeps_full_page_image_layers_at_the_designers_letter_page_bounds(): void
    {
        $certificate = $this->sampleCertificate(CertificateTemplate::firstOrFail());
        $assetTypes = ['image', 'background', 'watermark', 'logo', 'stamp'];
        $elements = array_map(static fn (string $type): array => [
            'id' => $type.'-full-page',
            'type' => $type,
            'asset_base64' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/WQ0AAAAASUVORK5CYII=',
            'watermark_type' => 'image',
            'x' => 0,
            'y' => 0,
            'width' => 100,
            'height' => 100,
            'styles' => ['object_fit' => 'fill'],
        ], $assetTypes);
        $legacySchema = [
            'page' => ['width_mm' => 215.9, 'height_mm' => 279.4, 'paper_format' => 'letter'],
            'border_style' => 'none',
            'elements' => $elements,
        ];
        $legacyHtml = view('certificates.templates.engine', [
            'certificate' => $certificate,
            'schema' => $legacySchema,
            'orientation' => 'portrait',
        ])->render();

        $this->assertStringContainsString('class="element-canvas"', $legacyHtml);
        $this->assertStringContainsString('width: 215.9mm;', $legacyHtml);
        $this->assertStringContainsString('height: 279.4mm;', $legacyHtml);
        $this->assertSame(5, substr_count($legacyHtml, 'left: 0%; top: 0%; width: 100%; height: 100%;'));
        $this->assertSame(5, substr_count($legacyHtml, 'object-fit: fill;'));

        $canvasSchema = $legacySchema;
        $canvasSchema['layout_version'] = 2;
        $canvasHtml = view('certificates.templates.engine', [
            'certificate' => $certificate,
            'schema' => $canvasSchema,
            'orientation' => 'portrait',
        ])->render();

        $this->assertSame(5, substr_count($canvasHtml, 'left:0mm;top:0mm;width:215.9mm;height:279.4mm;'));
        $this->assertSame(5, substr_count($canvasHtml, 'object-fit:fill;'));

        $pdf = Pdf::loadHTML($canvasHtml);
        $this->assertStringStartsWith('%PDF-', $pdf->output());
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_pdf_engine_renders_every_shape_gallery_element_with_its_geometry_and_style(): void
    {
        $template = CertificateTemplate::firstOrFail();
        $shapeNames = [
            'triangle', 'right_triangle', 'diamond', 'pentagon', 'hexagon', 'star', 'chevron',
            'arrow_up', 'arrow_down', 'arrow_left', 'arrow_right', 'line_horizontal', 'line_vertical',
            'line_diagonal_up', 'line_diagonal_down', 'line_dashed',
            'rectangle', 'rounded_rectangle', 'square', 'ellipse', 'circle',
            'top', 'bottom', 'side', 'right_band', 'decorative_line',
        ];
        $elements = [];

        foreach ($shapeNames as $index => $shapeName) {
            $column = $index % 6;
            $row = intdiv($index, 6);
            $x = 2 + $column * 16;
            $y = 2 + $row * 18;
            $width = in_array($shapeName, ['circle', 'square'], true) ? 8 : 14;
            $height = match ($shapeName) {
                'circle', 'square' => 8 * 297 / 210,
                'ellipse' => 7,
                default => 12,
            };
            $elements[] = [
                'id' => 'gallery-'.$shapeName,
                'type' => $shapeName === 'decorative_line' ? 'divider' : 'shape',
                'shape' => $shapeName === 'top' || $shapeName === 'bottom' || $shapeName === 'side' || $shapeName === 'right_band' ? 'rectangle' : $shapeName,
                'x' => $x,
                'y' => $y,
                'width' => $width,
                'height' => $height,
                'rotation' => $shapeName === 'arrow_right' ? 15 : 0,
                'opacity' => $shapeName === 'star' ? 0.55 : 1,
                'z_index' => 10,
                'styles' => [
                    'fill' => str_starts_with($shapeName, 'line_') ? 'transparent' : '#bfdbfe',
                    'background' => '#bfdbfe',
                    'border_color' => '#1e3a8a',
                    'border_width' => 2,
                    'border_style' => $shapeName === 'line_dashed' ? 'dashed' : 'solid',
                    'border_radius' => $shapeName === 'rounded_rectangle' ? 12 : 0,
                    'height' => 2,
                ],
            ];
            $elements[] = [
                'id' => 'label-'.$shapeName,
                'type' => 'text',
                'content' => $shapeName,
                'x' => $x,
                'y' => $y + 13,
                'width' => 14,
                'height' => 4,
                'styles' => ['font_size' => 6, 'text_align' => 'center', 'fit_text' => false],
            ];
        }

        $schema = app(TemplateEngineService::class)->normalizeSchema([
            'layout_version' => 2,
            'border_style' => 'none',
            'elements' => $elements,
            'page' => ['paper_format' => 'a4', 'orientation' => 'landscape', 'width_mm' => 297, 'height_mm' => 210],
        ], 'landscape', 'a4');
        $template->setAttribute('configuration', $schema);
        $certificate = $this->sampleCertificate($template);
        $snapshot = app(CertificateSnapshotService::class)->buildImmutableSnapshot(
            $certificate->beneficiary,
            $certificate->activity,
            $certificate->certificateType,
            $template,
            '2026-10-29',
            'MUESTRA-FIGURAS-PDF',
            [],
            '2029-10-29',
            93.5,
        );
        $certificate->setAttribute('snapshot_data', $snapshot);

        $html = view('certificates.templates.engine', [
            'certificate' => $certificate,
            'font_metrics' => null,
            'schema' => $snapshot['design_schema'],
            'orientation' => 'landscape',
        ])->render();

        preg_match_all('/src="data:image\/svg\+xml;base64,([^"]+)"/', $html, $svgMatches);
        $svgMarkup = implode("\n", array_map(static fn (string $encodedSvg): string => (string) base64_decode($encodedSvg, true), $svgMatches[1]));

        $this->assertSame(26, count(array_filter(
            $snapshot['design_schema']['elements'],
            static fn (array $element): bool => ($element['type'] ?? '') !== 'text',
        )));
        $this->assertSame(16, count($svgMatches[1]));
        $this->assertStringNotContainsString('<svg xmlns="http://www.w3.org/2000/svg"', $html);
        $this->assertStringContainsString('points="50,2 98,50 50,98 2,50"', $svgMarkup);
        $this->assertStringContainsString('stroke-dasharray="10 6"', $svgMarkup);
        $this->assertStringContainsString('transform:rotate(15deg)', $html);
        $this->assertStringContainsString('opacity:0.55', $html);
        $this->assertStringContainsString('#bfdbfe', $svgMarkup);

        $pdf = app(CertificatePdfService::class)->render($certificate);
        $pdfBytes = $pdf->output();
        $pdfObjects = $pdf->getDomPDF()->getCanvas()->get_cpdf()->objects;
        $pdfVectorContent = implode("\n", array_map(
            static fn (array $object): string => (string) ($object['c'] ?? ''),
            array_filter($pdfObjects, static fn (array $object): bool => ($object['t'] ?? '') === 'contents'),
        ));

        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
        $this->assertGreaterThanOrEqual(16, preg_match_all('/\n-?[0-9.]+ -?[0-9.]+ m\b/', $pdfVectorContent));
        $this->assertStringContainsString('0.749 0.859 0.996 rg', $pdfVectorContent);
        $this->assertStringContainsString('0.118 0.227 0.541 RG', $pdfVectorContent);
        $this->assertNotEmpty(array_filter(
            $pdfObjects,
            static fn (array $object): bool => ($object['t'] ?? '') === 'extGState'
                && (($object['info']['ca'] ?? null) === 0.55 || ($object['info']['CA'] ?? null) === 0.55),
        ));
        if ($reviewDirectory = getenv('CERTIFICATE_LAYOUT_REVIEW_DIR')) {
            file_put_contents($reviewDirectory.'/shape-gallery-26.pdf', $pdfBytes);
        }
    }

    public function test_dynamic_text_blocks_keep_their_styles_and_resolve_each_recipient_in_pdf_and_snapshot(): void
    {
        $template = CertificateTemplate::first();
        $template->configuration = ['layout_version' => 2, 'border_style' => 'none', 'elements' => [
            ['id' => 'recipient', 'type' => 'beneficiary_name', 'content' => '{{beneficiario.nombre}}', 'x' => 10, 'y' => 20, 'width' => 80, 'height' => 15, 'font_size' => 12, 'text_color' => '#000000', 'styles' => ['font_size' => 26.5, 'text_color' => '#950d1f', 'fit_text' => false]],
            ['id' => 'score', 'type' => 'body_text', 'content' => 'Nota: {{certificado.puntaje}}', 'x' => 10, 'y' => 40, 'width' => 80, 'height' => 10],
        ]];
        $certificate = $this->sampleCertificate($template);
        $pdf = app(CertificatePdfService::class)->render($certificate);
        $document = $pdf->getDomPDF()->getDom();
        $this->assertStringContainsString('María Fernanda Rodríguez Quispe Mamani', $document->textContent);
        $this->assertStringContainsString('Nota: 93.5', $document->textContent);
        $this->assertStringNotContainsString('{{beneficiario.nombre}}', $document->textContent);
        $this->assertStringContainsString('color:#950d1f', $document->saveHTML());
        $this->assertMatchesRegularExpression('/font-size:27\.[0-9]+pt/', $document->saveHTML());

        $snapshot = app(CertificateSnapshotService::class)->buildImmutableSnapshot($certificate->beneficiary, $certificate->activity, $certificate->certificateType, $template, '2026-10-29', 'MUESTRA', [], '2029-10-29', 93.5);
        $this->assertStringContainsString('María Fernanda Rodríguez Quispe Mamani', $snapshot['design_schema']['elements'][0]['resolved_content']);
        $this->assertSame('Nota: 93.5', $snapshot['design_schema']['elements'][1]['resolved_content']);
        $this->assertSame(26.5, $snapshot['design_schema']['elements'][0]['styles']['font_size']);
    }

    public function test_academic_hours_expression_is_removed_when_disabled_or_activity_has_zero_hours(): void
    {
        $engine = app(TemplateEngineService::class);
        $element = [
            'type' => 'body_text',
            'content' => 'Participó en {{actividad.nombre}}, con una carga horaria de {{actividad.horas}} horas académicas.',
        ];
        $context = ['activity' => ['name' => 'Taller de prueba', 'hours' => 24]];

        $this->assertSame(
            'Participó en Taller de prueba, con una carga horaria de 24 horas académicas.',
            $engine->interpolateElement($element, $context),
        );
        $this->assertSame(
            'Participó en Taller de prueba.',
            $engine->interpolateElement([...$element, 'include_academic_hours' => false], $context),
        );
        $this->assertSame(
            'Participó en Taller de prueba.',
            $engine->interpolateElement($element, ['activity' => ['name' => 'Taller de prueba', 'hours' => 0]]),
        );
        $this->assertSame(
            'Contenido sin carga horaria.',
            $engine->interpolateElement(['type' => 'body_text', 'content' => 'Contenido sin carga horaria.'], $context),
        );
    }

    private function sampleCertificate(CertificateTemplate $template): Certificate
    {
        $certificate = new Certificate(['certificate_code' => 'MUESTRA-DISENO-A4', 'verification_token' => 'sample-layout-review', 'issue_date' => '2026-10-29', 'expiration_date' => '2029-10-29', 'validity_type' => 'years', 'score' => 93.5, 'score_label' => 'Distinción académica', 'status' => 'VIGENTE']);
        $certificate->setRelation('beneficiary', new Beneficiary(['first_name' => 'María Fernanda', 'last_name' => 'Rodríguez Quispe Mamani', 'academic_title' => 'Univ.', 'document_type' => 'CI', 'document_number' => '1234567', 'document_expedition' => 'LP']));
        $activity = new Activity(['name' => 'Seminario Internacional de Inteligencia Artificial y Transformación Digital Aplicada a la Educación Superior', 'activity_type' => 'Seminario', 'start_date' => '2026-10-20', 'end_date' => '2026-10-25', 'academic_hours' => 40, 'responsible_authority' => 'Vicedecanato']);
        $activity->setRelation('certificateConfig', null);
        $certificate->setRelation('activity', $activity);
        $certificate->setRelation('certificateType', new CertificateType(['name' => 'Certificado de Aprobación', 'has_score' => true]));
        $certificate->setRelation('certificateTemplate', $template);

        return $certificate;
    }
}
