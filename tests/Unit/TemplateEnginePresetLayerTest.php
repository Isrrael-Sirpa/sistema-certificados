<?php

namespace Tests\Unit;

use App\Models\Certificate;
use App\Services\TemplateEngineService;
use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

class TemplateEnginePresetLayerTest extends TestCase
{
    public function test_default_presets_restore_the_original_visual_compositions(): void
    {
        $engine = app(TemplateEngineService::class);
        $expectedDesigns = [
            'institucional-clasica' => ['orientation' => 'landscape', 'background' => '#FFFEFA', 'style' => 'double', 'frame_inset' => 8, 'signatures' => 2, 'photo' => false, 'gradients' => 0, 'decorations' => []],
            'institucional-vertical' => ['orientation' => 'portrait', 'background' => '#FCFBF7', 'style' => 'solemn', 'frame_inset' => 6, 'signatures' => 3, 'photo' => true, 'gradients' => 0, 'decorations' => ['corner-tl', 'corner-tr', 'corner-bl', 'corner-br']],
            'institucional-moderna' => ['orientation' => 'landscape', 'background' => '#F8FCFD', 'style' => 'gradient', 'frame_inset' => 6, 'signatures' => 1, 'photo' => false, 'gradients' => 14, 'decorations' => []],
            'academica-elegante' => ['orientation' => 'portrait', 'background' => '#FFFEFB', 'style' => 'elegant', 'frame_inset' => 8, 'signatures' => 2, 'photo' => false, 'gradients' => 0, 'decorations' => []],
            'academica-honor-vertical' => ['orientation' => 'portrait', 'background' => '#FFFDF7', 'style' => 'honor', 'frame_inset' => 8, 'signatures' => 3, 'photo' => true, 'gradients' => 0, 'decorations' => ['medallion']],
            'seminario-congreso' => ['orientation' => 'landscape', 'background' => '#F9FBFC', 'style' => 'conference', 'frame_inset' => 6, 'signatures' => 1, 'photo' => true, 'gradients' => 14, 'decorations' => []],
            'tecnologia-ingenieria-industrial' => ['orientation' => 'landscape', 'background' => '#F7FAF7', 'style' => 'blueprint', 'frame_inset' => 6, 'signatures' => 2, 'photo' => false, 'gradients' => 0, 'decorations' => ['grid-v-1', 'grid-v-2', 'grid-v-3', 'grid-v-4', 'grid-v-5', 'grid-v-6', 'grid-v-7', 'grid-h-1', 'grid-h-2', 'grid-h-3', 'grid-h-4']],
            'tecnologia-telecom-digital' => ['orientation' => 'portrait', 'background' => '#F7FBFF', 'style' => 'circuit', 'frame_inset' => 6, 'signatures' => 1, 'photo' => true, 'gradients' => 14, 'decorations' => ['circuit-line-0', 'circuit-node-0', 'circuit-line-1', 'circuit-node-1', 'circuit-line-2', 'circuit-node-2', 'circuit-line-3', 'circuit-node-3']],
            'investigacion-iiat' => ['orientation' => 'landscape', 'background' => '#FFFFFF', 'style' => 'research', 'frame_inset' => 6, 'signatures' => 2, 'photo' => true, 'gradients' => 0, 'decorations' => ['editorial-rule', 'editorial-accent']],
            'postgrado-upg-tecnologia' => ['orientation' => 'portrait', 'background' => '#FCF9F5', 'style' => 'postgraduate', 'frame_inset' => 6, 'signatures' => 3, 'photo' => true, 'gradients' => 14, 'decorations' => []],
            'curso-preuniversitario-cpu' => ['orientation' => 'landscape', 'background' => '#F7FCFD', 'style' => 'geometric', 'frame_inset' => 6, 'signatures' => 1, 'photo' => false, 'gradients' => 14, 'decorations' => ['circle-left', 'circle-right']],
            'disertante-ponente' => ['orientation' => 'landscape', 'background' => '#FFFAF7', 'style' => 'speaker', 'frame_inset' => 6, 'signatures' => 2, 'photo' => true, 'gradients' => 14, 'decorations' => ['speaker-rule']],
        ];
        $definitions = $engine->getInitialTemplateDefinitions();

        $this->assertCount(12, $definitions);
        $this->assertSame(array_keys($expectedDesigns), array_column($definitions, 'slug'));

        foreach ($definitions as $definition) {
            $expected = $expectedDesigns[$definition['slug']];
            $configuration = $engine->normalizeSchema($definition['configuration'], $expected['orientation'], 'letter');
            $elements = $configuration['elements'];
            $page = $configuration['page'];
            $outerFrames = array_values(array_filter($elements, static fn (array $element): bool => ($element['styles']['ornamental_frame_role'] ?? null) === 'outer'));
            $innerFrames = array_values(array_filter($elements, static fn (array $element): bool => ($element['styles']['ornamental_frame_role'] ?? null) === 'inner'));
            $watermarks = array_values(array_filter($elements, static fn (array $element): bool => ($element['type'] ?? null) === 'watermark'));
            $photos = array_values(array_filter($elements, static fn (array $element): bool => ($element['id'] ?? null) === 'preset-'.$definition['slug'].'-photo-frame'));
            $signatures = array_values(array_filter($elements, static fn (array $element): bool => ($element['type'] ?? null) === 'signature_block'));
            $gradients = array_values(array_filter($elements, static fn (array $element): bool => str_contains((string) ($element['id'] ?? ''), 'preset-'.$definition['slug'].'-gradient-')));

            $this->assertSame($expected['orientation'], $definition['orientation'], $definition['slug']);
            $this->assertSame($expected['style'], $configuration['theme'], $definition['slug']);
            $this->assertSame($expected['background'], $page['background_color'], $definition['slug']);
            $this->assertSame('#0b063f', $configuration['primary_color'], $definition['slug']);
            $this->assertSame('#950d1f', $configuration['secondary_color'], $definition['slug']);
            $this->assertSame('none', $configuration['border_style'], $definition['slug']);
            $this->assertSame('elements', $configuration['ornamental_frames_mode'], $definition['slug']);
            $this->assertSame('letter', $page['paper_format'], $definition['slug']);
            $this->assertSame(1, count($outerFrames), $definition['slug']);
            $this->assertSame(1, count($watermarks), $definition['slug']);
            $this->assertSame($expected['photo'], $photos !== [], $definition['slug']);
            $this->assertSame($expected['signatures'], count($signatures), $definition['slug']);
            $this->assertSame($expected['gradients'], count($gradients), $definition['slug']);

            $outer = $outerFrames[0];
            $pageWidth = (float) $page['width_mm'];
            $pageHeight = (float) $page['height_mm'];
            $inset = $expected['frame_inset'];
            $this->assertSame(round($inset / $pageWidth * 100, 4), $outer['x'], $definition['slug']);
            $this->assertSame(round($inset / $pageHeight * 100, 4), $outer['y'], $definition['slug']);
            $this->assertSame(round(($pageWidth - 2 * $inset) / $pageWidth * 100, 4), $outer['width'], $definition['slug']);
            $this->assertSame(round(($pageHeight - 2 * $inset) / $pageHeight * 100, 4), $outer['height'], $definition['slug']);
            $this->assertSame($definition['configuration']['secondary_color'], $outer['styles']['border_color'], $definition['slug']);
            $this->assertSame($expected['style'] === 'double' ? 1.4 : 1.1, $outer['styles']['border_width'], $definition['slug']);
            $this->assertSame('transparent', $outer['styles']['fill'], $definition['slug']);
            $this->assertEquals(2, $outer['z_index'], $definition['slug']);
            $this->assertSame(in_array($expected['style'], ['double', 'elegant', 'honor'], true), $innerFrames !== [], $definition['slug']);
            foreach ($innerFrames as $innerFrame) {
                $this->assertSame('transparent', $innerFrame['styles']['fill'], $definition['slug']);
            }
            $this->assertSame(.035, $watermarks[0]['opacity'], $definition['slug']);
            $this->assertSame('assets/institutional/marca_agua_ft.svg', $watermarks[0]['asset_path'], $definition['slug']);

            foreach ($expected['decorations'] as $decoration) {
                $this->assertNotSame([], array_filter($elements, static fn (array $element): bool => str_contains((string) ($element['id'] ?? ''), 'preset-'.$definition['slug'].'-'.$decoration)), $definition['slug'].' '.$decoration);
            }

            foreach ($elements as $element) {
                if (($element['type'] ?? null) === 'text') {
                    $this->assertSame('DejaVu Serif', $element['styles']['font_family'], $definition['slug']);
                }
            }

            $this->assertSame($expected['style'] === 'speaker' ? 'DejaVu Sans' : 'DejaVu Serif', $configuration['font_family'], $definition['slug']);
        }
    }

