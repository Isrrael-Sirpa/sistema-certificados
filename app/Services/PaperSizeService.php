<?php

namespace App\Services;

class PaperSizeService
{
    /** @var array<string, array{name: string, width_mm: float, height_mm: float}> */
    public const FORMATS = [
        'a4' => ['name' => 'A4', 'width_mm' => 210.0, 'height_mm' => 297.0],
        'letter' => ['name' => 'Carta', 'width_mm' => 215.9, 'height_mm' => 279.4],
        'oficio' => ['name' => 'Oficio', 'width_mm' => 216.0, 'height_mm' => 330.0],
        'legal' => ['name' => 'Legal', 'width_mm' => 215.9, 'height_mm' => 355.6],
    ];

    /**
     * @return array{paper_format: string, orientation: string, width_mm: float, height_mm: float}
     */
    public function resolve(?string $paperFormat, ?string $orientation): array
    {
        $paperFormat = isset(self::FORMATS[$paperFormat ?? '']) ? $paperFormat : 'a4';
        $orientation = $orientation === 'portrait' ? 'portrait' : 'landscape';
        $format = self::FORMATS[$paperFormat];
        $isPortrait = $orientation === 'portrait';

        return [
            'paper_format' => $paperFormat,
            'orientation' => $orientation,
            'width_mm' => $isPortrait ? $format['width_mm'] : $format['height_mm'],
            'height_mm' => $isPortrait ? $format['height_mm'] : $format['width_mm'],
        ];
    }

    /** @return array<string, array{name: string, width_mm: float, height_mm: float}> */
    public function formats(): array
    {
        return self::FORMATS;
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public function normalizePage(array $page, ?string $orientation = null, ?string $paperFormat = null): array
    {
        $resolved = $this->resolve(
            $paperFormat ?? ($page['paper_format'] ?? null),
            $orientation ?? ($page['orientation'] ?? null),
        );

        return array_merge($page, $resolved);
    }
}
