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
    /**
     * Schemas shipped in 4e1ae0b, excluding generated asset URLs.
     *
     * @var array<string, string>
     */
    private const LEGACY_SCHEMA_FINGERPRINTS = [
        'institucional-clasica' => '373ec72b0749e695e486f933a9c22ed1a92c0ead2e20e0ca37d143f465ad5da3',
        'institucional-vertical' => 'efed8e5d0615a193578c7fa73445291618bc2680162737cb59aff161a41ea2db',
        'institucional-moderna' => '4d1cf1db82fe945576b04375f1e3bba0bbe1df1209ab1917f9f19482735030b2',
        'academica-elegante' => '126b1fa78103f62746f07cbfb6704605d39fd84fc6cadc3809333ce6c60d262c',
        'academica-honor-vertical' => 'd42c56ae4fef44ead02814bf372404578563b490f8c1ddff5ac6ca96ed798189',
        'seminario-congreso' => 'f2d2dd8ea3af6fe13eeaa9ed42a61696499f3f86b71032eb1c89d4f58ad2d49b',
        'tecnologia-ingenieria-industrial' => '612954fc3138d0abbf9e05a414eca990c97fe3318b36913e21a3c9e4285efc48',
        'tecnologia-telecom-digital' => '853f763c67181689af71e7704eab1a4e177c4e30e74eda2232430e5a64e4b11b',
        'investigacion-iiat' => '4ff13d0b61e8c302807449f6c24c9572b7359192fa361a73807f97544fe4fdbe',
        'postgrado-upg-tecnologia' => 'e843f8098728b6ba34082043251cd38428c1c1e280a1adba8b87ff972f4f6f0d',
        'curso-preuniversitario-cpu' => '82b712de18161f4231e189513877f4f1a511a19610ea0bf72c6e6f2099d073c3',
        'disertante-ponente' => '7310b03507ac43666ff4b8b3335f01e4845555022fb4cfbfb53762f0661d250d',
    ];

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

        $currentSchema = $this->canonicalize($template->configuration);
        if (! $originalFieldsMatch || $currentSchema !== $this->canonicalize($version->design_schema)) {
            return false;
        }

        return $currentSchema === $this->canonicalize($legacyConfiguration)
            || hash_equals(
                self::LEGACY_SCHEMA_FINGERPRINTS[$template->slug] ?? '',
                $this->legacySchemaFingerprint($template->configuration),
            );
    }

    /** @param array<string, mixed> $schema */
    private function legacySchemaFingerprint(array $schema): string
    {
        foreach (array_keys($schema['elements'] ?? []) as $index) {
            unset($schema['elements'][$index]['asset_url']);
        }

        return hash('sha256', json_encode($this->canonicalize($schema), JSON_THROW_ON_ERROR));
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
