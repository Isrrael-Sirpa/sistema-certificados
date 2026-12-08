<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityCertificateConfig;
use App\Models\ActivityParticipant;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\InstitutionalAsset;
use App\Models\OrganizationalUnit;
use App\Services\BeneficiaryImportService;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use App\Services\CertificateSnapshotService;
use App\Services\PaperSizeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Activity::with(['organizationalUnit', 'allowedUnits'])->withCount('certificates');

        if ($user->isUnitScoped()) {
            $query->where('organizational_unit_id', $user->organizational_unit_id);
        } elseif ($request->filled('unit_id')) {
            $query->where('organizational_unit_id', $request->input('unit_id'));
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('resolution_number', 'like', "%{$search}%");
            });
        }

        if ($type = $request->input('activity_type')) {
            $query->where('activity_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $activities = $query->orderBy('start_date', 'desc')->paginate(12)->withQueryString();
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();

        return view('activities.index', compact('activities', 'units'));
    }

    public function create(Request $request, PaperSizeService $paperSizeService)
    {
        $user = $request->user();
        if (! $user->isUnitActive()) {
            abort(403, 'Su carrera o departamento se encuentra desactivado temporalmente. No es posible crear nuevas actividades.');
        }

        $types = CertificateType::where('is_active', true)->get();
        $templates = CertificateTemplate::select(['id', 'name', 'category', 'orientation', 'organizational_unit_id', 'current_version', 'is_default'])
            ->where('is_active', true)
            ->when($user->isUnitScoped(), fn ($query) => $query->forUnit($user->organizational_unit_id))
            ->with('organizationalUnit:id,name')->orderBy('id')->get();
        $designs = CertificateTemplate::whereKey($templates->modelKeys())->get(['id', 'configuration'])->keyBy('id');
        foreach ($templates as $template) {
            $template->setAttribute('configuration', $designs->get($template->id)?->configuration ?? []);
        }
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();
        $organizerOptions = $user->isAdmin() ? $units : collect();
        $assignedUnit = $units->find($user->organizational_unit_id);
        $organizerUnit = $user->isAdmin()
            ? $organizerOptions->find(filter_var(old('organizational_unit_id', ($assignedUnit ?? $units->first())?->id), FILTER_VALIDATE_INT))
            : $assignedUnit;

        $paperFormats = $paperSizeService->formats();

        return view('activities.create', compact('types', 'templates', 'units', 'organizerOptions', 'organizerUnit', 'paperFormats'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user->isUnitActive()) {
            abort(403, 'Su carrera o departamento se encuentra desactivado temporalmente. No es posible registrar nuevas actividades.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'activity_type' => ['required', 'string', 'max:80'],
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'min_passing_score' => ['nullable', 'numeric', 'decimal:0,2', 'between:51,100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'academic_hours' => ['required', 'integer', 'min:0', 'max:1000'],
            'requires_payment' => ['required', 'boolean'],
            'cost_amount' => [Rule::excludeIf(fn (): bool => ! $request->boolean('requires_payment')), Rule::requiredIf(fn (): bool => $request->boolean('requires_payment')), 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'resolution_number' => ['nullable', 'string', 'max:100'],
            'custom_title' => ['nullable', 'string', 'max:255'],
            'modality' => ['nullable', 'in:Presencial,Virtual,Semipresencial'],
            'resolution_document' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
            'remove_resolution_document' => ['sometimes', 'boolean'],
            'target_audience_mode' => ['nullable', 'string', 'in:own_unit,all_faculty,specific_units'],
            'allowed_unit_ids' => ['nullable', 'array'],
            'allowed_unit_ids.*' => ['exists:organizational_units,id'],
            'organizational_unit_id' => [Rule::excludeIf(! $user->isAdmin()), 'nullable', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
            'location' => ['nullable', 'string', 'max:255'],
            'responsible_authority' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', 'in:activa,finalizada,cancelada'],

            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'validity_mode' => ['nullable', 'string', 'in:permanent,temporal,custom'],
            'validity_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'show_score_on_pdf' => ['nullable', 'boolean'],
            'show_score_on_portal' => ['nullable', 'boolean'],
        ]);

        $this->validateActivityPassingScore($validated);

        $activityData = collect($validated)->only([
            'name', 'description', 'activity_type', 'certificate_type_id', 'min_passing_score',
            'start_date', 'end_date', 'academic_hours', 'resolution_number',
            'location', 'responsible_authority', 'status',
        ])->toArray();

        $activityData['requires_payment'] = $request->boolean('requires_payment');
        $activityData['cost_amount'] = $activityData['requires_payment'] ? $validated['cost_amount'] : '0.00';

        $activityData['organizational_unit_id'] = $validated['organizational_unit_id']
            ?? ($user->organizationalUnit?->is_active ? $user->organizational_unit_id : null);
        $activityData['organizer'] = OrganizationalUnit::find($activityData['organizational_unit_id'])?->name;
        $activityData['target_audience_mode'] = $validated['target_audience_mode']
            ?? ($activityData['organizational_unit_id'] ? Activity::AUDIENCE_OWN_UNIT : Activity::AUDIENCE_ALL_FACULTY);

        $activity = Activity::create($activityData);
        if ($request->hasFile('resolution_document')) {
            $documentPath = $request->file('resolution_document')->store('activity-resolutions/'.$activity->id, 'local');
            abort_unless(is_string($documentPath), 500, 'No fue posible almacenar el documento de resolución.');
            $activity->update([
                'resolution_document_path' => $documentPath,
                'resolution_document_name' => basename(str_replace('\\', '/', $request->file('resolution_document')->getClientOriginalName())),
            ]);
        }

        if ($activity->target_audience_mode === Activity::AUDIENCE_SPECIFIC_UNITS) {
            $activity->allowedUnits()->sync(collect($validated['allowed_unit_ids'] ?? [])
                ->push($activity->organizational_unit_id)
                ->filter()
                ->unique()
                ->values()
                ->all());
        }

        if ($activity->certificate_type_id || ! empty($validated['certificate_template_id']) || ! empty($validated['validity_mode']) || ! empty($validated['custom_title']) || ! empty($validated['modality'])) {
            $certType = $activity->certificateType;
            $validityMode = $validated['validity_mode'] ?? ($certType?->validity_mode ?? 'temporal');
            $validityYears = isset($validated['validity_years'])
                ? (int) $validated['validity_years']
                : ($certType?->default_validity_years ?? 3);

            ActivityCertificateConfig::create([
                'activity_id' => $activity->id,
                'certificate_template_id' => $validated['certificate_template_id'] ?? null,
                'validity_mode' => $validityMode,
                'validity_years' => $validityYears,
                'show_score_on_pdf' => $request->boolean('show_score_on_pdf', true),
                'show_score_on_portal' => $request->boolean('show_score_on_portal', true),
                'custom_title' => $validated['custom_title'] ?? null,
                'custom_fields_schema' => array_filter([
                    'modalidad' => $validated['modality'] ?? null,
                ], fn ($value): bool => $value !== null),
            ]);
        }

        AuditLog::log('activity_created', "Actividad '{$activity->name}' registrada", $activity);

        return redirect()->route('activities.show', $activity)->with('success', 'Actividad registrada exitosamente.');
    }

    public function show(Request $request, Activity $activity, PaperSizeService $paperSizeService)
    {
        if ($request->user()->isUnitScoped() && $activity->organizational_unit_id !== $request->user()->organizational_unit_id) {
            abort(403, 'No tiene autorización para visualizar actividades de otra carrera o unidad.');
        }

        $activity->load([
            'organizationalUnit',
            'allowedUnits',
            'certificateConfig.template',
            'certificates' => function ($q) {
                $q->forListing()->with(['beneficiary', 'certificateType', 'certificateTemplate:id,name', 'organizationalUnit'])->latest('id');
            },
            'participants' => function ($q) {
                $q->with('primaryOrganizationalUnit')->orderBy('last_name')->orderBy('first_name');
            },
        ]);

        $visibleCertificatesCount = $activity->certificates->where('is_public', true)->count();
        $hiddenCertificatesCount = $activity->certificates->where('is_public', false)->count();

        $participants = $activity->participants;
        $issuedCertificatesByBenId = $activity->certificates
            ->reject(fn (Certificate $certificate): bool => $certificate->isRevoked())
            ->keyBy('beneficiary_id');

        $types = CertificateType::where('is_active', true)->get();
        $templates = CertificateTemplate::where('is_active', true)
            ->forUnit($activity->organizational_unit_id)
            ->get();
        $config = $activity->certificateConfig;
        $signatures = InstitutionalAsset::active()->ofType(InstitutionalAsset::TYPE_SIGNATURE)->get();
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();

        $paperFormats = $paperSizeService->formats();

        return view('activities.show', compact('activity', 'participants', 'issuedCertificatesByBenId', 'types', 'templates', 'config', 'signatures', 'units', 'paperFormats', 'visibleCertificatesCount', 'hiddenCertificatesCount'));
    }

    public function availableBeneficiaries(Request $request, Activity $activity): JsonResponse
    {
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['q'] ?? '');
        $activity->loadMissing('allowedUnits:id');

        $query = Beneficiary::query()
            ->select(['id', 'document_type', 'document_number', 'first_name', 'last_name', 'academic_title'])
            ->whereDoesntHave('activities', fn ($activities) => $activities->whereKey($activity->id));

        if (! $activity->isCareerAllowed(null)) {
            $eligibleUnitIds = collect([$activity->organizational_unit_id])
                ->merge($activity->allowedUnits->modelKeys())
                ->filter()
                ->map(fn ($unitId): int => (int) $unitId)
                ->unique()
                ->values();

            $query->where(function ($beneficiaries) use ($eligibleUnitIds): void {
                if ($eligibleUnitIds->isEmpty()) {
                    $beneficiaries->whereRaw('1 = 0');

                    return;
                }

                $beneficiaries->whereIn('primary_organizational_unit_id', $eligibleUnitIds)
                    ->orWhereHas('registrationNumbers', fn ($registrationNumbers) => $registrationNumbers
                        ->whereIn('organizational_unit_id', $eligibleUnitIds));
            });

            if ($eligibleUnitIds->isNotEmpty()) {
                $query->with(['registrationNumbers' => fn ($registrationNumbers) => $registrationNumbers
                    ->whereIn('organizational_unit_id', $eligibleUnitIds)
                    ->select(['id', 'beneficiary_id', 'organizational_unit_id'])]);
            }
        }

        if ($search !== '') {
            $query->where(function ($beneficiaries) use ($search): void {
                $beneficiaries->where('document_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('academic_title', 'like', "%{$search}%")
                    ->orWhereHas('registrationNumbers', fn ($registrationNumbers) => $registrationNumbers
                        ->where('registration_number', 'like', "%{$search}%"));
            });
        }

        $beneficiaries = $query
            ->addSelect('primary_organizational_unit_id')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->through(fn (Beneficiary $beneficiary): array => [
                'id' => $beneficiary->id,
                'full_title_name' => $beneficiary->full_title_name,
                'formatted_document' => $beneficiary->formatted_document,
                'registration_number_id' => $activity->isCareerAllowed($beneficiary->primary_organizational_unit_id)
                    ? null
                    : $beneficiary->registrationNumbers->first()?->id,
            ]);

        return response()->json($beneficiaries);
    }

    public function bulkPortalVisibility(Request $request, Activity $activity): RedirectResponse
    {
        $validated = $request->validate(['is_public' => ['required', 'boolean']]);
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        $targetVisibility = (bool) $validated['is_public'];
        $affected = $activity->certificates()->where('is_public', ! $targetVisibility)->count();
        $activity->certificates()->where('is_public', ! $targetVisibility)->update(['is_public' => $targetVisibility]);

        $label = $targetVisibility ? 'visibles' : 'ocultos';

        return redirect()->route('activities.show', $activity)
            ->with('success', "Se marcaron {$affected} certificado(s) de esta actividad como {$label}.");
    }

    public function edit(Request $request, Activity $activity, PaperSizeService $paperSizeService)
    {
        $user = $request->user();
        if ($user->isUnitScoped() && $activity->organizational_unit_id !== $user->organizational_unit_id) {
            abort(403, 'No tiene autorización para editar actividades de otra carrera o unidad.');
        }

        $types = CertificateType::where('is_active', true)->get();
        $templates = CertificateTemplate::where('is_active', true)
            ->when(! $user->isAdmin(), fn ($query) => $query->forUnit($activity->organizational_unit_id))
            ->orderBy('name')->get(['id', 'name', 'orientation', 'configuration', 'organizational_unit_id']);
        $config = $activity->certificateConfig;
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();
        $organizerUnit = $activity->organizationalUnit;
        $organizerOptions = $user->isAdmin() ? $units : collect();
        if ($user->isAdmin()) {
            if ($organizerUnit && ! $organizerUnit->is_active) {
                $organizerOptions = $organizerOptions->concat([$organizerUnit]);
            }
            $organizerUnit = $organizerOptions->firstWhere('id', filter_var(old('organizational_unit_id', $organizerUnit?->id), FILTER_VALIDATE_INT));
        }

        $paperFormats = $paperSizeService->formats();

        return view('activities.edit', compact('activity', 'types', 'templates', 'config', 'units', 'organizerOptions', 'organizerUnit', 'paperFormats'));
    }

    public function certificatePreview(Request $request, Activity $activity, CertificateSnapshotService $snapshotService)
    {
        [$certificate, $template, $usesSampleBeneficiary] = $this->previewCertificate($request, $activity, $snapshotService);

        return view('activities.certificate-preview', compact('activity', 'template', 'usesSampleBeneficiary'));
    }

    public function certificatePreviewPdf(Request $request, Activity $activity, CertificatePdfService $pdfService, CertificateSnapshotService $snapshotService)
    {
        [$certificate] = $this->previewCertificate($request, $activity, $snapshotService);

        return $pdfService->render($certificate)->stream('vista-previa-certificado.pdf');
    }

    /**
     * @return array{0: Certificate, 1: CertificateTemplate, 2: bool}
     */
    private function previewCertificate(Request $request, Activity $activity, CertificateSnapshotService $snapshotService): array
    {
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        $validated = $request->validate([
            'template_id' => ['nullable', 'integer', 'exists:certificate_templates,id'],
        ]);
        $activity->loadMissing(['certificateConfig', 'certificateType', 'organizationalUnit']);

        $templateId = $validated['template_id'] ?? $activity->certificateConfig?->certificate_template_id;
        $template = $templateId
            ? CertificateTemplate::findOrFail($templateId)
            : CertificateTemplate::active()->forUnit($activity->organizational_unit_id)
                ->orderByDesc('is_default')->orderBy('id')->firstOrFail();

        abort_if(! $template->is_active || ($template->organizational_unit_id !== null
            && ! $request->user()->canAccessOrganizationalUnit($template->organizational_unit_id)), 403);

        $beneficiary = $activity->participants()
            ->orderBy('last_name')->orderBy('first_name')->first();
        $usesSampleBeneficiary = $beneficiary === null;
        $beneficiary ??= new Beneficiary([
            'first_name' => 'Estudiante',
            'last_name' => 'de Prueba',
            'academic_title' => 'Univ.',
            'document_type' => 'CI',
            'document_number' => '0000000',
            'document_expedition' => 'LP',
            'email' => 'vista-previa@example.edu.bo',
        ]);
        $score = $beneficiary->pivot?->score;
        $scoreLabel = $beneficiary->pivot?->score_label;

        $type = $activity->certificateType
            ?? CertificateType::where('is_active', true)->orderBy('name')->first()
            ?? new CertificateType(['name' => 'Certificado', 'has_score' => false]);
        $validityType = ($activity->certificateConfig?->validity_mode ?? $type->validity_mode) === Certificate::VALIDITY_PERMANENT
            ? Certificate::VALIDITY_PERMANENT
            : Certificate::VALIDITY_YEARS;
        $issueDate = now()->toDateString();
        $expirationDate = $validityType === Certificate::VALIDITY_PERMANENT
            ? null
            : now()->addYears($activity->certificateConfig?->validity_years ?? $type->default_validity_years ?? 3)->toDateString();
        $code = 'VISTA-PREVIA-'.$activity->id;

        $certificate = new Certificate([
            'certificate_code' => $code,
            'verification_token' => 'vista-previa-'.$activity->id,
            'issue_date' => $issueDate,
            'expiration_date' => $expirationDate,
            'validity_type' => $validityType,
            'certificate_template_id' => $template->id,
            'certificate_type_id' => $type->id,
            'activity_id' => $activity->id,
            'beneficiary_id' => $beneficiary->id,
            'score' => $score,
            'score_label' => $scoreLabel,
            'status' => Certificate::STATUS_VIGENTE,
        ]);
        $certificate->setRelation('beneficiary', $beneficiary);
        $certificate->setRelation('activity', $activity);
        $certificate->setRelation('certificateType', $type);
        $certificate->setRelation('certificateTemplate', $template);
        $certificate->snapshot_data = $snapshotService->buildImmutableSnapshot(
            $beneficiary,
            $activity,
            $type,
            $template,
            $issueDate,
            $code,
            [],
            $expirationDate,
            $score,
            $scoreLabel,
            $validityType,
        );

        return [$certificate, $template, $usesSampleBeneficiary];
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        return DB::transaction(fn (): RedirectResponse => $this->updateActivity(
            $request, Activity::query()->lockForUpdate()->findOrFail($activity->id)
        ), attempts: 3);
    }

    private function updateActivity(Request $request, Activity $activity): RedirectResponse
    {
        if ($request->user()->isUnitScoped() && $activity->organizational_unit_id !== $request->user()->organizational_unit_id) {
            abort(403, 'No tiene autorización para modificar actividades de otra carrera o unidad.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'activity_type' => ['required', 'string', 'max:80'],
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'min_passing_score' => ['nullable', 'numeric', 'decimal:0,2', 'between:51,100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'academic_hours' => ['required', 'integer', 'min:0', 'max:1000'],
            'resolution_number' => ['nullable', 'string', 'max:100'],
            'custom_title' => ['nullable', 'string', 'max:255'],
            'modality' => ['nullable', 'in:Presencial,Virtual,Semipresencial'],
            'resolution_document' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
            'remove_resolution_document' => ['sometimes', 'boolean'],
            'target_audience_mode' => ['nullable', 'string', 'in:own_unit,all_faculty,specific_units'],
            'allowed_unit_ids' => ['nullable', 'array'],
            'allowed_unit_ids.*' => ['exists:organizational_units,id'],
            'organizational_unit_id' => [Rule::excludeIf(! $request->user()->isAdmin()), 'nullable', 'integer', Rule::exists('organizational_units', 'id')
                ->where(fn ($query) => $query->where(fn ($units) => $units->where('is_active', true)->orWhere('id', $activity->organizational_unit_id)))],
            'location' => ['nullable', 'string', 'max:255'],
            'responsible_authority' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', 'in:activa,finalizada,cancelada'],

            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'validity_mode' => ['nullable', 'string', 'in:permanent,temporal,custom'],
            'validity_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'show_score_on_pdf' => ['nullable', 'boolean'],
            'show_score_on_portal' => ['nullable', 'boolean'],
        ]);

        $this->validateActivityPassingScore($validated, $activity);
        $old = $activity->toArray();
        $willRequirePayment = $request->has('requires_payment')
            ? $request->boolean('requires_payment')
            : $activity->requires_payment;
        $pricing = $request->validate([
            'requires_payment' => ['sometimes', 'boolean'],
            'cost_amount' => [
                Rule::excludeIf(fn (): bool => ! $willRequirePayment),
                Rule::requiredIf(fn (): bool => $willRequirePayment && ! $activity->requires_payment),
                'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99',
            ],
        ]);
        if (array_key_exists('requires_payment', $pricing)) {
            $pricing['requires_payment'] = $request->boolean('requires_payment');
            if (! $pricing['requires_payment']) {
                $pricing['cost_amount'] = '0.00';
            }
        }
        $activityData = collect($validated)->only([
            'name', 'description', 'activity_type', 'certificate_type_id', 'min_passing_score',
            'start_date', 'end_date', 'academic_hours', 'resolution_number',
            'target_audience_mode', 'location', 'responsible_authority', 'status',
        ])->toArray();

        $previousResolutionDocumentPath = $activity->resolution_document_path;
        if ($request->hasFile('resolution_document')) {
            $documentPath = $request->file('resolution_document')->store('activity-resolutions/'.$activity->id, 'local');
            abort_unless(is_string($documentPath), 500, 'No fue posible almacenar el documento de resolución.');
            $activityData['resolution_document_path'] = $documentPath;
            $activityData['resolution_document_name'] = basename(str_replace('\\', '/', $request->file('resolution_document')->getClientOriginalName()));
        } elseif ($request->boolean('remove_resolution_document')) {
            $activityData['resolution_document_path'] = null;
            $activityData['resolution_document_name'] = null;
        }

        if ($request->user()->isAdmin() && ! empty($validated['organizational_unit_id'])) {
            $activityData['organizational_unit_id'] = $validated['organizational_unit_id'];
        }

        $organizationalUnitId = $activityData['organizational_unit_id'] ?? $activity->organizational_unit_id;
        $activityData['organizer'] = OrganizationalUnit::find($organizationalUnitId)?->name;

        $activity->update(array_merge($activityData, $pricing));
        if (array_key_exists('resolution_document_path', $activityData) && $previousResolutionDocumentPath) {
            Storage::disk('local')->delete($previousResolutionDocumentPath);
        }

        if (array_key_exists('resolution_number', $validated) && $activity->certificateConfig) {
            $customFields = $activity->certificateConfig->custom_fields_schema ?? [];
            $customFields['resolucion'] = $validated['resolution_number'];
            $activity->certificateConfig->update(['custom_fields_schema' => $customFields]);
        }

        if ($activity->target_audience_mode === Activity::AUDIENCE_SPECIFIC_UNITS) {
            $activity->allowedUnits()->sync(collect($validated['allowed_unit_ids'] ?? [])
                ->push($activity->organizational_unit_id)
                ->filter()
                ->unique()
                ->values()
                ->all());
        } else {
            $activity->allowedUnits()->detach();
        }

        if ($request->has('validity_mode') || $request->has('certificate_template_id') || $request->has('custom_title') || $request->has('modality')) {
            $certType = $activity->certificateType;
            $customFields = $activity->certificateConfig?->custom_fields_schema ?? [];
            if (array_key_exists('modality', $validated)) {
                $customFields['modalidad'] = $validated['modality'];
            }

            ActivityCertificateConfig::updateOrCreate(
                ['activity_id' => $activity->id],
                [
                    'certificate_template_id' => $validated['certificate_template_id'] ?? null,
                    'validity_mode' => $validated['validity_mode'] ?? ($certType?->validity_mode ?? 'temporal'),
                    'validity_years' => isset($validated['validity_years']) ? (int) $validated['validity_years'] : ($certType?->default_validity_years ?? 3),
                    'show_score_on_pdf' => $request->boolean('show_score_on_pdf', true),
                    'show_score_on_portal' => $request->boolean('show_score_on_portal', true),
                    'custom_title' => array_key_exists('custom_title', $validated) ? $validated['custom_title'] : $activity->certificateConfig?->custom_title,
                    'custom_fields_schema' => $customFields,
                ]
            );
        }

        $activity->refreshParticipantEligibility();

        AuditLog::log('activity_updated', "Actividad '{$activity->name}' modificada", $activity, $old, $activity->toArray());

        return redirect()->route('activities.show', $activity)->with('success', 'Actividad actualizada.');
    }

    public function destroy(Request $request, Activity $activity)
    {
        if ($request->user()->isUnitScoped() && $activity->organizational_unit_id !== $request->user()->organizational_unit_id) {
            abort(403, 'No tiene autorización para eliminar actividades de otra carrera o unidad.');
        }
        if ($activity->certificates()->count() > 0) {
            return back()->with('error', 'No se puede eliminar una actividad que ya posee certificados emitidos.');
        }

        $activity->delete();
        AuditLog::log('activity_deleted', "Actividad '{$activity->name}' eliminada", $activity);

        return redirect()->route('activities.index')->with('success', 'Actividad eliminada correctamente.');
    }

    public function resolutionDocument(Request $request, Activity $activity)
    {
        if ($request->user()->isUnitScoped() && $activity->organizational_unit_id !== $request->user()->organizational_unit_id) {
            abort(403, 'No tiene autorización para consultar documentos de otra carrera o unidad.');
        }

        abort_unless($activity->resolution_document_path && Storage::disk('local')->exists($activity->resolution_document_path), 404);
        $path = Storage::disk('local')->path($activity->resolution_document_path);
        $filename = 'respaldo-resolucion-'.$activity->id.'.pdf';
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none';",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Guarda la personalización de certificado exclusiva para esta actividad.
     */
    public function updateCertificateConfig(Request $request, Activity $activity): RedirectResponse
    {
        return DB::transaction(fn (): RedirectResponse => $this->saveCertificateConfig(
            $request, Activity::query()->lockForUpdate()->findOrFail($activity->id)
        ), attempts: 3);
    }

    private function saveCertificateConfig(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        $validated = $request->validate([
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'min_passing_score' => ['nullable', 'numeric', 'decimal:0,2', 'between:51,100'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'validity_mode' => ['nullable', 'string', 'in:permanent,temporal,custom'],
            'validity_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'show_score_on_pdf' => ['nullable', 'boolean'],
            'show_score_on_portal' => ['nullable', 'boolean'],
            'custom_title' => ['nullable', 'string', 'max:255'],
            'custom_body_text' => ['nullable', 'string'],
            'primary_color' => ['nullable', 'string', 'max:20'],
            'secondary_color' => ['nullable', 'string', 'max:20'],
            'resolution_number' => ['nullable', 'string', 'max:100'],
            'modality' => ['nullable', 'string', 'max:100'],
        ]);

        $this->validateActivityPassingScore($validated, $activity);
        $grading = collect($validated)->only(['certificate_type_id', 'min_passing_score'])->all();
        if ($grading !== []) {
            $activity->update($grading);
            if ($activity->wasChanged(['certificate_type_id', 'min_passing_score'])) {
                $activity->refreshParticipantEligibility();
            }
        }

        $customFields = $activity->certificateConfig?->custom_fields_schema ?? [];
        if (array_key_exists('resolution_number', $validated)) {
            $customFields['resolucion'] = $validated['resolution_number'];
            $activity->update(['resolution_number' => $validated['resolution_number']]);
        }
        if (! empty($validated['modality'])) {
            $customFields['modalidad'] = $validated['modality'];
        }

        $certType = $activity->fresh()->certificateType;
        $validityMode = $validated['validity_mode'] ?? ($activity->certificateConfig?->validity_mode ?? ($certType?->validity_mode ?? 'temporal'));
        $validityYears = isset($validated['validity_years'])
            ? (int) $validated['validity_years']
            : ($activity->certificateConfig?->validity_years ?? ($certType?->default_validity_years ?? 3));

        ActivityCertificateConfig::updateOrCreate(
            ['activity_id' => $activity->id],
            [
                'certificate_template_id' => $validated['certificate_template_id'] ?? null,
                'validity_mode' => $validityMode,
                'validity_years' => $validityYears,
                'show_score_on_pdf' => $request->boolean('show_score_on_pdf', true),
                'show_score_on_portal' => $request->boolean('show_score_on_portal', true),
                'custom_title' => $validated['custom_title'] ?? null,
                'custom_body_text' => $validated['custom_body_text'] ?? null,
                'primary_color' => $validated['primary_color'] ?? null,
                'secondary_color' => $validated['secondary_color'] ?? null,
                'custom_fields_schema' => $customFields,
            ]
        );

        AuditLog::log(
            'activity_config_updated',
            "Personalización de certificado configurada para la actividad '{$activity->name}'",
            $activity
        );

        return redirect()->route('activities.show', $activity)->with('success', "Configuración de certificado para '{$activity->name}' guardada exitosamente.");
    }

    private function validateActivityPassingScore(array $validated, ?Activity $activity = null): void
    {
        $typeId = array_key_exists('certificate_type_id', $validated) ? $validated['certificate_type_id'] : $activity?->certificate_type_id;
        $minimum = array_key_exists('min_passing_score', $validated) ? $validated['min_passing_score'] : $activity?->min_passing_score;

        if ($typeId && CertificateType::whereKey($typeId)->where('has_score', true)->exists()
            && ($minimum === null || (float) $minimum < 51 || (float) $minimum > 100)) {
            throw ValidationException::withMessages(['min_passing_score' => 'Indica una nota mínima de aprobación entre 51 y 100 para esta actividad.']);
        }
    }

    /**
     * Emisión masiva de certificados para múltiples beneficiarios seleccionados
     */
    public function batchIssue(Request $request, Activity $activity, CertificateService $certificateService, BeneficiaryImportService $importService): RedirectResponse
    {
        return DB::transaction(fn (): RedirectResponse => $this->issueSelectedParticipants(
            $request, Activity::query()->lockForUpdate()->findOrFail($activity->id), $certificateService, $importService
        ), attempts: 3);
    }

    private function issueSelectedParticipants(Request $request, Activity $activity, CertificateService $certificateService, BeneficiaryImportService $importService): RedirectResponse
    {
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        $validated = $request->validate([
            'beneficiary_ids' => ['required', 'array', 'min:1'],
            'beneficiary_ids.*' => ['exists:beneficiaries,id'],
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'issue_date' => ['required', 'date'],
        ]);

        $typeId = $validated['certificate_type_id']
            ?? $activity->certificate_type_id
            ?? CertificateType::first()?->id;

        if (! $typeId) {
            return back()->with('error', 'Debe seleccionar o configurar un tipo de certificado para emitir.');
        }

        $templateId = $validated['certificate_template_id']
            ?? $activity->certificateConfig?->certificate_template_id
            ?? null;

        if ($activity->requires_payment) {
            $result = $importService->issueCertificatesToActivityParticipants(
                $activity, (int) $typeId, $templateId ? (int) $templateId : null,
                $validated['issue_date'],
                $request->user(),
                $certificateService,
                $validated['beneficiary_ids'],
                BeneficiaryImportService::AUDIT_SOURCE_SELECTED_PARTICIPANTS
            );

            return back()->with($result['issued_count'] > 0 ? 'success' : 'warning', $this->issuanceSummary($result));
        }

        $certType = CertificateType::find($typeId);
        $minScore = $activity->passingScoreForIssuance($certType);

        $participants = $activity->participants()
            ->whereIn('beneficiaries.id', $validated['beneficiary_ids'])
            ->get()
            ->keyBy('id');

        $count = 0;
        $skipped = 0;
        $duplicateCount = 0;
        $failingCount = 0;
        $unscoredCount = 0;
        $ineligibleCount = 0;

        foreach ($validated['beneficiary_ids'] as $beneficiaryId) {
            $alreadyExists = $activity->certificates()
                ->where('beneficiary_id', $beneficiaryId)
                ->where('certificate_type_id', $typeId)
                ->notRevoked()
                ->exists();

            if ($alreadyExists) {
                $skipped++;
                $duplicateCount++;

                continue;
            }

            $participant = $participants->get($beneficiaryId);
            $pivotScore = ($participant && $participant->pivot && $participant->pivot->score !== null)
                ? (float) $participant->pivot->score
                : null;
            $pivotScoreLabel = $participant?->pivot?->score_label;

            // Omitir reprobados o sin nota cuando el tipo exige puntaje
            if ($minScore !== null) {
                if ($pivotScore === null || $pivotScore < $minScore) {
                    $skipped++;
                    if ($pivotScore === null) {
                        $unscoredCount++;
                    } else {
                        $failingCount++;
                    }

                    continue;
                }
            }

            // Restricción de carrera/resolución
            if ($participant && ! $activity->isParticipantCareerAllowed($participant, $participant->pivot->registration_number_id)) {
                $skipped++;
                $ineligibleCount++;

                continue;
            }

            $certificateService->issueCertificate([
                'beneficiary_id' => $beneficiaryId,
                'activity_id' => $activity->id,
                'certificate_type_id' => $typeId,
                'certificate_template_id' => $templateId,
                'issue_date' => $validated['issue_date'],
                'score' => $pivotScore,
                'score_label' => $pivotScoreLabel,
            ], $request->user(), recordAudit: false);

            $count++;
        }

        AuditLog::log(
            'activity_bulk_certified',
            "Emisión grupal de participantes seleccionados en '{$activity->name}': {$count} certificados emitidos y {$skipped} omitidos.",
            $activity,
            null,
            [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'source' => BeneficiaryImportService::AUDIT_SOURCE_SELECTED_PARTICIPANTS,
                'certificate_type_id' => (int) $typeId,
                'certificate_template_id' => $templateId ? (int) $templateId : null,
                'issued_count' => $count,
                'skipped_count' => $skipped,
                'duplicate_count' => $duplicateCount,
                'failing_count' => $failingCount,
                'unscored_count' => $unscoredCount,
                'ineligible_count' => $ineligibleCount,
                'total_candidates' => count($validated['beneficiary_ids']),
                'executed_by_user_id' => $request->user()->id,
            ]
        );

        if ($count === 0) {
            $msg = 'No se emitió ningún certificado nuevo.';
            if ($skipped > 0) {
                $msg .= " ({$skipped} omitidos por ya poseer certificado activo, notas no aprobatorias o carrera no autorizada).";
            }

            return back()->with('warning', $msg);
        }

        $msg = "Se generaron exitosamente {$count} certificado(s).";
        if ($skipped > 0) {
            $msg .= " ({$skipped} omitidos por ya poseer certificado activo o no cumplir requisitos).";
        }

        return back()->with('success', $msg);
    }

    /**
     * Analiza y genera un diagnóstico previo de la nómina Excel/CSV para esta actividad académica.
     */
    public function previewRoster(Request $request, Activity $activity, BeneficiaryImportService $importService)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
        ], [
            'file.required' => 'Debe adjuntar una nómina en formato Excel (.xlsx) o CSV.',
            'file.max' => 'El tamaño máximo de archivo es 10 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv', 'txt'])) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Formato no soportado. Suba un archivo .xlsx o .csv.'], 422);
            }

            return back()->with('error', 'Formato no soportado. Suba un archivo .xlsx o .csv.');
        }

        try {
            $typeId = $request->input('certificate_type_id') ? (int) $request->input('certificate_type_id') : null;
            $preview = $importService->parseAndPreviewForActivity($file, $activity, $typeId);

            session(["activity_roster_preview_{$activity->id}" => $preview]);

            if ($request->wantsJson()) {
                return response()->json($preview);
            }

            return back()->with('success', 'Nómina analizada exitosamente. Revise el diagnóstico.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\InvalidArgumentException $e) {
            Log::warning('La nómina de la actividad no pudo procesarse.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
            ]);

            if ($request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('No se pudo analizar la nómina de la actividad.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            if ($request->wantsJson()) {
                return response()->json(['error' => 'No se pudo analizar la nómina. Verifique el archivo e inténtelo nuevamente.'], 422);
            }

            return back()->with('error', 'No se pudo analizar la nómina. Verifique el archivo e inténtelo nuevamente.');
        }
    }

    /**
     * Confirma la emisión masiva de certificados para la nómina analizada.
     * Emite certificados para participantes ya registrados en el padrón.
     */
    public function confirmRosterIssuance(Request $request, Activity $activity, BeneficiaryImportService $importService, CertificateService $certificateService)
    {
        $validated = $request->validate([
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'issue_date' => ['required', 'date'],
        ]);

        $typeId = $validated['certificate_type_id']
            ?? $activity->certificate_type_id
            ?? CertificateType::first()?->id;

        if (! $typeId) {
            return back()->with('error', 'Debe seleccionar o configurar un tipo de certificado para emitir.');
        }

        $preview = session("activity_roster_preview_{$activity->id}");
        $rows = $request->input('rows') ?? ($preview['rows'] ?? []);
        $unregisteredRows = collect($preview['rows'] ?? $rows)->where('status', 'not_registered')->values()->all();
        $previewedAmountsByDocument = collect($preview['rows'] ?? [])
            ->mapWithKeys(function (array $row) use ($importService): array {
                $documentNumber = $importService->normalizeDocumentNumber((string) ($row['data']['document_number'] ?? ''));

                return $documentNumber === '' ? [] : [$documentNumber => $row['data']['amount_paid'] ?? null];
            });

        foreach ($rows as $index => $row) {
            $documentNumber = $importService->normalizeDocumentNumber((string) ($row['data']['document_number'] ?? ''));

            if ($documentNumber !== '' && $previewedAmountsByDocument->has($documentNumber)) {
                $rows[$index]['data']['amount_paid'] = $previewedAmountsByDocument->get($documentNumber);
            } else {
                unset($rows[$index]['data']['amount_paid']);
            }
        }

        if (empty($rows)) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'No hay datos de nómina cargados para procesar. Suba un archivo primero.'], 422);
            }

            return back()->with('error', 'No hay datos de nómina cargados para procesar. Suba un archivo primero.');
        }

        $templateId = $validated['certificate_template_id']
            ?? $activity->certificateConfig?->certificate_template_id
            ?? null;

        try {
            $result = $importService->executeActivityBulkIssuance(
                $rows,
                $activity,
                (int) $typeId,
                $templateId ? (int) $templateId : null,
                $validated['issue_date'],
                $request->user(),
                $certificateService
            );

            session()->forget("activity_roster_preview_{$activity->id}");

            $msg = $this->issuanceSummary($result);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'result' => $result,
                    'not_registered_count' => count($unregisteredRows),
                ]);
            }

            $redirect = redirect()->route('activities.show', $activity)
                ->with($result['issued_count'] > 0 ? 'success' : 'warning', $msg);

            if ($unregisteredRows !== []) {
                $redirect->with('activity_unregistered_rows', $unregisteredRows)
                    ->with('activity_unregistered_headers', $preview['headers'] ?? [])
                    ->with('activity_unregistered_mapped_columns', $preview['mapped_columns'] ?? []);
            }

            return $redirect;
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('No se pudo procesar la emisión masiva de certificados.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            if ($request->wantsJson()) {
                return response()->json(['error' => 'No se pudo procesar la emisión de certificados. Inténtelo nuevamente.'], 422);
            }

            return back()->with('error', 'No se pudo procesar la emisión de certificados. Inténtelo nuevamente.');
        }
    }

    /**
     * Genera y descarga todos los certificados vigentes de esta actividad en un archivo ZIP.
     */
    public function downloadZip(Request $request, Activity $activity, CertificatePdfService $pdfService)
    {
        set_time_limit(180);

        abort_unless(
            $request->user()->isSuperAdmin()
                || ($activity->organizational_unit_id !== null
                    && (int) $request->user()->organizational_unit_id === (int) $activity->organizational_unit_id),
            403
        );

        $certificates = $activity->certificates()
            ->notRevoked()
            ->with(['beneficiary', 'certificateType', 'certificateTemplate'])
            ->get();

        if ($certificates->isEmpty()) {
            return back()->with('error', 'No existen certificados vigentes emitidos para esta actividad.');
        }

        $tempDir = storage_path('app/temp');
        if (! file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        } else {
            foreach (glob($tempDir.DIRECTORY_SEPARATOR.'*.zip') ?: [] as $staleZip) {
                if (is_file($staleZip) && @filemtime($staleZip) < (time() - 3600)) {
                    @unlink($staleZip);
                }
            }
        }

        $slugName = Str::slug($activity->name);
        $zipFileName = "certificados_{$slugName}_".now()->format('Ymd_His').'.zip';
        $zipFilePath = $tempDir.DIRECTORY_SEPARATOR.$zipFileName;

        $zip = null;
        $archive = null;
        $zipIsOpen = false;
        $responseWillDeleteZip = false;

        try {
            if (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive;
                if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    return back()->with('error', 'No se pudo crear el archivo comprimido ZIP.');
                }
                $zipIsOpen = true;
            } else {
                try {
                    $archive = new \PharData($zipFilePath, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS, null, \Phar::ZIP);
                } catch (\Throwable) {
                    return back()->with('error', 'El servidor no dispone de un lector ZIP compatible para crear el archivo de descarga.');
                }
            }

            $count = 0;
            foreach ($certificates as $cert) {
                try {
                    $pdfBinary = $pdfService->render($cert)->output();
                    $cleanBenName = Str::slug($cert->beneficiary->full_name);
                    $doc = $cert->beneficiary->document_number;
                    $pdfFileName = "{$cert->certificate_code}_{$cleanBenName}_{$doc}.pdf";

                    if ($zip instanceof ZipArchive) {
                        $zip->addFromString($pdfFileName, $pdfBinary);
                    } elseif ($archive instanceof \PharData) {
                        $archive->addFromString($pdfFileName, $pdfBinary);
                    }
                    $count++;
                } catch (\Throwable $e) {
                    continue;
                }
            }

            if ($zip instanceof ZipArchive) {
                $zip->close();
                $zipIsOpen = false;
            }
            $archive = null;

            if (! file_exists($zipFilePath) || filesize($zipFilePath) === 0 || $count === 0) {
                return back()->with('error', 'No se pudieron empaquetar los certificados en el archivo ZIP.');
            }

            $response = response()->download($zipFilePath, $zipFileName, [
                'Content-Type' => 'application/zip',
            ])->deleteFileAfterSend(true);
            $responseWillDeleteZip = true;

            return $response;
        } finally {
            if ($zipIsOpen) {
                $zip->close();
            }
            $archive = null;

            if (! $responseWillDeleteZip && file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
        }
    }

    /**
     * Carga y registra masivamente la nómina de participantes desde un archivo Excel o CSV
     * sin emitir certificados aún.
     */
    public function enrollRoster(Request $request, Activity $activity, BeneficiaryImportService $importService)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], [
            'file.required' => 'Debe adjuntar una nómina en formato Excel (.xlsx) o CSV.',
            'file.max' => 'El tamaño máximo de archivo es 10 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv', 'txt'])) {
            return back()->with('error', 'Formato no soportado. Suba un archivo .xlsx o .csv.');
        }

        try {
            $preview = $importService->parseAndPreviewForActivity($file, $activity);

            if (empty($preview['rows'])) {
                return back()->with('error', 'El archivo no contiene registros válidos para procesar.');
            }

            $result = $importService->enrollParticipantsFromRows($preview['rows'], $activity, $request->user());
            $unregisteredRows = collect($preview['rows'])->where('status', 'not_registered')->values()->all();

            $msg = "Nómina procesada: {$result['enrolled_count']} participante(s) agregado(s) a este evento.";
            if ($result['already_enrolled_count'] > 0) {
                $msg .= " ({$result['already_enrolled_count']} ya estaban registrados en la lista).";
            }
            if (($result['locked_count'] ?? 0) > 0) {
                $msg .= " Se conservaron sin cambios {$result['locked_count']} calificación(es) con certificado emitido.";
            }

            $redirect = redirect()->route('activities.show', $activity)
                ->with(($result['enrolled_count'] > 0 || $result['already_enrolled_count'] > 0 || $result['locked_count'] > 0) ? 'success' : 'warning', $msg);

            if ($unregisteredRows !== []) {
                $redirect->with('activity_unregistered_rows', $unregisteredRows)
                    ->with('activity_unregistered_headers', $preview['headers'] ?? [])
                    ->with('activity_unregistered_mapped_columns', $preview['mapped_columns'] ?? []);
            }

            return $redirect;
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\InvalidArgumentException $e) {
            Log::warning('La nómina de la actividad no pudo procesarse.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('No se pudo guardar la nómina de la actividad.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return back()->with('error', 'No se pudo guardar la nómina. Verifique el archivo e inténtelo nuevamente.');
        }
    }

    /**
     * Agrega manualmente a un beneficiario existente del padrón a la nómina de la actividad.
     */
    public function addParticipantManual(Request $request, Activity $activity): RedirectResponse
    {
        $validated = $request->validate([
            'beneficiary_id' => ['required', 'exists:beneficiaries,id'],
            'registration_number_id' => ['nullable', 'integer', 'exists:beneficiary_registration_numbers,id'],
            'role' => ['nullable', 'string', 'max:50'],
            'score' => [Rule::excludeIf(fn (): bool => ! $activity->certificateType?->supportsScore()), 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_label' => [Rule::excludeIf(fn (): bool => ! $activity->certificateType?->supportsScore()), 'nullable', 'string', 'max:100'],
        ]);

        return DB::transaction(fn (): RedirectResponse => $this->enrollParticipantManually(
            $request, Activity::query()->lockForUpdate()->findOrFail($activity->id), $validated
        ), attempts: 3);
    }

    private function enrollParticipantManually(Request $request, Activity $activity, array $validated): RedirectResponse
    {
        abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);
        $beneficiaryId = (int) $validated['beneficiary_id'];
        $beneficiary = Beneficiary::findOrFail($beneficiaryId);
        $registrationNumber = isset($validated['registration_number_id'])
            ? $beneficiary->registrationNumbers()->whereKey($validated['registration_number_id'])->firstOrFail()
            : null;

        if ($activity->participants()->where('beneficiaries.id', $beneficiaryId)->exists()) {
            return redirect()->route('activities.show', $activity)->with('warning', 'El estudiante ya se encuentra registrado en la nómina de esta actividad.');
        }

        $hasCert = $activity->certificates()
            ->where('beneficiary_id', $beneficiaryId)
            ->notRevoked()
            ->exists();

        if ($hasCert) {
            return back()->with('error', 'Este participante ya tiene un certificado emitido. Su calificación está bloqueada.');
        }

        $certType = $activity->certificateType;
        $minScore = $certType?->supportsScore() ? $activity->min_passing_score : null;
        $supportsScore = $certType?->supportsScore() ?? false;
        $score = $supportsScore && isset($validated['score']) && $validated['score'] !== '' ? (float) $validated['score'] : null;

        $participantUnitId = $registrationNumber?->organizational_unit_id
            ?? $beneficiary->primary_organizational_unit_id;
        $isAllowed = $activity->isCareerAllowed($participantUnitId);
        $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricción de unidad';
        $ineligibilityReason = $isAllowed ? null : "Carrera no autorizada ({$resText})";

        $participantStatus = ! $isAllowed ? 'observado' : ($hasCert ? 'certificado' : (($minScore !== null && $score !== null && $score < $minScore) ? 'reprobado' : 'inscrito'));

        $activity->participants()->attach($beneficiaryId, [
            'role' => $validated['role'] ?? 'Participante',
            'registration_number_id' => $registrationNumber?->id,
            'score' => $score,
            'score_label' => $supportsScore ? ($validated['score_label'] ?? null) : null,
            'career_eligible' => $isAllowed,
            'ineligibility_reason' => $ineligibilityReason,
            'status' => $participantStatus,
        ]);

        $notice = $isAllowed
            ? 'Participante agregado exitosamente a la nómina del evento.'
            : "Participante registrado como observado: {$ineligibilityReason}.";

        return redirect()->route('activities.show', $activity)->with($isAllowed ? 'success' : 'warning', $notice);
    }

    /**
     * Actualiza la información académica de un participante en la nómina (nota, mención, rol).
     */
    public function updateParticipant(Request $request, Activity $activity, Beneficiary $beneficiary): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['nullable', 'string', 'max:50'],
            'score' => [Rule::excludeIf(fn (): bool => ! $activity->certificateType?->supportsScore()), 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_label' => [Rule::excludeIf(fn (): bool => ! $activity->certificateType?->supportsScore()), 'nullable', 'string', 'max:100'],
        ]);

        return DB::transaction(function () use ($request, $activity, $beneficiary, $validated): RedirectResponse {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_unless($request->user()->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);
            abort_unless($activity->participants()->where('beneficiaries.id', $beneficiary->id)->exists(), 404);
            if ($activity->certificates()->notRevoked()->where('beneficiary_id', $beneficiary->id)->exists()) {
                return back()->with('error', 'La calificación está bloqueada mientras exista un certificado sin anular. Solicite la anulación al superadministrador antes de corregirla.');
            }

            $participant = ActivityParticipant::where('activity_id', $activity->id)
                ->where('beneficiary_id', $beneficiary->id)->firstOrFail();
            $oldValues = $participant->only(['role', 'score', 'score_label']);
            $certType = $activity->certificateType;
            $supportsScore = $certType?->supportsScore() ?? false;
            $score = $supportsScore && isset($validated['score']) ? (float) $validated['score'] : null;
            $minimum = $certType?->supportsScore() ? $activity->min_passing_score : null;
            $isFailing = $minimum !== null && $score !== null && $score < $minimum;
            $isAllowed = $activity->isParticipantCareerAllowed($beneficiary, $participant->registration_number_id);
            $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricción de unidad';

            $activity->participants()->updateExistingPivot($beneficiary->id, [
                'role' => $validated['role'] ?? 'Participante',
                'score' => $score,
                'score_label' => $supportsScore ? ($validated['score_label'] ?? null) : null,
                'career_eligible' => $isAllowed,
                'ineligibility_reason' => $isAllowed ? null : "Carrera no autorizada ({$resText})",
                'status' => ! $isAllowed ? 'observado' : ($isFailing ? 'reprobado' : 'inscrito'),
            ]);

            AuditLog::log('participant_academic_record_updated', "Datos académicos de {$beneficiary->full_name} actualizados en '{$activity->name}'", $activity,
                ['beneficiary_id' => $beneficiary->id, ...$oldValues],
                ['beneficiary_id' => $beneficiary->id, 'score' => $score, 'score_label' => $supportsScore ? ($validated['score_label'] ?? null) : null, 'role' => $validated['role'] ?? 'Participante']);

            return redirect()->route('activities.show', $activity)->with('success', "Datos de {$beneficiary->full_name} actualizados en la nómina.");
        }, attempts: 3);
    }

    /**
     * Registra la confirmación manual del encargado antes de la emisión.
     */
    public function updatePaymentConfirmation(Request $request, Activity $activity, Beneficiary $beneficiary): RedirectResponse
    {
        if (! $activity->requires_payment) {
            throw ValidationException::withMessages(['payment_confirmed' => 'Esta actividad es sin costo y no requiere confirmación de pago.']);
        }
        $validated = $request->validate(['payment_confirmed' => ['required', 'boolean']]);

        return DB::transaction(function () use ($activity, $beneficiary, $validated): RedirectResponse {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            $participant = ActivityParticipant::where('activity_id', $activity->id)
                ->where('beneficiary_id', $beneficiary->id)->lockForUpdate()->firstOrFail();
            if ($activity->certificates()->notRevoked()->where('beneficiary_id', $beneficiary->id)->lockForUpdate()->value('id')) {
                return back()->with('error', 'La confirmación está bloqueada porque este participante ya tiene un certificado emitido.');
            }
            $confirmed = (bool) $validated['payment_confirmed'];
            $oldValues = [
                'beneficiary_id' => $beneficiary->id,
                'payment_confirmed' => $participant->payment_confirmed,
                'amount_paid' => $participant->amount_paid,
            ];
            $amountPaid = $confirmed
                ? (($participant->amount_paid === null || (float) $participant->amount_paid < (float) $activity->cost_amount)
                    ? $activity->cost_amount
                    : $participant->amount_paid)
                : null;
            $newValues = [
                'payment_confirmed' => $confirmed,
                'amount_paid' => $amountPaid,
            ];

            if ($oldValues['payment_confirmed'] !== $confirmed
                || $oldValues['amount_paid'] !== $amountPaid) {
                $participant->update($newValues);
                AuditLog::log(
                    'participant_payment_confirmation_updated',
                    "Confirmación manual de {$beneficiary->full_name}: ".($confirmed ? 'Completado' : 'Pendiente'),
                    $activity,
                    $oldValues,
                    ['beneficiary_id' => $beneficiary->id, ...$newValues]
                );
            }

            return redirect()->route('activities.show', $activity)->with('success', 'Confirmación del encargado actualizada: '.($confirmed ? 'Completado.' : 'Pendiente.'));
        });
    }

    public function removeParticipant(Activity $activity, Beneficiary $beneficiary): RedirectResponse
    {
        return DB::transaction(function () use ($activity, $beneficiary): RedirectResponse {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            $participant = ActivityParticipant::where('activity_id', $activity->id)
                ->where('beneficiary_id', $beneficiary->id)->lockForUpdate()->firstOrFail();
            if ($activity->certificates()->notRevoked()->where('beneficiary_id', $beneficiary->id)->lockForUpdate()->value('id')) {
                return redirect()->route('activities.show', $activity)->with('error', 'No se puede remover de la lista a un participante que ya tiene un certificado emitido.');
            }

            $oldValues = $participant->only(['beneficiary_id', 'status', 'payment_confirmed']);
            $activity->participants()->detach($beneficiary->id);
            AuditLog::log('activity_participant_removed', "Participante {$beneficiary->full_name} retirado de la nómina", $activity, $oldValues);

            return redirect()->route('activities.show', $activity)->with('success', "Participante {$beneficiary->full_name} removido de la nómina de esta actividad.");
        });
    }

    /**
     * Emite masivamente los certificados para todos los participantes registrados en la nómina de la actividad.
     * Emite masivamente los certificados para todos los participantes registrados en la nómina de la actividad,
     * omitiendo automáticamente a reprobados o sin calificación.
     */
    public function issueToRoster(Request $request, Activity $activity, BeneficiaryImportService $importService, CertificateService $certificateService)
    {
        $validated = $request->validate([
            'certificate_type_id' => ['nullable', 'exists:certificate_types,id'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'issue_date' => ['required', 'date'],
            'beneficiary_ids' => ['nullable', 'array'],
            'beneficiary_ids.*' => ['exists:beneficiaries,id'],
        ]);

        $typeId = $validated['certificate_type_id']
            ?? $activity->certificate_type_id
            ?? CertificateType::first()?->id;

        if (! $typeId) {
            return back()->with('error', 'Debe seleccionar o configurar un tipo de certificado para emitir.');
        }

        $templateId = $validated['certificate_template_id']
            ?? $activity->certificateConfig?->certificate_template_id
            ?? null;

        try {
            $result = $importService->issueCertificatesToActivityParticipants(
                $activity,
                (int) $typeId,
                $templateId ? (int) $templateId : null,
                $validated['issue_date'],
                $request->user(),
                $certificateService,
                $validated['beneficiary_ids'] ?? null,
                BeneficiaryImportService::AUDIT_SOURCE_ACTIVITY_ROSTER
            );

            $msg = $this->issuanceSummary($result);

            return redirect()->route('activities.show', $activity)->with($result['issued_count'] > 0 ? 'success' : 'warning', $msg);
        } catch (ValidationException|AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('No se pudo emitir la nómina de certificados de la actividad.', [
                'activity_id' => $activity->id,
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return back()->with('error', 'No se pudieron emitir los certificados. Inténtelo nuevamente.');
        }
    }

    /** @param array<string, int|float|null> $result */
    private function issuanceSummary(array $result): string
    {
        $message = $result['issued_count'] > 0
            ? "Emisión masiva completada: {$result['issued_count']} certificado(s) emitido(s)."
            : 'No se emitió ningún certificado nuevo.';
        $minimum = $result['min_passing_score'] ?? null;
        $labels = [
            'failing_count' => "Reprobados (nota mínima: {$minimum} pts)",
            'unscored_count' => 'Sin calificación',
            'ineligible_count' => 'Carrera no habilitada o pendiente de identificación',
            'payment_pending_count' => 'Confirmación de pago pendiente',
            'duplicate_count' => 'Duplicados o ya certificados',
            'invalid_count' => 'Datos no válidos',
        ];
        $result['duplicate_count'] ??= $result['skipped_count'] ?? 0;
        foreach ($labels as $key => $label) {
            if (($result[$key] ?? 0) > 0) {
                $message .= " {$label}: {$result[$key]}.";
            }
        }

        return $message;
    }
}
