<?php

namespace Database\Seeders;

use App\Models\CertificateTemplate;
use App\Models\User;
use App\Services\CertificateLayoutService;
use App\Services\TemplateEngineService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CertificateTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::first();
        $engine = app(TemplateEngineService::class);
        $layouts = app(CertificateLayoutService::class);
        $legacyTemplates = collect($engine->getLegacyTemplateDefinitions())->keyBy('slug');

        foreach ($engine->getInitialTemplateDefinitions() as $index => $definition) {
            $orientation = $definition['orientation'];
            $configuration = $engine->normalizeSchema($definition['configuration'], $orientation, 'letter');
            $defaults = [
                'name' => $definition['name'],
                'category' => $definition['category'],
                'orientation' => $orientation,
                'description' => $definition['description'],
                'view_path' => $definition['view_path'] ?? 'certificates.templates.engine',
                'configuration' => $configuration,
                'current_version' => 1,
                'is_active' => true,
                'is_default' => $index === 0,
                'created_by_user_id' => $admin?->id,
            ];

            $template = CertificateTemplate::firstOrCreate(['slug' => $definition['slug']], $defaults);

            if ($template->wasRecentlyCreated) {
                $template->versions()->create([
                    'version_number' => 1,
                    'name' => 'Versión 1.0 (Lanzamiento Oficial)',
                    'orientation' => $orientation,
                    'design_schema' => $configuration,
                    'change_summary' => 'Plantilla inicial institucional renovada',
                    'created_by_user_id' => $admin?->id,
                ]);

                continue;
            }

            if ($this->isUntouchedRevisionTwoPreset($template, $definition, $index)) {
                $nextVersion = $template->current_version + 1;
                if ($template->versions()->where('version_number', $nextVersion)->exists()) {
                    continue;
                }

                DB::transaction(function () use ($template, $configuration, $orientation, $definition, $admin, $nextVersion): void {
                    $template->update([
                        'orientation' => $orientation,
                        'description' => $definition['description'],
                        'configuration' => $configuration,
                        'current_version' => $nextVersion,
                    ]);

                    $template->versions()->create([
                        'version_number' => $nextVersion,
                        'name' => "Versión {$nextVersion}.0 (Ajuste de composición)",
                        'orientation' => $orientation,
                        'design_schema' => $configuration,
                        'change_summary' => 'Ajuste de dimensiones y distribución institucional; se conserva el historial previo.',
                        'created_by_user_id' => $admin?->id,
                    ]);
                });

                continue;
            }

            $legacyDefinition = $legacyTemplates->get($definition['slug']);
            if (! $legacyDefinition || ! $this->isUntouchedLegacyPreset($template, $legacyDefinition, $index, $engine, $layouts)) {
                continue;
            }

            $nextVersion = $template->current_version + 1;
            if ($template->versions()->where('version_number', $nextVersion)->exists()) {
                continue;
            }

            DB::transaction(function () use ($template, $configuration, $orientation, $definition, $admin, $nextVersion): void {
                $template->update([
                    'orientation' => $orientation,
                    'description' => $definition['description'],
                    'configuration' => $configuration,
                    'current_version' => $nextVersion,
                ]);

                $template->versions()->create([
                    'version_number' => $nextVersion,
                    'name' => "Versión {$nextVersion}.0 (Renovación visual)",
                    'orientation' => $orientation,
                    'design_schema' => $configuration,
                    'change_summary' => 'Renovación visual de plantilla institucional; se conserva el historial previo.',
                    'created_by_user_id' => $admin?->id,
                ]);
            });
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function isUntouchedRevisionTwoPreset(CertificateTemplate $template, array $definition, int $index): bool
    {
        if ($template->current_version !== 2 || $template->organizational_unit_id !== null) {
            return false;
        }

        $version = $template->versions()->where('version_number', 2)->first();
        if (! $version || $version->change_summary !== 'Renovación visual de plantilla institucional; se conserva el historial previo.') {
            return false;
        }

        $expectedOrientation = $definition['orientation'];
        $originalFieldsMatch = $template->name === $definition['name']
            && $template->category === $definition['category']
            && $template->orientation === $expectedOrientation
            && $template->description === $definition['description']
            && $template->view_path === ($definition['view_path'] ?? 'certificates.templates.engine')
            && $template->is_active === true
            && $template->is_default === ($index === 0)
            && $version->orientation === $expectedOrientation;

        return $originalFieldsMatch
            && ($template->configuration['preset_revision'] ?? null) === 2
            && $this->canonicalize($template->configuration) === $this->canonicalize($version->design_schema);
    }

    /**
     * @param  array<string, mixed>  $legacyDefinition
     */
    private function isUntouchedLegacyPreset(
        CertificateTemplate $template,
        array $legacyDefinition,
        int $index,
        TemplateEngineService $engine,
        CertificateLayoutService $layouts,
    ): bool {
        if ($template->current_version !== 1 || $template->organizational_unit_id !== null) {
            return false;
        }

        $orientation = $legacyDefinition['orientation'] ?? 'landscape';
        $legacyConfiguration = $layouts->improve(
            $engine->normalizeSchema($legacyDefinition['configuration'], $orientation),
            $orientation,
        );
        $version = $template->versions()->where('version_number', 1)->first();

        if (! $version || $version->change_summary !== 'Plantilla inicial institucional preconfigurada para el Vicedecanato') {
            return false;
        }

        $originalFieldsMatch = $template->name === $legacyDefinition['name']
            && $template->category === $legacyDefinition['category']
            && $template->orientation === $orientation
            && $template->description === $legacyDefinition['description']
            && $template->view_path === ($legacyDefinition['view_path'] ?? 'certificates.templates.engine')
            && $template->is_active === true
            && $template->is_default === ($index === 0);

        return $originalFieldsMatch
            && $this->canonicalize($template->configuration) === $this->canonicalize($legacyConfiguration)
            && $this->canonicalize($version->design_schema) === $this->canonicalize($legacyConfiguration);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            if (is_int($value) || is_float($value)) {
                return ['numeric' => (string) $value];
            }

            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
