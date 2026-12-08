<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\CertificateType;
use App\Models\InstitutionalAsset;
use App\Models\OrganizationalUnit;
use App\Services\CertificateLayoutService;
use App\Services\CertificatePdfService;
use App\Services\QRCodeService;
use App\Services\TemplateEngineService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CertificateTemplateController extends Controller
{
    public function __construct(
        protected TemplateEngineService $templateEngine,
        protected CertificatePdfService $pdfService,
        protected CertificateLayoutService $layoutService
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = CertificateTemplate::visibleTo($user)->select([
            'id', 'name', 'slug', 'category', 'organizational_unit_id', 'description', 'updated_at',
            'orientation', 'view_path', 'background_image', 'configuration', 'current_version',
            'is_active', 'is_default', 'created_by_user_id',
        ])->with(['createdBy', 'organizationalUnit'])->withCount('certificates');

        if ($user->isAdmin() && $request->filled('unit_id')) {
            $query->where('organizational_unit_id', $request->input('unit_id'));
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        $sort = $request->input('sort', 'updated');
        if (! in_array($sort, ['updated', 'name_asc', 'name_desc'], true)) {
            $sort = 'updated';
        }
        match ($sort) {
            'name_asc' => $query->orderBy('name')->orderByDesc('updated_at'),
            'name_desc' => $query->orderByDesc('name')->orderByDesc('updated_at'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };

        $templates = $query->paginate(9)->withQueryString();
        $categories = ['institucional', 'seminario', 'capacitacion', 'reconocimiento', 'disertante', 'aprobacion', 'academica'];
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();

        $paperFormats = $this->templateEngine->paperFormats();

        return view('templates.index', compact('templates', 'categories', 'units', 'paperFormats', 'sort'));
    }

    public function create(Request $request)
    {
        $categories = ['institucional', 'seminario', 'capacitacion', 'reconocimiento', 'disertante', 'aprobacion', 'academica'];
        $initialTemplates = $this->templateEngine->getInitialTemplateDefinitions();
        $existingTemplates = CertificateTemplate::visibleTo($request->user())->active()
            ->select('id', 'name', 'category', 'orientation', 'configuration', 'current_version', 'organizational_unit_id')
            ->orderBy('name')->get();
        $units = OrganizationalUnit::active()->orderBy('name')->get();

        $paperFormats = $this->templateEngine->paperFormats();

        return view('templates.create', compact('categories', 'initialTemplates', 'existingTemplates', 'paperFormats', 'units'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:60'],
            'orientation' => ['required', 'string', 'in:landscape,portrait'],
            'paper_format' => ['nullable', 'string', Rule::in(array_keys($this->templateEngine->paperFormats()))],
            'description' => ['nullable', 'string', 'max:255'],
            'creation_mode' => ['nullable', 'string', 'in:predefined,blank,duplicate'],
            'base_template_slug' => ['required_if:creation_mode,predefined', 'nullable', Rule::in(collect($this->templateEngine->getInitialTemplateDefinitions())->pluck('slug')->all())],
            'source_template_id' => ['required_if:creation_mode,duplicate', 'nullable', 'exists:certificate_templates,id'],
            'organizational_unit_id' => ['nullable', 'exists:organizational_units,id'],
        ]);

        $slug = Str::slug($validated['name']).'-'.Str::lower(Str::random(5));
        $mode = $validated['creation_mode'] ?? 'predefined';
        $configuration = [];
        $description = $validated['description'] ?? null;
        $sourceTemplate = null;
        $orientation = $validated['orientation'];

        if ($mode === 'duplicate' && ! empty($validated['source_template_id'])) {
            $sourceTemplate = CertificateTemplate::findOrFail($validated['source_template_id']);
        }

        $paperFormat = $validated['paper_format'] ?? ($sourceTemplate?->configuration['page']['paper_format'] ?? 'a4');

        if ($mode === 'blank' || ($validated['base_template_slug'] ?? '') === 'blank') {
            $configuration = $this->templateEngine->createBlankSchema($validated['orientation'], $paperFormat);
            $description = $description ?? 'Plantilla creada en lienzo en blanco';
        } elseif ($mode === 'duplicate' && ! empty($validated['source_template_id'])) {
            $source = $sourceTemplate ?? CertificateTemplate::findOrFail($validated['source_template_id']);
            abort_unless($source->canBeDuplicatedBy($request->user()), 403, 'No tiene autorización para duplicar esta plantilla.');
            $configuration = $source->configuration ?? [];
            $description = $description ?? "Duplicada a partir de {$source->name}";
        } else {
            // Predefined base template
            $initialDefs = collect($this->templateEngine->getInitialTemplateDefinitions());
            $baseDef = $initialDefs->firstWhere('slug', $validated['base_template_slug'] ?? 'institucional-clasica')
                ?? $initialDefs->first();
            $configuration = $baseDef['configuration'] ?? [];
            $orientation = $baseDef['orientation'] ?? $orientation;
            $paperFormat = 'letter';
            $description = $description ?? ($baseDef['description'] ?? '');
        }

        $configuration = $this->templateEngine->normalizeSchema($configuration, $orientation, $paperFormat);
        $configuration['layout_version'] ??= CertificateLayoutService::VERSION;

        $unitId = $request->user()->isUnitScoped()
            ? $request->user()->organizational_unit_id
            : ($validated['organizational_unit_id'] ?? null);

        $template = CertificateTemplate::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'category' => $validated['category'],
            'organizational_unit_id' => $unitId,
            'orientation' => $orientation,
            'description' => $description,
            'view_path' => 'certificates.templates.engine',
            'configuration' => $configuration,
            'current_version' => 1,
            'is_active' => true,
            'is_default' => false,
            'created_by_user_id' => $request->user()->id,
        ]);

        $template->versions()->create([
            'version_number' => 1,
            'name' => 'Versión 1.0 (Inicial)',
            'orientation' => $orientation,
            'design_schema' => $configuration,
            'change_summary' => 'Creación inicial de la plantilla',
            'created_by_user_id' => $request->user()->id,
        ]);

        AuditLog::log('template_created', "Plantilla '{$template->name}' creada con versión 1.0", $template);

        return redirect()->route('templates.designer', $template)->with('success', "Plantilla '{$template->name}' creada exitosamente. Ahora puede personalizar cada elemento visual.");
    }

    public function update(Request $request, CertificateTemplate $template): RedirectResponse
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para editar esta plantilla.');

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category' => ['sometimes', 'required', 'string', 'max:60'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($validated !== []) {
            $template->update($validated);
            AuditLog::log('template_updated', "Datos de la plantilla '{$template->name}' actualizados.", $template);
        }

        return redirect()->route('templates.designer', $template)
            ->with('success', 'Datos de la plantilla actualizados.');
    }

    /**
     * Interfaz del Diseñador Visual de Certificados
     */
    public function designer(Request $request, CertificateTemplate $template): View
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'Solo puede diseñar plantillas de su unidad.');

        $template->load('organizationalUnit');
        $availableAssets = InstitutionalAsset::visibleTo($request->user())->active();
        $logos = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_LOGO)->get();
        $signatures = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_SIGNATURE)->get();
        $stamps = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_STAMP)->get();
        $watermarks = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_WATERMARK)->get();
        $backgrounds = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_BACKGROUND)->get();
        $decoratives = (clone $availableAssets)->ofType(InstitutionalAsset::TYPE_DECORATIVE)->get();
        $allAssets = (clone $availableAssets)->get();

        $schema = $this->templateEngine->normalizeSchema(
            $template->configuration ?? [],
            $template->orientation,
            $template->configuration['page']['paper_format'] ?? 'a4',
        );
        $certificateTypes = CertificateType::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'has_score', 'score_scale', 'min_passing_score', 'validity_mode', 'default_validity_years']);
        $layoutPresets = ['landscape' => $this->layoutService->presets('landscape'), 'portrait' => $this->layoutService->presets('portrait')];

        $paperFormats = $this->templateEngine->paperFormats();
        $returnActivity = null;
        if ($request->filled('activity_id')) {
            $returnActivity = Activity::findOrFail($request->integer('activity_id'));
            abort_unless($request->user()->canAccessOrganizationalUnit($returnActivity->organizational_unit_id), 403);
        }

        $designerRevision = $this->designerRevision($template);

        return view('templates.designer', compact('template', 'logos', 'signatures', 'stamps', 'watermarks', 'backgrounds', 'decoratives', 'allAssets', 'schema', 'certificateTypes', 'layoutPresets', 'paperFormats', 'returnActivity', 'designerRevision'));
    }

    /**
     * Guarda la configuración del diseñador y crea una nueva versión si se solicita
     */
    public function updateDesigner(Request $request, CertificateTemplate $template)
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para editar esta plantilla.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:60'],
            'orientation' => ['required', 'string', 'in:landscape,portrait'],
            'paper_format' => ['nullable', 'string', Rule::in(array_keys($this->templateEngine->paperFormats()))],
            'description' => ['nullable', 'string', 'max:255'],
            'schema' => ['nullable', 'array'],
            'schema_json' => ['nullable', 'string'],
            'change_summary' => ['nullable', 'string', 'max:255'],
            'create_new_version' => ['nullable', 'boolean'],
            'autosave' => ['nullable', 'boolean'],
            'expected_revision' => ['nullable', 'string', 'size:64'],
            'return_activity_id' => ['nullable', 'integer', 'exists:activities,id'],
        ]);

        $isAutosave = $request->boolean('autosave');
        if ($isAutosave && (! $request->filled('expected_revision') || $request->boolean('create_new_version'))) {
            throw ValidationException::withMessages([
                'expected_revision' => 'No se pudo validar la revisión actual del diseño.',
            ]);
        }

        $schema = [];
        if (isset($validated['schema_json']) && $validated['schema_json'] !== '') {
            try {
                $schema = json_decode($validated['schema_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages(['schema_json' => 'El diseño enviado no contiene un esquema JSON válido.']);
            }
            if (! is_array($schema)) {
                throw ValidationException::withMessages(['schema_json' => 'El esquema del diseño debe ser un objeto JSON.']);
            }
        } elseif (! empty($validated['schema'])) {
            $schema = $validated['schema'];
        }

        $schema = $this->removeClientAssetBase64($schema);

        $paperFormat = $validated['paper_format'] ?? ($schema['page']['paper_format'] ?? $template->configuration['page']['paper_format'] ?? 'a4');
        $schema = $this->templateEngine->normalizeSchema($schema, $validated['orientation'], $paperFormat);
        $schema['layout_version'] = CertificateLayoutService::VERSION;

        $returnActivity = null;
        if (! empty($validated['return_activity_id'])) {
            $returnActivity = Activity::findOrFail($validated['return_activity_id']);
            abort_unless($request->user()->canAccessOrganizationalUnit($returnActivity->organizational_unit_id), 403);
        }

        $result = DB::transaction(function () use ($request, $template, $validated, $schema, $isAutosave): array {
            $currentTemplate = CertificateTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $expectedRevision = $validated['expected_revision'] ?? null;
            $currentRevision = $this->designerRevision($currentTemplate);

            if ($expectedRevision !== null && ! hash_equals($currentRevision, $expectedRevision)) {
                return ['conflict' => true, 'revision' => $currentRevision];
            }

            $newVersionNumber = $currentTemplate->current_version;
            if (! $isAutosave && ! empty($validated['create_new_version'])) {
                $newVersionNumber++;
            }

            $currentTemplate->update([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'orientation' => $validated['orientation'],
                'description' => $validated['description'] ?? $currentTemplate->description,
                'configuration' => $schema,
                'current_version' => $newVersionNumber,
            ]);

            CertificateTemplateVersion::updateOrCreate(
                [
                    'certificate_template_id' => $currentTemplate->id,
                    'version_number' => $newVersionNumber,
                ],
                [
                    'name' => "Versión {$newVersionNumber}.0",
                    'orientation' => $currentTemplate->orientation,
                    'design_schema' => $schema,
                    'change_summary' => $validated['change_summary'] ?? 'Actualización de diseño visual de la plantilla',
                    'created_by_user_id' => $request->user()->id,
                ]
            );

            $hasRecentAutosaveAudit = ! empty($validated['expected_revision'])
                && AuditLog::query()
                    ->where('action', 'template_updated')
                    ->where('user_id', $request->user()->id)
                    ->where('entity_type', CertificateTemplate::class)
                    ->where('entity_id', $currentTemplate->id)
                    ->where('created_at', '>=', now()->subMinutes(5))
                    ->exists();

            if (! $isAutosave && ! $hasRecentAutosaveAudit) {
                AuditLog::log(
                    'template_updated',
                    "Plantilla '{$currentTemplate->name}' actualizada a versión {$newVersionNumber}.0",
                    $currentTemplate
                );
            }

            return [
                'conflict' => false,
                'template' => $currentTemplate,
                'version' => $newVersionNumber,
                'revision' => $this->designerRevision($currentTemplate),
            ];
        });

        if ($result['conflict']) {
            $message = 'La plantilla cambió en el servidor. Se conservaron los cambios locales; recarga el diseñador antes de volver a guardar.';

            if ($isAutosave) {
                return response()->json(['message' => $message, 'revision' => $result['revision']], 409);
            }

            return back()->withInput()->with('error', $message);
        }

        if ($isAutosave) {
            return response()->json([
                'revision' => $result['revision'],
                'version' => $result['version'],
            ]);
        }

        $savedTemplate = $result['template'];
        $newVersionNumber = $result['version'];
        if ($returnActivity) {
            return redirect()->route('activities.certificate-preview', ['activity' => $returnActivity, 'template_id' => $savedTemplate->id])
                ->with('success', 'Diseño de la plantilla guardado. Puede generar una nueva vista previa.');
        }

        return back()->with('success', "Diseño de la plantilla guardado exitosamente (Versión {$newVersionNumber}.0).");
    }

    /**
     * @param  array<mixed>  $schema
     * @return array<mixed>
     */
    private function removeClientAssetBase64(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if ($key === 'asset_base64') {
                unset($schema[$key]);
            } elseif (is_array($value)) {
                $schema[$key] = $this->removeClientAssetBase64($value);
            }
        }

        return $schema;
    }

    /**
     * Creates a stable optimistic-concurrency token from the editable template state.
     */
    private function designerRevision(CertificateTemplate $template): string
    {
        $state = [
            'name' => $template->name,
            'category' => $template->category,
            'orientation' => $template->orientation,
            'description' => $template->description,
            'configuration' => $this->sortRevisionData($template->configuration ?? []),
            'current_version' => $template->current_version,
        ];

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Sorts object keys without changing ordered schema lists.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function sortRevisionData(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortRevisionData($item);
            }
        }

        return $value;
    }

    /**
     * Duplicación de Plantilla
     */
    public function duplicate(Request $request, CertificateTemplate $template)
    {
        abort_unless($template->canBeDuplicatedBy($request->user()), 403, 'No tiene autorización para duplicar esta plantilla.');

        $newName = $request->input('name', "Copia de {$template->name}");
        $newTemplate = $template->duplicate($newName, $request->user());

        AuditLog::log(
            'template_duplicated',
            "Plantilla '{$template->name}' duplicada como '{$newTemplate->name}'",
            $newTemplate
        );

        return redirect()->route('templates.designer', $newTemplate)
            ->with('success', "Plantilla duplicada exitosamente como '{$newTemplate->name}'.");
    }

    /**
     * Alternar estado Activa/Inactiva
     */
    public function toggleStatus(Request $request, CertificateTemplate $template)
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para modificar el estado de esta plantilla.');

        $template->is_active = ! $template->is_active;
        $template->save();

        AuditLog::log(
            'template_updated',
            "Estado de plantilla '{$template->name}' cambiado a ".($template->is_active ? 'Activa' : 'Inactiva'),
            $template
        );

        return back()->with('success', 'Estado de la plantilla actualizado.');
    }

    /**
     * Establecer como predeterminada
     */
    public function setDefault(Request $request, CertificateTemplate $template)
    {
        if (! $request->user()->isAdmin()) {
            abort(403, 'Solo el Administrador Central puede definir la plantilla predeterminada institucional.');
        }

        CertificateTemplate::where('id', '!=', $template->id)->update(['is_default' => false]);
        $template->is_default = true;
        $template->save();

        AuditLog::log(
            'template_updated',
            "Plantilla '{$template->name}' configurada como predeterminada institucional",
            $template
        );

        return back()->with('success', "La plantilla '{$template->name}' es ahora la predeterminada del sistema.");
    }

    /**
     * Eliminar plantilla (Solo si no tiene certificados emitidos)
     */
    public function destroy(Request $request, CertificateTemplate $template)
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para eliminar esta plantilla.');

        if ($template->certificates()->count() > 0) {
            return back()->with('error', "No se puede eliminar la plantilla '{$template->name}' porque ya existen certificados institucionales emitidos con ella. Para no utilizarla en el futuro, puede desactivarla.");
        }

        $name = $template->name;
        $template->delete();

        AuditLog::log('template_deleted', "Plantilla '{$name}' eliminada del sistema", null);

        return redirect()->route('templates.index')->with('success', "Plantilla '{$name}' eliminada correctamente.");
    }

    /**
     * Redirige la visualización REST de plantilla al Diseñador Visual
     */
    public function show(Request $request, CertificateTemplate $template): RedirectResponse
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para abrir esta plantilla en el diseñador.');

        return redirect()->route('templates.designer', $template);
    }

    /**
     * Redirige la edición REST de plantilla al Diseñador Visual
     */
    public function edit(Request $request, CertificateTemplate $template): RedirectResponse
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para editar esta plantilla.');

        return redirect()->route('templates.designer', $template);
    }

    /**
     * Genera la previsualización oficial en PDF de la plantilla con datos de prueba
     */
    public function previewPdf(Request $request, CertificateTemplate $template): Response
    {
        abort_unless($template->isVisibleTo($request->user()), 403, 'No tiene autorización para ver esta plantilla.');

        $rules = [
            'certificate_type_id' => ['nullable', 'integer', 'exists:certificate_types,id'],
            'score' => ['nullable', 'numeric', 'between:0,100'],
            'score_label' => ['nullable', 'string', 'max:255'],
            'validity_type' => ['nullable', 'string', 'in:permanent,years,custom'],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
            'expiration_date' => ['required_if:validity_type,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'beneficiary_registration_number' => ['nullable', 'string', 'max:80'],
        ];
        if ($request->isMethod('post')) {
            $rules['schema_json'] = ['required', 'string', 'max:2000000'];
        }

        $startedAt = hrtime(true);
        $sample = $request->validate($rules);
        $previewTemplate = $template;
        if ($request->isMethod('post')) {
            try {
                $submittedSchema = json_decode($sample['schema_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages(['schema_json' => 'El diseño enviado no contiene un esquema JSON válido.']);
            }

            if (! is_array($submittedSchema) || ! is_array($submittedSchema['elements'] ?? null)) {
                throw ValidationException::withMessages(['schema_json' => 'El esquema del diseño no contiene una lista de elementos válida.']);
            }

            $page = $submittedSchema['page'] ?? null;
            if (! is_array($page)) {
                throw ValidationException::withMessages(['schema_json' => 'El esquema del diseño no contiene una página válida.']);
            }

            $orientation = $page['orientation'] ?? null;
            $paperFormat = $page['paper_format'] ?? null;
            if (! in_array($orientation, ['landscape', 'portrait'], true)) {
                throw ValidationException::withMessages(['schema_json' => 'Selecciona una orientación válida para el diseño.']);
            }
            if (! is_string($paperFormat) || ! array_key_exists($paperFormat, $this->templateEngine->paperFormats())) {
                throw ValidationException::withMessages(['schema_json' => 'Selecciona un tamaño de papel válido para el diseño.']);
            }

            $submittedSchema = $this->templateEngine->normalizeSchema($submittedSchema, $orientation, $paperFormat);
            $submittedSchema['layout_version'] = CertificateLayoutService::VERSION;
            $previewTemplate = clone $template;
            $previewTemplate->setAttribute('configuration', $submittedSchema);
            $previewTemplate->setAttribute('orientation', $orientation);
        } else {
            $configuration = $template->configuration ?? [];
            $orientation = $template->orientation;
            $paperFormat = $configuration['page']['paper_format'] ?? 'a4';
            $configuration = $this->templateEngine->normalizeSchema($configuration, $orientation, $paperFormat);
            $configuration['layout_version'] = CertificateLayoutService::VERSION;
            $previewTemplate = clone $template;
            $previewTemplate->setAttribute('configuration', $configuration);
            $previewTemplate->setAttribute('orientation', $orientation);
        }

        $type = isset($sample['certificate_type_id'])
            ? CertificateType::where('is_active', true)->findOrFail($sample['certificate_type_id'])
            : (CertificateType::where('is_active', true)->orderBy('name')->first() ?? new CertificateType(['name' => 'Certificado', 'has_score' => false]));
        $issueDate = Carbon::parse($sample['issue_date'] ?? now()->toDateString());
        $validityType = $sample['validity_type'] ?? $type->validity_mode ?? CertificateType::VALIDITY_YEARS;
        if ($validityType === CertificateType::VALIDITY_CUSTOM && empty($sample['expiration_date'])) {
            throw ValidationException::withMessages(['expiration_date' => 'Indica la fecha de vencimiento de la muestra.']);
        }
        $expirationDate = match ($validityType) {
            CertificateType::VALIDITY_PERMANENT => null,
            CertificateType::VALIDITY_CUSTOM => $sample['expiration_date'] ?? null,
            default => $issueDate->copy()->addYears($type->default_validity_years ?? 3)->toDateString(),
        };
        $score = $type->has_score
            ? (array_key_exists('score', $sample) ? $sample['score'] : 92.5)
            : null;

        $beneficiary = new Beneficiary([
            'first_name' => 'Rodrigo',
            'last_name' => 'Quispe Mamani',
            'academic_title' => 'Univ.',
            'document_type' => 'CI',
            'document_number' => '8493021',
            'document_expedition' => 'LP',
            'email' => 'rodrigo.quispe@example.edu.bo',
        ]);
        $activity = new Activity([
            'name' => 'Seminario Internacional de Inteligencia Artificial y Ciencia de Datos',
            'activity_type' => 'Seminario',
            'start_date' => $issueDate->copy()->subDays(5),
            'end_date' => $issueDate,
            'academic_hours' => 40,
            'location' => 'Paraninfo Universitario',
            'responsible_authority' => 'Dr. Carlos Mendoza Fernández',
        ]);
        $dummyCertificate = new Certificate([
            'certificate_code' => 'DEMO-PREVIEW-2026',
            'verification_token' => 'sample-preview-token',
            'issue_date' => $issueDate->toDateString(),
            'expiration_date' => $expirationDate,
            'validity_type' => $validityType,
            'score' => $score,
            'score_label' => $type->has_score ? ($sample['score_label'] ?? null) : null,
            'certificate_template_id' => $previewTemplate->id,
            'status' => Certificate::STATUS_VIGENTE,
        ]);
        $dummyCertificate->setRelation('beneficiary', $beneficiary);
        $dummyCertificate->setRelation('activity', $activity);
        $dummyCertificate->setRelation('certificateType', $type);
        $dummyCertificate->setRelation('certificateTemplate', $previewTemplate);
        $dummyCertificate->setAttribute('custom_fields_data', [
            'beneficiary_registration_number' => $sample['beneficiary_registration_number'] ?? '',
        ]);

        $preparationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $generationStartedAt = hrtime(true);
        $pdf = $this->pdfService->render($dummyCertificate);
        if ($request->isMethod('post')) {
            $bytes = $pdf->output();
            $generationMs = (hrtime(true) - $generationStartedAt) / 1_000_000;

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="vista-previa-'.$template->slug.'.pdf"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Server-Timing' => sprintf('preparation;dur=%.2f, generation;dur=%.2f', $preparationMs, $generationMs),
            ]);
        }

        return $pdf->stream("vista-previa-{$template->slug}.pdf");
    }

    /**
     * Previsualización instantánea en vivo de la plantilla con datos de muestra
     */
    public function livePreview(Request $request, CertificateTemplate $template)
    {
        abort_unless($template->canBeManagedBy($request->user()), 403, 'No tiene autorización para previsualizar esta plantilla.');

        $schema = $request->input('schema') ? json_decode($request->input('schema'), true) : ($template->configuration ?? []);
        $orientation = $request->input('orientation', $template->orientation ?? 'landscape');
        $paperFormat = $request->input('paper_format', $schema['page']['paper_format'] ?? $template->configuration['page']['paper_format'] ?? 'a4');
        $schema = $this->templateEngine->normalizeSchema($schema, $orientation, $paperFormat);

        $sampleCertificate = (object) $this->createSampleCertificateData($template, $schema);
        $qrService = app(QRCodeService::class);
        $qrBase64 = $qrService->generateBase64Svg(url('/verificar/DEMO-PREVIEW-2026'), 160);

        // Interpolar textos dinámicos en los elementos del esquema para previsualización fidedigna
        if (! empty($schema['elements']) && is_array($schema['elements'])) {
            $context = [
                'beneficiary' => [
                    'name' => $sampleCertificate->beneficiary_name,
                    'full_name' => $sampleCertificate->beneficiary_full_name,
                    'academic_title' => $sampleCertificate->beneficiary_academic_title,
                    'document' => $sampleCertificate->beneficiary_document,
                ],
                'registration_number' => $sampleCertificate->beneficiary_registration_number,
                'activity' => [
                    'name' => $sampleCertificate->activity_name,
                    'hours' => $sampleCertificate->academic_hours,
                    'dates' => $sampleCertificate->date_range,
                    'type' => $sampleCertificate->activity_type,
                    'location' => $sampleCertificate->location,
                    'authority' => $sampleCertificate->authority_name,
                ],
                'certificate' => [
                    'code' => $sampleCertificate->certificate_code,
                    'issue_date' => $sampleCertificate->issue_date,
                    'expiration_date' => $sampleCertificate->expiration_date,
                    'type' => $sampleCertificate->certificate_type,
                ],
            ];

            foreach ($schema['elements'] as &$el) {
                if (in_array($el['type'] ?? '', TemplateEngineService::TEXT_ELEMENT_TYPES, true) && ! empty($el['content'])) {
                    $el['resolved_content'] = $this->templateEngine->interpolateElement($el, $context);
                }
            }
            unset($el);
        }

        return view('certificates.templates.preview_canvas', [
            'template' => $template,
            'schema' => $schema,
            'certificate' => $sampleCertificate,
            'orientation' => $orientation,
            'paper_format' => $paperFormat,
            'qr_base64' => $qrBase64,
        ]);
    }

    /**
     * Genera datos simulados ricos para previsualización fidedigna
     */
    protected function createSampleCertificateData(CertificateTemplate $template, array $schema): array
    {
        return [
            'certificate_code' => 'CERT-2026-000042',
            'issue_date' => now()->translatedFormat('d \d\e F \d\e Y'),
            'expiration_date' => now()->addYears(3)->translatedFormat('d \d\e F \d\e Y'),
            'beneficiary_name' => 'Univ. Rodrigo Quispe Mamani',
            'beneficiary_full_name' => 'Rodrigo Quispe Mamani',
            'beneficiary_academic_title' => 'Univ.',
            'beneficiary_document' => 'CI: 8493021 LP',
            'beneficiary_registration_number' => '2026-08493021',
            'activity_name' => 'Seminario Internacional de Inteligencia Artificial y Ciencia de Datos',
            'activity_type' => 'Seminario',
            'academic_hours' => 40,
            'date_range' => 'Del 15 al 20 de Septiembre de 2026',
            'location' => 'Paraninfo Universitario - La Paz, Bolivia',
            'certificate_type' => 'ASISTENCIA Y APROBACIÓN',
            'authority_name' => 'Dr. Carlos Mendoza Fernández',
            'authority_position' => 'Vicedecano de Facultad',
        ];
    }
}