    public function test_shape_fills_default_to_white_without_overwriting_explicit_transparency_or_color(): void
    {
        $configuration = app(TemplateEngineService::class)->normalizeSchema([
            'elements' => [
                ['type' => 'shape', 'shape' => 'rectangle', 'styles' => []],
                ['type' => 'shape', 'shape' => 'rectangle', 'styles' => ['fill' => '']],
                ['type' => 'shape', 'shape' => 'rectangle', 'styles' => ['fill' => 'transparent']],
                ['type' => 'shape', 'shape' => 'rectangle', 'styles' => ['fill' => 'none']],
                ['type' => 'shape', 'shape' => 'rectangle', 'styles' => ['fill' => '#000000']],
            ],
        ]);

        $this->assertSame('#ffffff', $configuration['elements'][0]['styles']['fill']);
        $this->assertSame('#ffffff', $configuration['elements'][1]['styles']['fill']);
        $this->assertSame('transparent', $configuration['elements'][2]['styles']['fill']);
        $this->assertSame('none', $configuration['elements'][3]['styles']['fill']);
        $this->assertSame('#000000', $configuration['elements'][4]['styles']['fill']);
    }

    public function test_original_preset_backgrounds_and_frames_render_in_preview_and_pdf(): void
    {
        $engine = app(TemplateEngineService::class);
        $certificate = new Certificate(['certificate_code' => 'TEST-PRESET']);
        $certificate->setRelation('activity', null);

        foreach ($engine->getInitialTemplateDefinitions() as $definition) {
            $configuration = $engine->normalizeSchema($definition['configuration'], $definition['orientation'], 'letter');
            $background = $configuration['page']['background_color'];
            $viewData = [
                'certificate' => $certificate,
                'orientation' => $definition['orientation'],
                'schema' => $configuration,
                'qr_base64' => '',
            ];
            $pdf = view('certificates.templates.canvas', $viewData + [
                'corners_base64' => [],
                'font_metrics' => null,
            ])->render();
            $preview = view('certificates.templates.preview_canvas', $viewData + [
                'template' => (object) ['name' => $definition['name']],
            ])->render();
            $pdfBytes = Pdf::loadHTML($pdf)->output();

            $this->assertStringContainsString('background: '.$background.';', $pdf, $definition['slug']);
            $this->assertStringContainsString('background: '.$background.';', $preview, $definition['slug']);
            $this->assertStringNotContainsString('<div class="frame-outer"></div>', $pdf, $definition['slug']);
            $this->assertStringNotContainsString('inset-2 rounded-sm pointer-events-none z-10', $preview, $definition['slug']);
            $this->assertStringStartsWith('%PDF-', $pdfBytes, $definition['slug']);
        }
    }
}
