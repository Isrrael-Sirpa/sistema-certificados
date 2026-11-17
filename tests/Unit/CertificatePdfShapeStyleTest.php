<?php

namespace Tests\Unit;

use App\Models\Certificate;
use Tests\TestCase;

class CertificatePdfShapeStyleTest extends TestCase
{
    public function test_pdf_canvas_uses_the_saved_shape_border_style_and_defaults_legacy_shapes_to_solid(): void
    {
        $html = $this->renderPdfCanvas('dashed');
        $this->assertMatchesRegularExpression('/border:[^;]* dashed #123456;/', $html);
        $this->assertStringContainsString('z-index:1;', $html);
        $this->assertStringContainsString('z-index:20;', $html);

        $legacyHtml = $this->renderPdfCanvas(null);
        $this->assertMatchesRegularExpression('/border:[^;]* solid #123456;/', $legacyHtml);
    }

    public function test_pdf_canvas_rejects_unsupported_shape_border_styles(): void
    {
        $html = $this->renderPdfCanvas('url(javascript:alert(1))');

        $this->assertMatchesRegularExpression('/border:[^;]* solid #123456;/', $html);
        $this->assertStringNotContainsString('url(javascript:alert(1))', $html);
    }

    public function test_live_preview_uses_the_saved_shape_border_style(): void
    {
        $html = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $this->schema('dotted'),
            'template' => (object) ['name' => 'Plantilla de prueba'],
        ])->render();

        $this->assertStringContainsString('border: 2px dotted #123456', $html);
        $this->assertStringContainsString('z-index: 1;', $html);
        $this->assertStringContainsString('z-index: 20;', $html);
    }

    public function test_global_ornamental_styles_render_the_same_colors_and_line_style_in_pdf_and_preview(): void
    {
        $schema = $this->schema('solid');
        $schema['border_style'] = 'double-line';
        $schema['primary_color'] = '#112233';
        $schema['secondary_color'] = '#445566';

        $pdf = $this->renderPdfCanvas('solid', $schema);
        $preview = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $schema,
            'template' => (object) ['name' => 'Plantilla de prueba'],
        ])->render();

        $this->assertStringContainsString('border: 3pt double #112233;', $pdf);
        $this->assertStringContainsString('border: 1pt solid #445566;', $pdf);
        $this->assertStringContainsString('border: 3px double #112233;', $preview);
        $this->assertStringContainsString('border: 1px solid #445566;', $preview);
    }

    public function test_predefined_frame_shapes_render_without_a_duplicate_static_page_border(): void
    {
        $schema = $this->schema('dashed');
        $schema['layout_profile'] = 'predefined';
        $schema['ornamental_frames_mode'] = 'elements';
        $schema['border_style'] = 'double-line';
        $schema['primary_color'] = '#112233';

        $pdf = $this->renderPdfCanvas('dashed', $schema);
        $preview = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $schema,
            'template' => (object) ['name' => 'Plantilla de prueba'],
        ])->render();

        $this->assertStringContainsString('dashed #123456', $pdf);
        $this->assertStringContainsString('dashed #123456', $preview);
        $this->assertStringNotContainsString('<div class="frame-outer"></div>', $pdf);
        $this->assertStringNotContainsString('inset-2 rounded-sm pointer-events-none z-10', $preview);

        $legacySchema = $this->schema('solid');
        $legacySchema['layout_profile'] = 'predefined';
        $legacySchema['border_style'] = 'double-line';
        $legacyPdf = $this->renderPdfCanvas('solid', $legacySchema);
        $legacyPreview = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $legacySchema,
            'template' => (object) ['name' => 'Plantilla histórica'],
        ])->render();

        $this->assertStringContainsString('<div class="frame-outer"></div>', $legacyPdf);
        $this->assertStringContainsString('inset-2 rounded-sm pointer-events-none z-10', $legacyPreview);
    }

    public function test_global_document_font_is_used_by_pdf_and_preview_when_element_font_is_inherited(): void
    {
        $schema = $this->schema('solid');
        $schema['font_family'] = 'Times-Roman';
        unset($schema['elements'][1]['styles']['font_family']);

        $pdf = $this->renderPdfCanvas('solid', $schema);
        $preview = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $schema,
            'template' => (object) ['name' => 'Plantilla de prueba'],
        ])->render();

        $this->assertStringContainsString("font-family: 'Times-Roman'", $pdf);
        $this->assertStringContainsString('font-family: Times-Roman', $preview);
    }

    private function renderPdfCanvas(?string $borderStyle, ?array $schema = null): string
    {
        return view('certificates.templates.canvas', [
            'certificate' => $this->certificate(),
            'corners_base64' => [],
            'font_metrics' => null,
            'orientation' => 'landscape',
            'schema' => $schema ?? $this->schema($borderStyle),
        ])->render();
    }

    private function certificate(): Certificate
    {
        $certificate = new Certificate(['certificate_code' => 'TEST-001']);
        $certificate->setRelation('activity', null);

        return $certificate;
    }

    private function schema(?string $borderStyle): array
    {
        return [
            'layout_version' => 2,
            'page' => ['width_mm' => 297, 'height_mm' => 210, 'background_color' => '#ffffff'],
            'elements' => [
                [
                    'id' => 'frame-outer',
                    'type' => 'shape',
                    'shape' => 'rectangle',
                    'x' => 5,
                    'y' => 5,
                    'width' => 90,
                    'height' => 90,
                    'z_index' => 1,
                    'styles' => [
                        'fill' => 'transparent',
                        'border_color' => '#123456',
                        'border_width' => 2,
                        'border_style' => $borderStyle,
                    ],
                ],
                [
                    'id' => 'content',
                    'type' => 'text',
                    'x' => 20,
                    'y' => 20,
                    'width' => 60,
                    'height' => 10,
                    'z_index' => 20,
                    'content' => 'Contenido de prueba',
                    'styles' => ['font_size' => 12, 'fit_text' => false],
                ],
            ],
        ];
    }
}
