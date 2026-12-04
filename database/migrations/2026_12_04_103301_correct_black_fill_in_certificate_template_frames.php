<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHANGE_SUMMARY = 'Corrección de relleno predeterminado en marcos y fondos.';

    public function up(): void
    {
        DB::table('certificate_templates')
            ->orderBy('id')
            ->get(['id', 'name', 'orientation', 'configuration', 'current_version', 'created_by_user_id'])
            ->each(function (object $template): void {
                $configuration = json_decode((string) $template->configuration, true);

                if (! is_array($configuration) || ! $this->correctTargetFills($configuration)) {
                    return;
                }

                $latestVersion = (int) DB::table('certificate_template_versions')
                    ->where('certificate_template_id', $template->id)
                    ->max('version_number');
                $nextVersion = max((int) $template->current_version, $latestVersion) + 1;
                $schemaJson = json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

                DB::transaction(function () use ($template, $nextVersion, $schemaJson): void {
                    DB::table('certificate_templates')
                        ->where('id', $template->id)
                        ->update([
                            'configuration' => $schemaJson,
                            'current_version' => $nextVersion,
                            'updated_at' => now(),
                        ]);

                    DB::table('certificate_template_versions')->insert([
                        'certificate_template_id' => $template->id,
                        'version_number' => $nextVersion,
                        'name' => "Versión {$nextVersion}.0 (Corrección de relleno)",
                        'orientation' => $template->orientation,
                        'design_schema' => $schemaJson,
                        'change_summary' => self::CHANGE_SUMMARY,
                        'created_by_user_id' => $template->created_by_user_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
            });
    }

    public function down(): void
    {
        // Keep versioned template data and certificate references intact on rollback.
    }

    /**
     * @param  array<string, mixed>  $configuration
     */
    private function correctTargetFills(array &$configuration): bool
    {
        $changed = false;

        if (! is_array($configuration['elements'] ?? null)) {
            return false;
        }

        foreach ($configuration['elements'] as &$element) {
            if (! is_array($element)) {
                continue;
            }

            $styles = is_array($element['styles'] ?? null) ? $element['styles'] : [];
            $styleFill = is_string($styles['fill'] ?? null) ? mb_strtolower(trim($styles['fill'])) : '';
            $elementFill = is_string($element['fill'] ?? null) ? mb_strtolower(trim($element['fill'])) : '';

            if ($styleFill !== '#000000' && $elementFill !== '#000000') {
                continue;
            }

            $frameRole = $styles['ornamental_frame_role'] ?? $element['ornamental_frame_role'] ?? null;
            $elementName = mb_strtolower(trim((string) ($element['name'] ?? '')));
            $isFrame = in_array($frameRole, ['outer', 'inner'], true)
                || in_array($elementName, ['marco exterior', 'filete interior'], true);
            $isFullCanvas = in_array($element['type'] ?? '', ['shape', 'band', 'rectangle', 'ellipse', 'background'], true)
                && (float) ($element['x'] ?? 1000) <= 1
                && (float) ($element['y'] ?? 1000) <= 1
                && (float) ($element['width'] ?? 0) >= 99
                && (float) ($element['height'] ?? 0) >= 99;

            if (! $isFrame && ! $isFullCanvas) {
                continue;
            }

            $replacement = $isFrame ? 'transparent' : '#ffffff';

            if ($styleFill === '#000000') {
                $styles['fill'] = $replacement;
                $element['styles'] = $styles;
            }

            if ($elementFill === '#000000') {
                $element['fill'] = $replacement;
            }

            $changed = true;
        }
        unset($element);

        return $changed;
    }
};
