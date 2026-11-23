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

    public function test_pdf_canvas_and_live_preview_render_the_extended_shape_gallery(): void
    {
        $shapeNames = [
            'triangle', 'right_triangle', 'diamond', 'pentagon', 'hexagon', 'star', 'chevron',
            'arrow_up', 'arrow_down', 'arrow_left', 'arrow_right', 'line_horizontal', 'line_vertical',
            'line_diagonal_up', 'line_diagonal_down', 'line_dashed',
        ];
        $schema = $this->schema('solid');
        $schema['elements'] = array_map(static fn (string $shapeName, int $index): array => [
            'id' => 'shape-'.$index,
            'type' => 'shape',
            'shape' => $shapeName,
            'x' => 2 + $index,
            'y' => 2 + $index,
            'width' => 10,
            'height' => 10,
            'styles' => [
                'fill' => 'transparent',
                'border_color' => '#123456',
                'border_width' => 2,
                'border_style' => $shapeName === 'line_dashed' ? 'dashed' : 'solid',
            ],
        ], $shapeNames, array_keys($shapeNames));
        foreach (['rectangle', 'rounded_rectangle', 'square', 'ellipse', 'circle'] as $index => $shapeName) {
            $schema['elements'][] = [
                'id' => 'basic-shape-'.$index,
                'type' => 'shape',
                'shape' => $shapeName,
                'x' => 4 + $index,
                'y' => 4,
                'width' => 10,
                'height' => $shapeName === 'ellipse' ? 5 : 10,
                'styles' => ['fill' => '#abcdef', 'border_color' => '#123456', 'border_width' => 1],
            ];
        }
        foreach ([
            'top' => [0, 0, 100, 3],
            'bottom' => [0, 97, 100, 3],
            'side' => [0, 0, 4, 100],
            'right_band' => [96, 0, 4, 100],
        ] as $shapeName => [$x, $y, $width, $height]) {
            $schema['elements'][] = [
                'id' => $shapeName,
                'type' => 'shape',
                'shape' => 'rectangle',
                'x' => $x,
                'y' => $y,
                'width' => $width,
                'height' => $height,
                'styles' => ['fill' => '#abcdef', 'border_color' => '#123456', 'border_width' => 0],
            ];
        }
        $schema['elements'][] = [
            'id' => 'decorative-line',
            'type' => 'divider',
            'x' => 4,
            'y' => 4,
            'width' => 40,
            'height' => 2,
            'styles' => ['background' => '#654321', 'height' => 2],
        ];

        $pdf = $this->renderPdfCanvas('solid', $schema);
        $preview = view('certificates.templates.preview_canvas', [
            'certificate' => $this->certificate(),
            'orientation' => 'landscape',
            'schema' => $schema,
            'template' => (object) ['name' => 'Plantilla de formas'],
        ])->render();

        preg_match_all('/src="data:image\/svg\+xml;base64,([^"]+)"/', $pdf, $pdfSvgMatches);
        $pdfSvgMarkup = implode("\n", array_map(static fn (string $encodedSvg): string => (string) base64_decode($encodedSvg, true), $pdfSvgMatches[1]));

        $this->assertSame(count($shapeNames), count($pdfSvgMatches[1]));
        $this->assertSame(count($shapeNames), substr_count($preview, '<svg xmlns="http://www.w3.org/2000/svg"'));
        $this->assertStringNotContainsString('<svg xmlns="http://www.w3.org/2000/svg"', $pdf);
        $this->assertStringContainsString('points="50,3 98,97 2,97"', $pdfSvgMarkup);
        $this->assertStringContainsString('stroke-dasharray="10 6"', $pdfSvgMarkup);
        $this->assertStringContainsString('stroke-dasharray="10 6"', $preview);
        $this->assertSame(9, substr_count($pdf, 'background:#abcdef;'));
        $this->assertSame(9, substr_count($preview, 'background: #abcdef;'));
        $this->assertStringContainsString('left:0mm;top:0mm;width:297mm;height:6.3mm;', $pdf);
        $this->assertStringContainsString('left: 96%; top: 0%; width: 4%; height: 100%;', $preview);
        $this->assertSame(2, substr_count($pdf, 'border-radius:50%;'));
        $this->assertSame(2, substr_count($preview, 'border-radius: 50%;'));
        $this->assertStringContainsString('background:#654321;', $pdf);
        $this->assertStringContainsString('background-color: #654321', $preview);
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
