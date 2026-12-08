<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryRegistrationNumber;
use App\Models\OrganizationalUnit;
use App\Services\BeneficiaryImportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BeneficiaryController extends Controller
{
    public function __construct(
        protected BeneficiaryImportService $importService
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Beneficiary::query()->withCount('certificates');

        if ($user->isUnitScoped()) {
            $unitId = $user->organizational_unit_id;
            $query->whereHas('registrationNumbers', fn ($registrationNumbers) => $registrationNumbers
                ->where('organizational_unit_id', $unitId));
            $query->with(['registrationNumbers' => fn ($registrationNumbers) => $registrationNumbers
                ->where('organizational_unit_id', $unitId)
                ->with('organizationalUnit')]);
            $organizationalUnit = $user->organizationalUnit;
        } else {
            $query->with([
                'primaryOrganizationalUnit',
                'registrationNumbers.organizationalUnit',
            ]);
            if ($request->filled('unit_id')) {
                $unitId = $request->input('unit_id');
                $query->where(function ($beneficiaries) use ($unitId) {
                    $beneficiaries->where('primary_organizational_unit_id', $unitId)
                        ->orWhereHas('registrationNumbers', fn ($registrationNumbers) => $registrationNumbers
                            ->where('organizational_unit_id', $unitId));
                });
            }

            $organizationalUnit = null;
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search, $user) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('registrationNumbers', function ($registrationNumbers) use ($search, $user) {
                        $registrationNumbers->where('registration_number', 'like', "%{$search}%")
                            ->when($user->isUnitScoped(), fn ($query) => $query->where('organizational_unit_id', $user->organizational_unit_id));
                    });
            });
        }

        $beneficiaries = $query->orderBy('last_name')->orderBy('first_name')->paginate(15)->withQueryString();
        $units = OrganizationalUnit::active()->orderBy('type')->orderBy('name')->get();

        return view('beneficiaries.index', compact('beneficiaries', 'units', 'organizationalUnit'));
    }

    public function create(Request $request): View
    {
        $units = OrganizationalUnit::active()
            ->when($request->user()->isUnitScoped(), fn ($query) => $query->whereKey($request->user()->organizational_unit_id))
            ->orderBy('type')->orderBy('name')->get();

        return view('beneficiaries.create', compact('units'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->enforceAssignedUnit($request);
        $validated = $this->validateBeneficiaryData($request, allowExistingDocument: true);
        $this->authorizeRegistrationUnit($request, (int) $validated['primary_organizational_unit_id']);

        $result = DB::transaction(function () use ($request, $validated): array {
            $registrationNumber = $validated['registration_number'] ?? null;
            $beneficiary = Beneficiary::withTrashed()
                ->where('document_type', $validated['document_type'])
                ->where('document_number', $validated['document_number'])
                ->lockForUpdate()
                ->first();

            if (! $beneficiary) {
                if ($registrationNumber !== null) {
                    $this->assertRegistrationNumberAvailable(
                        $registrationNumber,
                        (int) $validated['primary_organizational_unit_id']
                    );
                }

                $beneficiary = Beneficiary::create(collect($validated)->except('registration_number')->all());
                if ($registrationNumber !== null) {
                    $beneficiary->registrationNumbers()->create([
                        'organizational_unit_id' => $validated['primary_organizational_unit_id'],
                        'registration_number' => $registrationNumber,
                    ]);
                }

                return ['beneficiary' => $beneficiary, 'created' => true, 'registration_number_added' => $registrationNumber !== null, 'old' => null];
            }

            if ($beneficiary->trashed()) {
                $beneficiary->restore();
            }

            $old = $beneficiary->toArray();
            if ($registrationNumber !== null) {
                $this->assertRegistrationNumberAvailable(
                    $registrationNumber,
                    (int) $validated['primary_organizational_unit_id'],
                    $beneficiary
                );
            }

            if (! $request->user()->isUnitScoped()) {
                $this->fillMissingBeneficiaryData($beneficiary, $validated);
            }
            if ($registrationNumber !== null) {
                $beneficiary->registrationNumbers()->create([
                    'organizational_unit_id' => $validated['primary_organizational_unit_id'],
                    'registration_number' => $registrationNumber,
                ]);
            }

            return ['beneficiary' => $beneficiary, 'created' => false, 'registration_number_added' => $registrationNumber !== null, 'old' => $old];
        });

        $beneficiary = $result['beneficiary'];
        $action = $result['created'] ? 'beneficiary_created' : 'beneficiary_reused_registration_number_added';
        $description = $result['created']
            ? "Beneficiario {$beneficiary->full_name} registrado en el padrón"
            : "RU agregado a la ficha existente de {$beneficiary->full_name}";
        if (! $result['created'] && ! $result['registration_number_added']) {
            $action = 'beneficiary_reused';
            $description = "Ficha existente de {$beneficiary->full_name} reutilizada sin RU";
        }
        AuditLog::log($action, $description, $beneficiary, $result['old'], $beneficiary->fresh()->toArray());
        $message = $result['created']
            ? 'Beneficiario registrado exitosamente en el padrón.'
            : 'Se reutilizó la ficha existente y se agregó el RU sin sobrescribir datos.';

        if (! $result['created'] && ! $result['registration_number_added']) {
            $message = 'Se reutilizó la ficha existente sin sobrescribir datos.';
        }

        return redirect()->route('beneficiaries.show', $beneficiary)->with('success', $message);
    }

    public function show(Request $request, Beneficiary $beneficiary)
    {
        $user = $request->user();
        $relations = [
            'registrationNumbers' => function ($query) use ($user) {
                $query->with('organizationalUnit')
                    ->when($user->isUnitScoped(), fn ($registrationNumbers) => $registrationNumbers
                        ->where('organizational_unit_id', $user->organizational_unit_id));
            },
            'certificates' => function ($q) use ($user) {
                $q->forListing()
                    ->when($user->isUnitScoped(), fn ($certificates) => $certificates
                        ->where('organizational_unit_id', $user->organizational_unit_id))
                    ->with(['activity.allowedUnits', 'activity.organizationalUnit', 'certificateType', 'certificateTemplate:id,name', 'organizationalUnit'])
                    ->latest('issue_date')->latest('id');
            },
            'activities' => function ($q) use ($user) {
                $q->when($user->isUnitScoped(), fn ($activities) => $activities
                        ->where('organizational_unit_id', $user->organizational_unit_id))
                    ->with(['organizationalUnit', 'allowedUnits'])->latest('start_date');
            },
        ];

        if (! $user->isUnitScoped()) {
            $relations[] = 'primaryOrganizationalUnit';
        }

        $beneficiary->load($relations);
        $organizationalUnit = $user->isUnitScoped()
            ? $user->organizationalUnit
            : $beneficiary->primaryOrganizationalUnit;

        return view('beneficiaries.show', compact('beneficiary', 'organizationalUnit'));
    }

    public function edit(Request $request, Beneficiary $beneficiary): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Solo el Super Admin puede editar beneficiarios.');

        $units = OrganizationalUnit::where(function ($query) use ($beneficiary) {
            $query->where('is_active', true)->orWhere('id', $beneficiary->primary_organizational_unit_id);
        })->when($request->user()->isUnitScoped(), fn ($query) => $query->whereKey($request->user()->organizational_unit_id))
            ->orderBy('type')->orderBy('name')->get();

        $beneficiary->load('registrationNumbers.organizationalUnit');

        return view('beneficiaries.edit', compact('beneficiary', 'units'));
    }

    public function update(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Solo el Super Admin puede editar beneficiarios.');

        $this->enforceAssignedUnit($request);
        $validated = $this->validateBeneficiaryData($request, $beneficiary);
        $this->authorizeRegistrationUnit($request, (int) $validated['primary_organizational_unit_id']);

        $old = $beneficiary->toArray();
        DB::transaction(function () use ($request, $beneficiary, $validated): void {
            $registrationNumber = $validated['registration_number'] ?? null;

            if ($registrationNumber !== null) {
                $registrationNumberId = $request->input('registration_number_id');
                $existingRegistrationNumber = $registrationNumberId
                    ? $beneficiary->registrationNumbers()->lockForUpdate()->find($registrationNumberId)
                    : null;

                if ($registrationNumberId && ! $existingRegistrationNumber) {
                    throw ValidationException::withMessages([
                        'registration_number' => 'El RU seleccionado no pertenece a este beneficiario.',
                    ]);
                }

                $this->assertRegistrationNumberAvailable(
                    $registrationNumber,
                    (int) $validated['primary_organizational_unit_id'],
                    $beneficiary,
                    $existingRegistrationNumber
                );

                if ($existingRegistrationNumber) {
                    $existingRegistrationNumber->update([
                        'registration_number' => $registrationNumber,
                        'organizational_unit_id' => $validated['primary_organizational_unit_id'],
                    ]);
                } else {
                    $beneficiary->registrationNumbers()->create([
                        'organizational_unit_id' => $validated['primary_organizational_unit_id'],
                        'registration_number' => $registrationNumber,
                    ]);
                }
            }

            $beneficiary->update(collect($validated)->except('registration_number')->all());
        });

        AuditLog::log('beneficiary_updated', "Beneficiario {$beneficiary->full_name} actualizado", $beneficiary, $old, $beneficiary->fresh()->toArray());

        return redirect()->route('beneficiaries.show', $beneficiary)->with('success', 'Datos del beneficiario actualizados.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBeneficiaryData(Request $request, ?Beneficiary $beneficiary = null, bool $allowExistingDocument = false): array
    {
        $registrationNumber = $request->input('registration_number');
        if (is_string($registrationNumber)) {
            $registrationNumber = trim($registrationNumber);
            $request->merge(['registration_number' => $registrationNumber === '' ? null : $registrationNumber]);
        }

        $documentType = $request->input('document_type');
        $rules = [
            'document_type' => ['required', 'string', 'max:30'],
            'document_number' => ['required', 'string', 'max:50'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'academic_title' => ['nullable', 'string', 'max:50'],
            'primary_organizational_unit_id' => ['required', 'integer', 'exists:organizational_units,id'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'institution_or_department' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
            'registration_number' => ['nullable', 'string', 'max:50'],
            'registration_number_id' => ['nullable', 'integer'],
        ];

        if (! $allowExistingDocument) {
            $rules['document_number'][] = Rule::unique('beneficiaries', 'document_number')
                ->ignore($beneficiary)
                ->where('document_type', is_string($documentType) ? $documentType : null);
        }

        return $request->validate($rules, [
            'primary_organizational_unit_id.required' => 'Seleccione la carrera o departamento al que pertenece el beneficiario.',
            'primary_organizational_unit_id.exists' => 'Seleccione una carrera o departamento válido.',
            'document_number.unique' => 'Este documento ya está registrado en el padrón institucional.',
        ]);
    }

    private function authorizeRegistrationUnit(Request $request, int $unitId): void
    {
        $user = $request->user();
        if (! $user->isUnitScoped()) {
            return;
        }

        abort_unless(
            $user->canAccessOrganizationalUnit($unitId),
            403,
            'Solo puede registrar RU de su propia carrera o departamento.'
        );
    }

    private function assertRegistrationNumberAvailable(
        string $registrationNumber,
        int $unitId,
        ?Beneficiary $beneficiary = null,
        ?BeneficiaryRegistrationNumber $except = null
    ): void {
        if (BeneficiaryRegistrationNumber::query()
            ->where('registration_number', $registrationNumber)
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists()) {
            throw ValidationException::withMessages([
                'registration_number' => 'Este RU ya está registrado y no se puede asignar nuevamente.',
            ]);
        }

        if ($beneficiary?->registrationNumbers()
            ->where('organizational_unit_id', $unitId)
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists()) {
            throw ValidationException::withMessages([
                'registration_number' => 'Este beneficiario ya tiene un RU registrado en la unidad seleccionada.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fillMissingBeneficiaryData(Beneficiary $beneficiary, array $validated): void
    {
        $attributes = collect($validated)->except(['document_type', 'document_number', 'registration_number'])->all();
        $missingAttributes = [];

        foreach ($attributes as $attribute => $value) {
            $currentValue = $beneficiary->getAttribute($attribute);
            if (($currentValue === null || (is_string($currentValue) && trim($currentValue) === '')) && $value !== null && $value !== '') {
                $missingAttributes[$attribute] = $value;
            }
        }

        if ($missingAttributes !== []) {
            $beneficiary->update($missingAttributes);
        }
    }

    private function enforceAssignedUnit(Request $request): void
    {
        $user = $request->user();
        if (! $user->isUnitScoped()) {
            return;
        }

        $unitId = $user->organizational_unit_id;
        abort_if($unitId === null, 403, 'Su cuenta requiere una carrera o departamento asignado. Contacte al administrador.');
        $submittedUnitId = $request->input('primary_organizational_unit_id');
        if ($request->filled('primary_organizational_unit_id')) {
            abort_unless(is_scalar($submittedUnitId) && (string) $submittedUnitId === (string) $unitId, 403, 'Solo puede registrar o editar beneficiarios de su propia carrera o departamento.');
        }

        $request->merge(['primary_organizational_unit_id' => $unitId]);
    }

    public function destroy(Request $request, Beneficiary $beneficiary)
    {
        if ($beneficiary->certificates()->count() > 0) {
            return back()->with('error', 'No se puede eliminar un beneficiario que tiene certificados emitidos asociados. Puede editar sus datos si es necesario.');
        }

        $beneficiary->delete();
        AuditLog::log('beneficiary_deleted', "Beneficiario {$beneficiary->full_name} eliminado", $beneficiary);

        return redirect()->route('beneficiaries.index')->with('success', 'Beneficiario eliminado correctamente.');
    }

    /**
     * Muestra la interfaz de importación masiva de beneficiarios.
     */
    public function importForm()
    {
        $preview = session('beneficiary_bulk_import_data');
        $requiredSummary = [
            'total' => 0,
            'ready' => 0,
            'duplicate_skip' => 0,
            'error' => 0,
            'new_count' => 0,
            'complemented_count' => 0,
            'already_registered_count' => 0,
            'observed_count' => 0,
        ];

        if (! is_array($preview) || empty($preview['rows'])
            || collect($preview['rows'])->contains(fn ($row) => ! is_array($row) || ! isset($row['category']))) {
            $preview = null;
        } else {
            $preview['summary'] = array_merge($requiredSummary, $preview['summary'] ?? []);
        }

        return view('beneficiaries.import', compact('preview'));
    }

    /**
     * Descarga la plantilla oficial en formato CSV con cabeceras y filas de ejemplo.
     */
    public function downloadTemplate(Request $request)
    {
        $csv = $this->importService->generateTemplateCsv();

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_beneficiarios_ft_umsa.csv"',
        ]);
    }

    /**
     * Procesa y valida el archivo subido, generando un diagnóstico previo sin guardar.
     */
    public function preview(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'registration_unit_id' => ['nullable', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
        ], [
            'file.required' => 'Debe seleccionar un archivo Excel (.xlsx) o CSV.',
            'file.max' => 'El tamaño máximo del archivo es de 10 MB.',
        ]);

        $registrationUnitId = $request->user()->isUnitScoped()
            ? (int) $request->user()->organizational_unit_id
            : ($request->filled('registration_unit_id') ? (int) $request->input('registration_unit_id') : null);

        if ($request->user()->isUnitScoped() && $request->filled('registration_unit_id')) {
            abort_unless(
                (int) $request->input('registration_unit_id') === $registrationUnitId,
                403,
                'No puede asociar RU a otra unidad organizacional.'
            );
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['csv', 'txt', 'xlsx'])) {
            return back()->with('error', 'Formato de archivo no admitido. Por favor suba un archivo .xlsx o .csv.');
        }

        try {
            $preview = $this->importService->parseAndPreview($file, $request->user(), $registrationUnitId);
            session(['beneficiary_bulk_import_data' => $preview]);

            if ($request->wantsJson()) {
                return response()->json($preview);
            }

            return redirect()->route('beneficiaries.import')->with('success', 'Archivo analizado exitosamente. Verifique el diagnóstico antes de confirmar.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('No se pudo analizar el archivo de importación de beneficiarios.', [
                'user_id' => $request->user()?->id,
                'registration_unit_id' => $registrationUnitId,
                'exception' => $e,
            ]);

            return back()->with('error', 'No se pudo analizar el archivo. Verifique el formato y contenido e inténtelo nuevamente.');
        }
    }

    /**
     * Confirma e inserta definitivamente los beneficiarios validados en la base de datos.
     */
    public function storeBulk(Request $request)
    {
        $preview = session('beneficiary_bulk_import_data');

        if (! $preview || empty($preview['rows'])) {
            return redirect()->route('beneficiaries.import')->with('error', 'No hay datos cargados para importar. Por favor suba un archivo.');
        }

        if (! isset($preview['summary']['new_count'], $preview['summary']['complemented_count'], $preview['summary']['already_registered_count'], $preview['summary']['observed_count'])
            || collect($preview['rows'])->contains(fn ($row) => ! is_array($row) || ! isset($row['category']))) {
            return redirect()->route('beneficiaries.import')->with('warning', 'La vista previa ya no es válida. Vuelva a cargar el archivo para analizarlo nuevamente.');
        }

        if (empty($preview['summary']['ready'])) {
            $summary = $preview['summary'];
            $message = "No se importaron filas: {$summary['new_count']} nuevos, {$summary['complemented_count']} complementados, {$summary['already_registered_count']} ya registrados sin cambios y {$summary['observed_count']} observados.";

            return redirect()->route('beneficiaries.import')->with('warning', $message);
        }

        try {
            $summary = $this->importService->executeImport(
                $preview['rows'],
                $request->user(),
                isset($preview['registration_unit_id']) ? (int) $preview['registration_unit_id'] : null
            );
            session()->forget('beneficiary_bulk_import_data');

            $message = "Importación masiva completada: {$summary['created_count']} nuevos, {$summary['complemented_count']} complementados, {$summary['already_registered_count']} beneficiarios ya registrados sin cambios y {$summary['observed_count']} observados.";
            if (($summary['pending_career_count'] ?? 0) > 0) {
                $message .= " {$summary['pending_career_count']} registro(s) requieren revisar su carrera.";
            }

            return redirect()->route('beneficiaries.index')->with(($summary['created_count'] + $summary['reused_count']) > 0 ? 'success' : 'warning', $message);
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('No se pudieron guardar los registros de la importación de beneficiarios.', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return back()->with('error', 'No se pudieron guardar los registros importados. Inténtelo nuevamente.');
        }
    }

    /**
     * Cancela o descarta la vista previa actual.
     */
    public function cancelPreview()
    {
        session()->forget('beneficiary_bulk_import_data');

        return redirect()->route('beneficiaries.import')->with('info', 'Vista previa descartada.');
    }
}
