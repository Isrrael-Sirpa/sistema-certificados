<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityParticipant;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\CertificatePdfCacheService;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function __construct(
        protected CertificateService $certificateService,
        protected CertificatePdfService $pdfService
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = $this->filteredCertificateQuery($request)
            ->forListing()
            ->with(['beneficiary', 'activity', 'certificateType', 'certificateTemplate:id,name', 'generatedBy', 'revokedBy', 'organizationalUnit']);

        $certificates = $query->latest('id')->paginate(15)->withQueryString();

        $activitiesQuery = Activity::orderBy('name');
        if ($user->isUnitScoped()) {
            $activitiesQuery->where('organizational_unit_id', $user->organizational_unit_id);
        }
        $activities = $activitiesQuery->get();

        $types = CertificateType::where('is_active', true)->get();
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();
        $visibleCount = (clone $this->filteredCertificateQuery($request))->where('is_public', true)->count();
        $hiddenCount = (clone $this->filteredCertificateQuery($request))->where('is_public', false)->count();

        return view('certificates.index', compact('certificates', 'activities', 'types', 'units', 'visibleCount', 'hiddenCount'));
    }

    private function filteredCertificateQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = Certificate::query();

        if ($user->isUnitScoped()) {
            $query->where('organizational_unit_id', $user->organizational_unit_id);
        } elseif ($request->filled('unit_id')) {
            $query->where('organizational_unit_id', $request->input('unit_id'));
        }

        $search = trim((string) $request->input('search'));

        if ($search !== '') {
            $searchTerms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

            $query->where(function (Builder $query) use ($search, $searchTerms): void {
                $query->where('certificate_code', 'like', "%{$search}%")
                    ->orWhereHas('beneficiary', function (Builder $beneficiaryQuery) use ($search, $searchTerms): void {
                        $beneficiaryQuery->where(function (Builder $nameQuery) use ($searchTerms): void {
                            foreach ($searchTerms as $term) {
                                $nameQuery->where(function (Builder $termQuery) use ($term): void {
                                    $termQuery->where('first_name', 'like', "%{$term}%")
                                        ->orWhere('last_name', 'like', "%{$term}%");
                                });
                            }
                        })->orWhere('document_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('activity', function (Builder $activityQuery) use ($search): void {
                        $activityQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $now = Carbon::now()->startOfDay();
            if ($status === 'VIGENTE') {
                $query->whereNull('revoked_at')->where('status', '!=', Certificate::STATUS_REVOCADO)
                    ->where(fn (Builder $query): Builder => $query->whereNull('expiration_date')->orWhere('expiration_date', '>=', $now));
            } elseif ($status === 'EXPIRADO') {
                $query->whereNull('revoked_at')->where('status', '!=', Certificate::STATUS_REVOCADO)
                    ->whereNotNull('expiration_date')->where('expiration_date', '<', $now);
            } elseif ($status === 'REVOCADO') {
                $query->where(fn (Builder $query): Builder => $query->whereNotNull('revoked_at')->orWhere('status', Certificate::STATUS_REVOCADO));
            }
        }

        if ($activityId = $request->input('activity_id')) {
            $query->where('activity_id', $activityId);
        }

        if ($typeId = $request->input('certificate_type_id')) {
            $query->where('certificate_type_id', $typeId);
        }

        return $query;
    }

    public function updatePortalVisibility(Request $request, Certificate $certificate): RedirectResponse
    {
        $validated = $request->validate(['is_public' => ['required', 'boolean']]);
        abort_unless($request->user()->canAccessOrganizationalUnit($certificate->organizational_unit_id), 403);

        $certificate->update(['is_public' => (bool) $validated['is_public']]);

        return back()->with('success', 'La visibilidad del certificado fue actualizada.');
    }

    public function bulkPortalVisibility(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_public' => ['required', 'boolean'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:VIGENTE,EXPIRADO,REVOCADO'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'certificate_type_id' => ['nullable', 'integer', 'exists:certificate_types,id'],
            'unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
        ]);

        $query = $this->filteredCertificateQuery($request);
        $affected = $query->where('is_public', ! (bool) $validated['is_public'])->count();
        $query->where('is_public', ! (bool) $validated['is_public'])->update(['is_public' => (bool) $validated['is_public']]);

        $label = $validated['is_public'] ? 'visibles' : 'ocultos';

        return back()->with('success', "Se marcaron {$affected} certificado(s) como {$label}.");
    }

    public function create(Request $request)
    {
        return redirect()->route('activities.index')->with(
            'info',
            'La emisión de certificados oficiales se gestiona directamente desde cada Actividad Académica a través de su nómina de participantes.'
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'beneficiary_id' => ['required', 'exists:beneficiaries,id'],
            'activity_id' => ['required', 'exists:activities,id'],
            'certificate_type_id' => ['required', 'exists:certificate_types,id'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'issue_date' => ['required', 'date'],
            'validity_type' => ['nullable', 'string', 'in:permanent,temporal,custom'],
            'validity_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'expiration_date' => ['nullable', 'date'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'score_label' => ['nullable', 'string', 'max:100'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'logo_left_id' => ['nullable', 'exists:institutional_assets,id'],
            'logo_right_id' => ['nullable', 'exists:institutional_assets,id'],
            'watermark_asset_id' => ['nullable', 'exists:institutional_assets,id'],
        ]);

        return DB::transaction(fn (): RedirectResponse => $this->issueRequestedCertificate($validated, $request->user()), attempts: 3);
    }

    private function issueRequestedCertificate(array $validated, User $user): RedirectResponse
    {
        $activity = Activity::query()->lockForUpdate()->findOrFail($validated['activity_id']);
        abort_unless($user->canAccessOrganizationalUnit($activity->organizational_unit_id), 403);

        // Evitar duplicado de mismo beneficiario + actividad + tipo de certificado
        $exists = Certificate::where('beneficiary_id', $validated['beneficiary_id'])
            ->where('activity_id', $validated['activity_id'])
            ->where('certificate_type_id', $validated['certificate_type_id'])
            ->notRevoked()
            ->exists();

        if ($exists) {
            return back()->withInput()->with('error', 'Ya existe un certificado activo emitido para este beneficiario en esta actividad con el mismo tipo.');
        }

        $certType = CertificateType::find($validated['certificate_type_id']);
        $minScore = $activity->passingScoreForIssuance($certType);
        if ($minScore !== null) {
            $participant = ActivityParticipant::query()->where('activity_id', $activity->id)
                ->where('beneficiary_id', $validated['beneficiary_id'])->first();
            if ($participant) {
                $validated['score'] = $participant->score;
                $validated['score_label'] = $participant->score_label;
            }
            $score = isset($validated['score']) ? (float) $validated['score'] : null;
            if ($score === null || $score < $minScore) {
                $beneficiary = Beneficiary::findOrFail($validated['beneficiary_id']);
                $allowed = $activity->isCareerAllowed($beneficiary->primary_organizational_unit_id);
                if (! $activity->certificates()->notRevoked()->where('beneficiary_id', $beneficiary->id)->exists()) {
                    $activity->participants()->syncWithoutDetaching([$beneficiary->id => [
                        'score' => $score,
                        'score_label' => $validated['score_label'] ?? null,
                        'status' => ! $allowed || $score === null ? 'observado' : 'reprobado',
                        'career_eligible' => $allowed,
                        'ineligibility_reason' => $allowed ? null : 'Carrera no autorizada para este evento.',
                    ]]);
                }

                $message = $score === null ? 'Falta la calificación.' : "Calificación reprobatoria: {$score} pts.";

                return back()->withInput()->with('error', "{$message} No se emitió un certificado. La nota mínima es de {$minScore} pts; el participante permanece en la nómina.");
            }
        }

        $customFields = [];
        if (! empty($validated['special_note'])) {
            $customFields['nota_especial'] = $validated['special_note'];
        }
        if (! empty($validated['logo_left_id'])) {
            $customFields['logo_left_id'] = $validated['logo_left_id'];
        }
        if (! empty($validated['logo_right_id'])) {
            $customFields['logo_right_id'] = $validated['logo_right_id'];
        }
        if (! empty($validated['watermark_asset_id'])) {
            $customFields['watermark_asset_id'] = $validated['watermark_asset_id'];
        }

        if (! empty($customFields)) {
            $validated['custom_fields_data'] = $customFields;
        }

        $certificate = $this->certificateService->issueCertificate($validated, $user);

        return redirect()->route('certificates.show', $certificate)->with('success', "Certificado {$certificate->certificate_code} generado exitosamente.");
    }

    public function show(Request $request, Certificate $certificate)
    {
        if ($request->user()->isUnitScoped() && $certificate->organizational_unit_id !== $request->user()->organizational_unit_id) {
            abort(403, 'No tiene autorización para visualizar certificados de otra carrera o unidad.');
        }

        $certificate->load(['beneficiary', 'activity', 'certificateType', 'certificateTemplate', 'templateVersion', 'generatedBy', 'revokedBy', 'verifications', 'organizationalUnit']);

        return view('certificates.show', compact('certificate'));
    }

    public function previewPdf(Request $request, Certificate $certificate)
    {
        $this->authorizeCertificatePdfAccess($request, $certificate);

        $pdf = $this->pdfService->render($certificate);

        return $pdf->stream("{$certificate->certificate_code}.pdf");
    }

    public function downloadPdf(Request $request, Certificate $certificate)
    {
        abort_if($certificate->isRevoked(), 410, 'Este certificado fue revocado.');
        $this->authorizeCertificatePdfAccess($request, $certificate);

        AuditLog::log('certificate_download', "Descarga de PDF para {$certificate->certificate_code}", $certificate);

        return app(CertificatePdfCacheService::class)->withCertificateLock($certificate, function () use ($certificate): Response {
            $disk = Storage::disk('local');
            $path = app(CertificatePdfCacheService::class)->path($certificate->refresh());
            $filename = basename($path);

            if ($disk->exists($path)) {
                $cachedPdf = $disk->get($path);
                if (is_string($cachedPdf) && str_starts_with($cachedPdf, '%PDF')) {
                    return response($cachedPdf, 200, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                    ]);
                }

                $disk->delete($path);
            }

            for ($attempt = 0; $attempt < 3; $attempt++) {
                $certificate->refresh();
                $state = $this->certificatePdfState($certificate);
                $pdfContent = $this->pdfService->render($certificate)->output();

                if (! is_string($pdfContent) || ! str_starts_with($pdfContent, '%PDF')) {
                    throw new \RuntimeException('El generador no produjo un PDF válido.');
                }

                $temporaryPath = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
                if (! $disk->put($temporaryPath, $pdfContent)) {
                    throw new \RuntimeException('No se pudo guardar temporalmente el PDF.');
                }

                $certificate->refresh();
                if ($state !== $this->certificatePdfState($certificate)) {
                    $disk->delete($temporaryPath);

                    continue;
                }

                if (! $disk->move($temporaryPath, $path)) {
                    $disk->delete($temporaryPath);
                    throw new \RuntimeException('No se pudo publicar el PDF generado.');
                }

                return response($pdfContent, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                ]);
            }

            throw new \RuntimeException('El certificado cambió durante la generación del PDF. Intente nuevamente.');
        });
    }

    /** @return array{status: mixed, revoked_at: mixed, revocation_reason: mixed, updated_at: mixed, snapshot: string} */
    private function certificatePdfState(Certificate $certificate): array
    {
        return [
            'status' => $certificate->status,
            'revoked_at' => $certificate->revoked_at?->toISOString(),
            'revocation_reason' => $certificate->revocation_reason,
            'updated_at' => $certificate->updated_at?->toISOString(),
            'snapshot' => hash('sha256', serialize($certificate->snapshot_data)),
        ];
    }

    private function authorizeCertificatePdfAccess(Request $request, Certificate $certificate): void
    {
        $unitId = $certificate->activity?->organizational_unit_id ?? $certificate->organizational_unit_id;

        abort_unless(
            $request->user()->isSuperAdmin()
                || ($unitId !== null && (int) $request->user()->organizational_unit_id === (int) $unitId),
            403
        );
    }

    public function previewDraft(Request $request)
    {
        $validated = $request->validate([
            'beneficiary_id' => ['required', 'exists:beneficiaries,id'],
            'activity_id' => ['required', 'exists:activities,id'],
            'certificate_type_id' => ['required', 'exists:certificate_types,id'],
            'certificate_template_id' => ['nullable', 'exists:certificate_templates,id'],
            'issue_date' => ['required', 'date'],
            'validity_type' => ['nullable', 'string', 'in:permanent,temporal,custom'],
            'validity_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'expiration_date' => ['nullable', 'date'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'score_label' => ['nullable', 'string', 'max:100'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'logo_left_id' => ['nullable', 'exists:institutional_assets,id'],
            'logo_right_id' => ['nullable', 'exists:institutional_assets,id'],
            'watermark_asset_id' => ['nullable', 'exists:institutional_assets,id'],
        ]);

        $beneficiary = Beneficiary::findOrFail($validated['beneficiary_id']);
        $activity = Activity::findOrFail($validated['activity_id']);
        $type = CertificateType::findOrFail($validated['certificate_type_id']);

        $templateId = $validated['certificate_template_id']
            ?? $activity->certificateConfig?->certificate_template_id
            ?? CertificateTemplate::where('is_default', true)->first()?->id
            ?? CertificateTemplate::where('is_active', true)->first()?->id
            ?? CertificateTemplate::firstOrFail()->id;

        $template = CertificateTemplate::findOrFail($templateId);

        $customFields = [];
        if (! empty($validated['special_note'])) {
            $customFields['nota_especial'] = $validated['special_note'];
        }
        if (! empty($validated['logo_left_id'])) {
            $customFields['logo_left_id'] = $validated['logo_left_id'];
        }
        if (! empty($validated['logo_right_id'])) {
            $customFields['logo_right_id'] = $validated['logo_right_id'];
        }
        if (! empty($validated['watermark_asset_id'])) {
            $customFields['watermark_asset_id'] = $validated['watermark_asset_id'];
        }

        $validityType = $validated['validity_type']
            ?? ($activity->certificateConfig?->validity_mode ?? ($type->validity_mode ?? 'temporal'));

        $expirationDate = null;
        if ($validityType !== 'permanent') {
            if (! empty($validated['expiration_date'])) {
                $expirationDate = $validated['expiration_date'];
            } else {
                $years = (int) ($validated['validity_years'] ?? ($activity->certificateConfig?->validity_years ?? ($type->default_validity_years ?? 3)));
                $expirationDate = Carbon::parse($validated['issue_date'])->addYears($years)->toDateString();
            }
        }

        $dummyCert = new Certificate([
            'certificate_code' => 'VISTA-PREVIA-'.date('Y'),
            'verification_token' => '00000000-0000-0000-0000-000000000000',
            'issue_date' => $validated['issue_date'],
            'expiration_date' => $expirationDate,
            'validity_type' => $validityType,
            'score' => isset($validated['score']) && $validated['score'] !== '' ? (float) $validated['score'] : null,
            'score_label' => $validated['score_label'] ?? null,
            'status' => Certificate::STATUS_VIGENTE,
            'custom_fields_data' => $customFields,
        ]);
        $dummyCert->setRelation('beneficiary', $beneficiary);
        $dummyCert->setRelation('activity', $activity);
        $dummyCert->setRelation('certificateType', $type);
        $dummyCert->setRelation('certificateTemplate', $template);

        $pdf = $this->pdfService->render($dummyCert);

        return $pdf->stream('vista-previa-borrador.pdf');
    }

    public function revoke(Request $request, Certificate $certificate)
    {
        // Solo administradores pueden revocar
        if (! $request->user()->isAdmin()) {
            abort(403, 'No tiene permisos para anular o revocar certificados.');
        }

        $validated = $request->validate([
            'revocation_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->certificateService->revokeCertificate($certificate, $request->user(), $validated['revocation_reason']);

        return redirect()->route('certificates.show', $certificate)->with('warning', "El certificado {$certificate->certificate_code} ha sido marcado como REVOCADO.");
    }
}
