<?php

namespace Tests\Unit;

use App\Services\PaperSizeService;
use Tests\TestCase;

class PaperSizeServiceTest extends TestCase
{
    public function test_supported_papers_resolve_exact_dimensions_in_both_orientations(): void
    {
        $service = app(PaperSizeService::class);
        $expected = [
            'a4' => [210.0, 297.0],
            'letter' => [215.9, 279.4],
            'oficio' => [216.0, 330.0],
            'legal' => [215.9, 355.6],
        ];

        foreach ($expected as $format => [$portraitWidth, $portraitHeight]) {
            $portrait = $service->resolve($format, 'portrait');
            $landscape = $service->resolve($format, 'landscape');

            $this->assertSame($format, $portrait['paper_format']);
            $this->assertSame('portrait', $portrait['orientation']);
            $this->assertSame($portraitWidth, $portrait['width_mm']);
            $this->assertSame($portraitHeight, $portrait['height_mm']);
            $this->assertSame($portraitHeight, $landscape['width_mm']);
            $this->assertSame($portraitWidth, $landscape['height_mm']);
        }
    }

    public function test_legacy_page_without_format_uses_a4_dimensions_and_discards_custom_dimensions(): void
    {
        $page = app(PaperSizeService::class)->normalizePage([
            'width_mm' => 500,
            'height_mm' => 400,
        ], 'portrait');

        $this->assertSame('a4', $page['paper_format']);
        $this->assertSame('portrait', $page['orientation']);
        $this->assertSame(210.0, $page['width_mm']);
        $this->assertSame(297.0, $page['height_mm']);
    }
}
