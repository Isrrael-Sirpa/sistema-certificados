<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityParticipant;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryRegistrationNumber;
use App\Models\Certificate;
use App\Models\CertificateType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class BeneficiaryImportService
{
    public const MAX_IMPORT_DATA_ROWS = 1500;

    public const AUDIT_SOURCE_ROSTER_IMPORT = 'roster_import';

    public const AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE = 'roster_import_issuance';

    public const AUDIT_SOURCE_ACTIVITY_ROSTER = 'activity_roster';

    public const AUDIT_SOURCE_SELECTED_PARTICIPANTS = 'selected_participants';

    /**
     * Sinónimos reconocidos para el mapeo inteligente de columnas (sin distinción de mayúsculas/minúsculas ni tildes).
     */
    protected array $headerSynonyms = [
        'document_number' => [
            'ci', 'c.i.', 'carnet', 'documento', 'cedula', 'cédula',
            'cedula_extranjeria', 'cédula_extranjería', 'extranjeria', 'extranjería',
            'nro_documento', 'numero_documento', 'número_documento', 'ci_estudiante',
            'identificacion', 'identificación', 'num_doc',
        ],
        'first_name' => [
            'nombre', 'nombres', 'first_name', 'nombres_estudiante', 'nombre_completo',
            'nombres_participante', 'estudiante', 'alumno', 'participante', 'beneficiario', 'postulante',
        ],
        'paterno' => [
            'paterno', 'apellido_paterno', 'primer_apellido',
        ],
        'materno' => [
            'materno', 'apellido_materno', 'segundo_apellido',
        ],
        'last_name' => [
            'apellido', 'apellidos', 'last_name', 'apellidos_estudiante',
        ],
        'academic_title' => [
            'titulo', 'título', 'grado', 'profesion', 'profesión', 'academico', 'académico',
            'prefijo', 'academic_title',
        ],
        'institution_or_department' => [
            'carrera', 'departamento', 'unidad', 'facultad', 'institucion', 'institución',
            'programa', 'department', 'area', 'área',
        ],
        'email' => [
            'correo', 'email', 'e-mail', 'correo_electronico', 'correo_electrónico',
            'correo_institucional', 'mail', 'gmail',
        ],
        'phone' => [
            'telefono', 'teléfono', 'celular', 'movil', 'móvil', 'phone', 'contacto', 'whatsapp', 'fono', 'cel',
        ],
        'score' => [
            'nota', 'puntaje', 'calificacion', 'calificación', 'score', 'puntos', 'grade',
            'promedio', 'evaluacion', 'evaluación', 'nota_final', 'puntaje_final', 'nota_examen',
        ],
        'score_label' => [
            'mencion', 'mención', 'mencion_honor', 'mención_honor', 'distincion', 'distinción', 'honor', 'estado_academico',
            'observacion_nota', 'calificacion_cualitativa', 'merito', 'mérito', 'mencion_academica',
        ],
    ];

    /**
     * Analiza el archivo subido (.csv o .xlsx) y genera el diagnóstico previo de importación.
     */
    public function parseAndPreview(UploadedFile $file, ?User $user = null, ?int $registrationUnitId = null): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rawRows = match ($extension) {
            'csv', 'txt' => $this->parseCsv($file->getRealPath()),
            'xlsx' => $this->parseXlsx($file->getRealPath()),
            'xls' => $this->parseXls($file->getRealPath()),
            default => throw new \InvalidArgumentException("Formato no soportado (.{$extension}). Utilice archivos .xlsx o .csv."),
        };

        if (empty($rawRows)) {
            return [
                'headers' => [],
                'mapped_columns' => [],
                'rows' => [],
                'summary' => [
                    'total' => 0,
                    'ready' => 0,
                    'duplicate_skip' => 0,
                    'error' => 0,
                    'new_count' => 0,
                    'complemented_count' => 0,
                    'already_registered_count' => 0,
                    'observed_count' => 0,
                    'duplicate_document_rows' => 0,
                    'duplicate_ru_rows' => 0,
                ],
                'error_message' => 'El archivo no contiene registros o está vacío.',
            ];
        }

        // 1. La primera fila se asume como encabezados
        $rawHeaders = array_shift($rawRows);
        $mappedColumns = $this->mapBeneficiaryHeadersToFields($rawHeaders);

        // 2. Extraer CIs existentes en el padrón para detección rápida en memoria
        $candidateDocuments = [];
        $candidateRegistrationNumbers = [];
        $fileRows = [];
        $documentRows = [];
        $registrationNumberRows = [];
        foreach ($rawRows as $index => $row) {
            if ($this->isRowEmpty($row)) {
                continue;
            }

            $rowData = $this->extractRowData($row, $mappedColumns);
            $documentNumber = $this->normalizeDocumentNumber($rowData['document_number'] ?? '');
            $registrationNumber = $this->extractRegistrationNumber($row, $mappedColumns);
            $rowNumber = $index + 2;
            if ($documentNumber !== '') {
                $candidateDocuments[] = $documentNumber;
                $documentRows[$documentNumber][] = [
                    'row_number' => $rowNumber,
                    'first_name' => $rowData['first_name'] ?? '',
                    'last_name' => $rowData['last_name'] ?? '',
                ];
            }

            if ($registrationNumber !== null) {
                $candidateRegistrationNumbers[] = $registrationNumber;
                $registrationNumberRows[mb_strtoupper($registrationNumber)][] = $rowNumber;
            }

            $fileRows[] = [
                'row' => $row,
                'row_number' => $rowNumber,
                'document_number' => $documentNumber,
                'registration_number' => $registrationNumber,
                'data' => $rowData,
            ];
        }

        $duplicateMessagesByRow = [];
        $duplicateTypesByRow = [];
        $duplicateDocumentRowCount = 0;
        foreach ($documentRows as $documentNumber => $matchingRows) {
            if (count($matchingRows) < 2) {
                continue;
            }

            $rowNumbers = array_column($matchingRows, 'row_number');
            $duplicateMessage = 'Documento '.$documentNumber.' repetido en filas '.implode(', ', $rowNumbers).'.';
            $hasIdentityContradiction = false;
            for ($leftIndex = 0; $leftIndex < count($matchingRows); $leftIndex++) {
                for ($rightIndex = $leftIndex + 1; $rightIndex < count($matchingRows); $rightIndex++) {
                    foreach (['first_name', 'last_name'] as $identityField) {
                        $leftValue = $this->sanitizeString(trim($matchingRows[$leftIndex][$identityField]));
                        $rightValue = $this->sanitizeString(trim($matchingRows[$rightIndex][$identityField]));
                        if ($leftValue !== '' && $rightValue !== '' && $leftValue !== $rightValue) {
                            $hasIdentityContradiction = true;
                            break 3;
                        }
                    }
                }
            }

            if ($hasIdentityContradiction) {
                $duplicateMessage .= ' Contradicción de identidad: nombres o apellidos diferentes en filas '.implode(', ', $rowNumbers).'.';
            }

            foreach ($rowNumbers as $rowNumber) {
                $duplicateMessagesByRow[$rowNumber][] = $duplicateMessage;
                $duplicateTypesByRow[$rowNumber]['ci'] = true;
                $duplicateDocumentRowCount++;
            }
        }

        $duplicateRegistrationNumberRowCount = 0;
        foreach ($registrationNumberRows as $registrationNumber => $rowNumbers) {
            if (count($rowNumbers) < 2) {
                continue;
            }

            $duplicateMessage = 'RU '.$registrationNumber.' repetido en filas '.implode(', ', $rowNumbers).'.';
            foreach ($rowNumbers as $rowNumber) {
                $duplicateMessagesByRow[$rowNumber][] = $duplicateMessage;
                $duplicateTypesByRow[$rowNumber]['ru'] = true;
                $duplicateRegistrationNumberRowCount++;
            }
        }

        $existingBeneficiariesByCi = Beneficiary::withTrashed()
            ->where('document_type', 'CI')
            ->whereIn(DB::raw('UPPER(document_number)'), array_unique($candidateDocuments))
            ->get()
            ->keyBy(fn (Beneficiary $beneficiary) => $this->normalizeDocumentNumber($beneficiary->document_number));
        $existingRegistrationNumbers = BeneficiaryRegistrationNumber::query()
            ->whereIn('registration_number', array_unique($candidateRegistrationNumbers))
            ->get()
            ->keyBy('registration_number');

        $processedRows = [];
        $readyCount = 0;
        $duplicateCount = 0;
        $errorCount = 0;

        foreach ($fileRows as $fileRow) {
            $row = $fileRow['row'];
            $rowNumber = $fileRow['row_number'];
            $extracted = $fileRow['data'];
            $docNumber = $fileRow['document_number'];
            $extracted['registration_number'] = $fileRow['registration_number'];
            $existingBeneficiary = $existingBeneficiariesByCi->get($docNumber);
            $providedFields = $this->providedBeneficiaryFields($row, $mappedColumns, $extracted);

            $rowStatus = 'ready';
            $errorMsg = null;
            $unit = $this->resolveOrganizationalUnit($extracted['institution_or_department'] ?? null);
            $extracted['career_label'] = $unit?->name;
            $extracted['career_status'] = $unit ? 'identified' : 'pending';

            // Validación de campos mínimos obligatorios
            if (empty($docNumber)) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el número de documento / CI.';
            } elseif (mb_strlen($docNumber) > 50) {
                $rowStatus = 'error';
                $errorMsg = 'El CI no debe superar los 50 caracteres.';
            } elseif (! $existingBeneficiary && empty($extracted['first_name'])) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el nombre del estudiante.';
            } elseif (! $existingBeneficiary && empty($extracted['last_name'])) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el apellido del estudiante.';
            }

            $duplicateMessages = $duplicateMessagesByRow[$rowNumber] ?? [];
            if ($duplicateMessages !== [] && $rowStatus === 'ready') {
                $rowStatus = 'observed';
                $errorMsg = implode(' ', $duplicateMessages);
            }

            if ($rowStatus === 'ready' && ! $existingBeneficiary && $user?->isUnitScoped() && ! $user->canAccessOrganizationalUnit($unit?->id)) {
                $rowStatus = 'error';
                $errorMsg = $unit
                    ? 'La carrera pertenece a otra unidad. Para un evento conjunto, utilice la importación de su nómina.'
                    : 'Carrera pendiente de identificación. Corrija la columna CARRERA antes de importar.';
            } elseif ($rowStatus === 'ready' && ! $unit) {
                $errorMsg = 'Carrera pendiente de identificación; podrá completarla en el padrón.';
            }

            if ($rowStatus === 'ready' && $extracted['registration_number'] !== null) {
                $registrationNumber = $extracted['registration_number'];
                $storedRegistrationNumber = $existingRegistrationNumbers->get($registrationNumber);
                $rowRegistrationUnitId = $registrationUnitId
                    ?? ($user?->isUnitScoped() ? $user->organizational_unit_id : $unit?->id);

                if (mb_strlen($registrationNumber) > 50) {
                    $rowStatus = 'error';
                    $errorMsg = 'El RU no debe superar los 50 caracteres.';
                } elseif (! $rowRegistrationUnitId
                    || ! OrganizationalUnit::active()->whereKey($rowRegistrationUnitId)->exists()) {
                    $rowStatus = 'error';
                    $errorMsg = 'No se pudo determinar una unidad activa para el RU. Incluya una carrera o unidad reconocible en el archivo.';
                } elseif ($user?->isUnitScoped() && ! $user->canAccessOrganizationalUnit($rowRegistrationUnitId)) {
                    $rowStatus = 'error';
                    $errorMsg = 'No puede asociar RU a otra unidad organizacional.';
                } elseif ($storedRegistrationNumber && ($storedRegistrationNumber->beneficiary_id !== $existingBeneficiary?->id
                    || $storedRegistrationNumber->organizational_unit_id !== $rowRegistrationUnitId)) {
                    $rowStatus = 'error';
                    $errorMsg = 'Este RU ya pertenece a otro beneficiario o está asociado a otra unidad y no puede reasignarse.';
                } elseif ($existingBeneficiary && $existingBeneficiary->registrationNumbers()
                    ->where('organizational_unit_id', $rowRegistrationUnitId)
                    ->where('registration_number', '!=', $registrationNumber)
                    ->exists()) {
                    $rowStatus = 'error';
                    $errorMsg = 'El beneficiario ya tiene un RU registrado en la unidad seleccionada.';
                }
            }

            $category = 'observed';
            $observationTypes = $duplicateTypesByRow[$rowNumber] ?? [];
            if ($rowStatus === 'ready') {
                $category = $existingBeneficiary
                    ? ($this->hasImportedBeneficiaryCompletion($existingBeneficiary, $extracted, $providedFields, $user, $unit)
                        || ($extracted['registration_number'] !== null && ! $existingRegistrationNumbers->has($extracted['registration_number']))
                        ? 'complemented'
                        : 'already_registered')
                    : 'new';
                if ($category === 'complemented') {
                    $errorMsg = 'Se completarán únicamente los campos vacíos y/o se asociará el RU disponible.';
                } elseif ($category === 'already_registered') {
                    $errorMsg = 'Beneficiario ya registrado, sin cambios';
                }
                $readyCount++;
            } else {
                if ($duplicateMessages === []) {
                    $lowerErrorMessage = mb_strtolower((string) $errorMsg);
                    if (preg_match('/\bru\b/', $lowerErrorMessage) === 1) {
                        $observationTypes['ru'] = true;
                    }
                    if (preg_match('/\bci\b|\bdocumento\b/', $lowerErrorMessage) === 1) {
                        $observationTypes['ci'] = true;
                    }
                }
                $errorCount++;
            }

            $observationLabel = match (true) {
                isset($observationTypes['ru'], $observationTypes['ci']) => 'RU y CI observados',
                isset($observationTypes['ru']) => 'RU observado',
                isset($observationTypes['ci']) => 'CI observado',
                default => null,
            };

            $processedRows[] = [
                'row_number' => $rowNumber,
                'data' => $extracted,
                'registration_unit_id' => $registrationUnitId
                    ?? ($user?->isUnitScoped() ? $user->organizational_unit_id : $unit?->id),
                'provided_fields' => $providedFields,
                'status' => $rowStatus,
                'category' => $category,
                'observation_label' => $observationLabel,
                'message' => $errorMsg,
            ];

            if ($duplicateMessages !== []) {
                $duplicateCount++;
            }
        }

        $categoryCounts = collect($processedRows)->countBy('category');

        return [
            'headers' => $rawHeaders,
            'mapped_columns' => $mappedColumns,
            'registration_unit_id' => $registrationUnitId,
            'registration_unit_name' => $registrationUnitId ? OrganizationalUnit::find($registrationUnitId)?->name : null,
            'rows' => $processedRows,
            'summary' => [
                'total' => count($processedRows),
                'ready' => $readyCount,
                'duplicate_skip' => $duplicateCount,
                'error' => $errorCount,
                'new_count' => $categoryCounts->get('new', 0),
                'complemented_count' => $categoryCounts->get('complemented', 0),
                'already_registered_count' => $categoryCounts->get('already_registered', 0),
                'observed_count' => $categoryCounts->get('observed', 0),
                'duplicate_document_rows' => $duplicateDocumentRowCount,
                'duplicate_ru_rows' => $duplicateRegistrationNumberRowCount,
            ],
            'can_import' => $readyCount > 0,
        ];
    }

    /**
     * Ejecuta la inserción definitiva de los beneficiarios validados en base de datos bajo transacción.
     */
    /**
     * Imports new beneficiary records or reuses existing records while safely assigning optional RUs.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    public function executeImport(array $rows, User $user, ?int $registrationUnitId = null): array
    {
        return DB::transaction(function () use ($rows, $user, $registrationUnitId): array {
            $createdCount = 0;
            $reusedCount = 0;
            $complementedCount = 0;
            $alreadyRegisteredCount = 0;
            $registrationNumbersCreatedCount = 0;
            $skippedCount = 0;
            $errorCount = 0;
            $observedCount = collect($rows)->where('status', '!=', 'ready')->count();
            $pendingCareerCount = 0;
            $processedDocuments = [];
            $processedRegistrationNumbers = [];
            $candidateDocuments = collect($rows)
                ->filter(fn (array $item) => ($item['status'] ?? '') === 'ready')
                ->map(fn (array $item) => $this->normalizeDocumentNumber($item['data']['document_number'] ?? ''))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $existingBeneficiaries = Beneficiary::withTrashed()
                ->where('document_type', 'CI')
                ->whereIn(DB::raw('UPPER(document_number)'), $candidateDocuments)
                ->get(['id', 'document_type', 'document_number'])
                ->keyBy(fn (Beneficiary $beneficiary) => $this->normalizeDocumentNumber($beneficiary->document_number));

            if ($registrationUnitId !== null && ! OrganizationalUnit::active()->whereKey($registrationUnitId)->lockForUpdate()->exists()) {
                throw new AuthorizationException('La unidad seleccionada para asociar RU ya no está disponible.');
            }

            if ($user->isUnitScoped() && $registrationUnitId !== null
                && ! $user->canAccessOrganizationalUnit($registrationUnitId)) {
                throw new AuthorizationException('No puede importar RU para otra unidad organizacional.');
            }

            foreach ($rows as $item) {
                if (($item['status'] ?? '') !== 'ready') {
                    $skippedCount++;

                    continue;
                }

                $data = $item['data'] ?? [];
                $docNumber = $this->normalizeDocumentNumber($data['document_number'] ?? '');
                $registrationNumber = trim((string) ($data['registration_number'] ?? ''));

                if ($docNumber === '' || isset($processedDocuments[$docNumber])) {
                    $skippedCount++;
                    $errorCount++;
                    $observedCount++;

                    continue;
                }

                $processedDocuments[$docNumber] = true;
                $beneficiary = $existingBeneficiaries->get($docNumber);
                if ($beneficiary) {
                    $beneficiary = Beneficiary::withTrashed()->lockForUpdate()->find($beneficiary->id);
                }

                $unit = $this->resolveOrganizationalUnit($data['institution_or_department'] ?? null);
                if (! $beneficiary && $user->isUnitScoped() && ! $user->canAccessOrganizationalUnit($unit?->id)) {
                    $skippedCount++;
                    $pendingCareerCount++;
                    $errorCount++;
                    $observedCount++;

                    continue;
                }

                if (! $beneficiary && (empty($data['first_name']) || empty($data['last_name']))) {
                    $skippedCount++;
                    $errorCount++;
                    $observedCount++;

                    continue;
                }

                $existingRegistrationNumber = null;
                $rowRegistrationUnitId = isset($item['registration_unit_id'])
                    ? (int) $item['registration_unit_id']
                    : ($registrationUnitId ?? ($user->isUnitScoped() ? $user->organizational_unit_id : $unit?->id));

                if ($registrationNumber !== '') {
                    if (! $rowRegistrationUnitId
                        || ! OrganizationalUnit::active()->whereKey($rowRegistrationUnitId)->lockForUpdate()->exists()
                        || ($user->isUnitScoped() && ! $user->canAccessOrganizationalUnit($rowRegistrationUnitId))) {
                        $skippedCount++;
                        $errorCount++;
                        $observedCount++;

                        continue;
                    }

                    if (isset($processedRegistrationNumbers[$registrationNumber])) {
                        $skippedCount++;
                        $errorCount++;
                        $observedCount++;

                        continue;
                    }

                    $existingRegistrationNumber = BeneficiaryRegistrationNumber::query()
                        ->where('registration_number', $registrationNumber)
                        ->lockForUpdate()
                        ->first();

                    if ($existingRegistrationNumber
                        && ($existingRegistrationNumber->beneficiary_id !== $beneficiary?->id
                            || $existingRegistrationNumber->organizational_unit_id !== $rowRegistrationUnitId)) {
                        $skippedCount++;
                        $errorCount++;
                        $observedCount++;

                        continue;
                    }

                    if (! $existingRegistrationNumber && $beneficiary?->registrationNumbers()
                        ->where('organizational_unit_id', $rowRegistrationUnitId)->lockForUpdate()->exists()) {
                        $skippedCount++;
                        $errorCount++;
                        $observedCount++;

                        continue;
                    }
                }

                $registrationNumberWillBeAdded = $registrationNumber !== '' && ! $existingRegistrationNumber;
                $personalDataWillBeCompleted = $beneficiary && ! $user->isUnitScoped()
                    ? $this->hasImportedBeneficiaryCompletion($beneficiary, $data, $item['provided_fields'] ?? [], $user, $unit)
                    : false;

                if ($beneficiary) {
                    $wasTrashed = $beneficiary->trashed();
                    if ($beneficiary->trashed()) {
                        $beneficiary->restore();
                    }

                    if (! $user->isUnitScoped()) {
                        $this->fillMissingImportedBeneficiaryFields($beneficiary, $data, $item['provided_fields'] ?? []);
                        if ($beneficiary->primary_organizational_unit_id === null && $unit
                            && in_array('institution_or_department', $item['provided_fields'] ?? [], true)) {
                            $beneficiary->update(['primary_organizational_unit_id' => $unit->id]);
                        }
                    }
                    $reusedCount++;
                    if ($wasTrashed || $personalDataWillBeCompleted || $registrationNumberWillBeAdded) {
                        $complementedCount++;
                    } else {
                        $alreadyRegisteredCount++;
                    }
                } else {
                    $beneficiary = Beneficiary::create([
                        'document_type' => $data['document_type'] ?? 'CI',
                        'document_number' => $docNumber,
                        'first_name' => trim($data['first_name']),
                        'last_name' => trim($data['last_name']),
                        'academic_title' => ! empty($data['academic_title']) ? trim($data['academic_title']) : 'Univ.',
                        'institution_or_department' => ! empty($data['institution_or_department']) ? trim($data['institution_or_department']) : 'Facultad de Tecnología - UMSA',
                        'primary_organizational_unit_id' => $unit?->id,
                        'email' => ! empty($data['email']) ? strtolower(trim($data['email'])) : null,
                        'phone' => ! empty($data['phone']) ? trim($data['phone']) : null,
                        'notes' => 'Registrado mediante importación masiva el '.now()->format('d/m/Y H:i'),
                    ]);

                    $existingBeneficiaries[$docNumber] = $beneficiary;
                    $createdCount++;
                    if (! $unit) {
                        $pendingCareerCount++;
                    }
                }

                if ($registrationNumber !== '' && ! $existingRegistrationNumber) {
                    $beneficiary->registrationNumbers()->create([
                        'organizational_unit_id' => $rowRegistrationUnitId,
                        'registration_number' => $registrationNumber,
                    ]);
                    $registrationNumbersCreatedCount++;
                }

                if ($registrationNumber !== '') {
                    $processedRegistrationNumbers[$registrationNumber] = true;
                }
            }

            AuditLog::log(
                'beneficiaries_bulk_imported',
                "Importación masiva: {$createdCount} nuevos, {$complementedCount} complementados, {$alreadyRegisteredCount} ya registrados y {$observedCount} observados.",
                null,
                null,
                [
                    'created_count' => $createdCount,
                    'reused_count' => $reusedCount,
                    'complemented_count' => $complementedCount,
                    'already_registered_count' => $alreadyRegisteredCount,
                    'registration_numbers_created_count' => $registrationNumbersCreatedCount,
                    'skipped_count' => $skippedCount,
                    'error_count' => $errorCount,
                    'observed_count' => $observedCount,
                    'imported_by_user_id' => $user->id,
                ]
            );

            return [
                'created_count' => $createdCount,
                'reused_count' => $reusedCount,
                'complemented_count' => $complementedCount,
                'already_registered_count' => $alreadyRegisteredCount,
                'registration_numbers_created_count' => $registrationNumbersCreatedCount,
                'skipped_count' => $skippedCount,
                'error_count' => $errorCount,
                'observed_count' => $observedCount,
                'pending_career_count' => $pendingCareerCount,
                'total_processed' => count($rows),
            ];
        });
    }

    /**
     * Completes only empty beneficiary attributes whose columns contained values in the import.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $providedFields
     */
    private function fillMissingImportedBeneficiaryFields(Beneficiary $beneficiary, array $data, array $providedFields): void
    {
        $allowedFields = ['first_name', 'last_name', 'academic_title', 'institution_or_department', 'email', 'phone'];
        $updates = [];

        foreach (array_intersect($providedFields, $allowedFields) as $field) {
            $currentValue = $beneficiary->getAttribute($field);
            $newValue = $data[$field] ?? null;
            if ($field === 'email' && is_string($newValue)) {
                $newValue = strtolower(trim($newValue));
            } elseif (is_string($newValue)) {
                $newValue = trim($newValue);
            }

            if (($currentValue === null || (is_string($currentValue) && trim($currentValue) === ''))
                && $newValue !== null && $newValue !== '') {
                $updates[$field] = $newValue;
            }
        }

        if ($updates !== []) {
            $beneficiary->update($updates);
        }
    }

    /**
     * Determines whether an existing beneficiary has any permitted personal field or primary unit to complete.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $providedFields
     */
    private function hasImportedBeneficiaryCompletion(
        Beneficiary $beneficiary,
        array $data,
        array $providedFields,
        ?User $user,
        ?OrganizationalUnit $unit
    ): bool {
        if ($user?->isUnitScoped()) {
            return false;
        }

        foreach (['first_name', 'last_name', 'academic_title', 'institution_or_department', 'email', 'phone'] as $field) {
            $currentValue = $beneficiary->getAttribute($field);
            $newValue = $data[$field] ?? null;

            if (($currentValue === null || (is_string($currentValue) && trim($currentValue) === ''))
                && in_array($field, $providedFields, true)
                && $newValue !== null && trim((string) $newValue) !== '') {
                return true;
            }
        }

        return $beneficiary->primary_organizational_unit_id === null
            && $unit !== null
            && in_array('institution_or_department', $providedFields, true);
    }

    /**
     * Analiza una nómina (.xlsx o .csv) en el contexto de una Actividad Académica específica.
     * Clasifica a cada estudiante en:
     * - not_registered: No existe en el padrón y no se importará a la actividad.
     * - existing_student: Ya registrado en el padrón (se asociará a la actividad y se emitirá su certificado).
     * - already_certified: Ya cuenta con un certificado activo en esta actividad (se omitirá para evitar duplicados).
     * - error: Registro incompleto o inválido (falta CI o nombre).
     */
    public function parseAndPreviewForActivity(UploadedFile $file, Activity $activity, ?int $certificateTypeId = null): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rawRows = match ($extension) {
            'csv', 'txt' => $this->parseCsv($file->getRealPath()),
            'xlsx' => $this->parseXlsx($file->getRealPath()),
            'xls' => $this->parseXls($file->getRealPath()),
            default => throw new \InvalidArgumentException("Formato no soportado (.{$extension}). Utilice archivos .xlsx o .csv."),
        };

        if (empty($rawRows)) {
            return [
                'headers' => [],
                'mapped_columns' => [],
                'rows' => [],
                'summary' => [
                    'total' => 0,
                    'new_students' => 0,
                    'existing_students' => 0,
                    'not_registered' => 0,
                    'already_certified' => 0,
                    'errors' => 0,
                    'ready_to_certify' => 0,
                ],
                'error_message' => 'El archivo no contiene registros o está vacío.',
            ];
        }

        // 1. Cabeceras
        $rawHeaders = array_shift($rawRows);
        $mappedColumns = $this->mapBeneficiaryHeadersToFields($rawHeaders, $activity->requires_payment);

        // 2. Beneficiarios existentes indexados por CI normalizado -> objeto beneficiario
        $existingBeneficiariesByCi = Beneficiary::all()->mapWithKeys(function ($ben) {
            return [$this->normalizeDocumentNumber($ben->document_number) => $ben];
        })->all();

        // 3. Beneficiarios que YA tienen certificado activo en ESTA actividad
        $certQuery = Certificate::where('activity_id', $activity->id)
            ->notRevoked();
        if ($certificateTypeId) {
            $certQuery->where('certificate_type_id', $certificateTypeId);
        }
        $alreadyCertifiedBeneficiaryIds = $certQuery->pluck('beneficiary_id')
            ->flip()
            ->toArray();

        $lockedGrades = $activity->certificates()->notRevoked()
            ->orderBy('id')->get(['beneficiary_id', 'score', 'score_label'])->keyBy('beneficiary_id');
        $storedGrades = ActivityParticipant::where('activity_id', $activity->id)
            ->get(['beneficiary_id', 'score', 'score_label', 'payment_confirmed', 'amount_paid'])->keyBy('beneficiary_id');
        $paymentPendingCount = 0;

        $certType = $certificateTypeId ? CertificateType::find($certificateTypeId) : $activity->certificateType;
        $minScore = $activity->passingScoreForIssuance($certType);

        $processedRows = [];
        $newStudentsCount = 0;
        $existingStudentsCount = 0;
        $notRegisteredCount = 0;
        $alreadyCertifiedCount = 0;
        $failingStudentsCount = 0;
        $unscoredStudentsCount = 0;
        $ineligibleCareerCount = 0;
        $errorCount = 0;
        $seenInFile = [];

        foreach ($rawRows as $index => $row) {
            if ($this->isRowEmpty($row)) {
                continue;
            }

            $extracted = $this->extractRowData($row, $mappedColumns);
            $docNumber = $this->normalizeDocumentNumber($extracted['document_number'] ?? '');
            $extracted['registration_number'] = $this->extractRegistrationNumber($row, $mappedColumns);

            $rowStatus = null;
            $errorMsg = null;
            $existingBenId = null;
            $studentUnitId = null;
            $registrationNumberId = null;

            if (! empty($extracted['amount_paid_error'])) {
                $rowStatus = 'error';
                $errorMsg = $extracted['amount_paid_error'];
            } elseif (! empty($extracted['score_error'])) {
                $rowStatus = 'error';
                $errorMsg = $extracted['score_error'];
            } elseif (empty($docNumber)) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el número de documento / CI.';
            } elseif (! isset($existingBeneficiariesByCi[$docNumber])) {
                $rowStatus = 'not_registered';
                $errorMsg = 'No registrado';
            } elseif (empty($extracted['first_name'])) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el nombre del estudiante.';
            } elseif (empty($extracted['last_name'])) {
                $rowStatus = 'error';
                $errorMsg = 'Falta el apellido del estudiante.';
            } elseif (isset($seenInFile[$docNumber])) {
                // Repetido en el mismo archivo
                $rowStatus = 'already_certified';
                $errorMsg = 'CI repetido dentro del mismo archivo (se omitirá la repetición).';
            } else {
                // El estudiante YA existe en el padrón
                $existingBen = $existingBeneficiariesByCi[$docNumber];
                $existingBenId = $existingBen->id;
                $studentUnitId = $existingBen->primary_organizational_unit_id;

                if ($extracted['registration_number'] !== null) {
                    $registrationNumber = $existingBen->registrationNumbers()
                        ->where('registration_number', $extracted['registration_number'])
                        ->first();

                    if (! $registrationNumber) {
                        $rowStatus = 'error';
                        $errorMsg = 'El RU no corresponde al beneficiario identificado por el CI.';
                    } else {
                        $registrationNumberId = $registrationNumber->id;
                        $studentUnitId = $registrationNumber->organizational_unit_id;
                    }
                }

                if ($lockedGrades->has($existingBenId)) {
                    $grade = $storedGrades->get($existingBenId) ?? $lockedGrades->get($existingBenId);
                    $extracted['score'] = $grade->score;
                    $extracted['score_label'] = $grade->score_label;
                }

                if (! $certType?->supportsScore()) {
                    $extracted['score'] = null;
                    $extracted['score_label'] = null;
                }

                if ($rowStatus === 'error') {
                    // RU inválido para este beneficiario: no se considera para la actividad.
                } elseif (isset($alreadyCertifiedBeneficiaryIds[$existingBenId])) {
                    // Ya tiene certificado en este evento
                    $rowStatus = 'already_certified';
                    $errorMsg = 'Ya posee certificado emitido en esta actividad (se omitirá automáticamente).';
                } else {
                    // Existe en padrón, pero es nuevo en este evento
                    $rowStatus = 'existing_student';
                    $errorMsg = 'Registrado en padrón. Se asociará a la actividad y se emitirá su certificado.';
                }
            }

            // Resolver carrera si aún no está asignada
            if ($extracted['registration_number'] === null && ! $studentUnitId && ! empty($extracted['institution_or_department'])) {
                $matchedUnit = $this->resolveOrganizationalUnit($extracted['institution_or_department']);
                $studentUnitId = $matchedUnit?->id;
            }

            // Validación de carrera autorizada según resolución
            if ($rowStatus === 'existing_student' && ! $activity->isCareerAllowed($studentUnitId)) {
                $rowStatus = 'ineligible_career';
                $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricciones del evento';
                $errorMsg = "Carrera no autorizada ({$resText}). Se agregará a la nómina como observado sin emitir certificado.";
            }

            // Validación de aprobación si el tipo de certificado evalúa notas
            if ($minScore !== null && $rowStatus === 'existing_student') {
                $rawScore = $extracted['score'] ?? null;
                $scoreNum = ($rawScore !== null && $rawScore !== '') ? (float) $rawScore : null;

                if ($scoreNum === null) {
                    $rowStatus = 'unscored_student';
                    $errorMsg = 'Sin calificación registrada. Se agregará a la nómina pero no califica para emisión de certificado hasta calificar.';
                } elseif ($scoreNum < $minScore) {
                    $rowStatus = 'failing_student';
                    $errorMsg = "Estudiante reprobado ({$scoreNum} pts < {$minScore} pts). Se registrará en la nómina como observado sin emitir certificado.";
                }
            }

            if ($rowStatus === 'existing_student') {
                $seenInFile[$docNumber] = true;
                $existingStudentsCount++;
            } elseif ($rowStatus === 'ineligible_career') {
                $seenInFile[$docNumber] = true;
                $ineligibleCareerCount++;
            } elseif ($rowStatus === 'failing_student') {
                $seenInFile[$docNumber] = true;
                $failingStudentsCount++;
            } elseif ($rowStatus === 'unscored_student') {
                $seenInFile[$docNumber] = true;
                $unscoredStudentsCount++;
            } elseif ($rowStatus === 'already_certified') {
                $alreadyCertifiedCount++;
            } elseif ($rowStatus === 'not_registered') {
                $notRegisteredCount++;
            } else {
                $errorCount++;
            }

            $storedParticipant = $existingBenId !== null ? $storedGrades->get($existingBenId) : null;
            $amountPaid = $storedParticipant?->amount_paid;
            $reportedAmountPaid = $extracted['amount_paid'];
            $hasReportedAmountPaid = $activity->requires_payment
                && $reportedAmountPaid !== null
                && (float) $reportedAmountPaid > 0;
            $paymentConfirmed = ! $activity->requires_payment || (bool) ($storedParticipant?->payment_confirmed ?? false);

            if ($hasReportedAmountPaid) {
                $amountPaid = number_format((float) $reportedAmountPaid, 2, '.', '');
                $paymentConfirmed = (float) $reportedAmountPaid >= (float) $activity->cost_amount;
            }

            if ($activity->requires_payment && ! $paymentConfirmed && $rowStatus === 'existing_student') {
                $paymentPendingCount++;
                $errorMsg = (float) $amountPaid > 0
                    ? 'Se registrará en la nómina como pendiente. Abonó Bs '.number_format((float) $amountPaid, 2).' / '.number_format((float) $activity->cost_amount, 2).'.'
                    : 'Se registrará en la nómina con confirmación de pago pendiente.';
            }

            $processedRows[] = [
                'row_number' => $index + 2,
                'data' => $extracted,
                'original_row' => $row,
                'status' => $rowStatus,
                'beneficiary_id' => $existingBenId,
                'registration_number_id' => $registrationNumberId,
                'payment_confirmed' => $paymentConfirmed,
                'amount_paid' => $amountPaid,
                'message' => $errorMsg,
            ];
        }

        $readyToCertify = $newStudentsCount + $existingStudentsCount - $paymentPendingCount;

        return [
            'headers' => $rawHeaders,
            'mapped_columns' => $mappedColumns,
            'rows' => $processedRows,
            'summary' => [
                'total' => count($processedRows),
                'new_students' => $newStudentsCount,
                'existing_students' => $existingStudentsCount,
                'not_registered' => $notRegisteredCount,
                'already_certified' => $alreadyCertifiedCount,
                'ineligible_career' => $ineligibleCareerCount,
                'failing_students' => $failingStudentsCount,
                'unscored_students' => $unscoredStudentsCount,
                'errors' => $errorCount,
                'ready_to_certify' => $readyToCertify,
                'payment_pending' => $paymentPendingCount,
            ],
            'can_import' => $existingStudentsCount > 0,
            'payment_confirmation_required' => $activity->requires_payment,
        ];
    }

    /**
     * Ejecuta la emisión masiva bajo transacción:
     * - Procesa unicamente beneficiarios registrados previamente en el padron general.
     * - Emite certificados solo a participantes ya registrados.
     * - Omite a los ya certificados y filas con error
     */
    public function executeActivityBulkIssuance(
        array $rows,
        Activity $activity,
        int $certificateTypeId,
        ?int $templateId,
        string $issueDate,
        User $user,
        CertificateService $certificateService
    ): array {
        if (! $user->canAccessOrganizationalUnit($activity->organizational_unit_id)) {
            throw new AuthorizationException('No puede gestionar la nómina de otra carrera o unidad.');
        }

        return DB::transaction(function () use ($rows, $activity, $certificateTypeId, $templateId, $issueDate, $user, $certificateService) {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            $issuedCount = 0;
            $newStudentsCount = 0;
            $existingStudentsCount = 0;
            $skippedCount = 0;
            $failingCount = 0;
            $unscoredCount = 0;
            $ineligibleCount = 0;
            $duplicateCount = 0;
            $invalidCount = 0;
            $paymentPendingCount = 0;
            $beneficiariesUpdatedCount = 0;
            $participantEnrollmentSummary = [
                'enrolled_count' => 0,
                'updated_count' => 0,
                'new_students_count' => 0,
                'beneficiaries_updated_count' => 0,
                'already_enrolled_count' => 0,
                'locked_count' => 0,
                'error_count' => 0,
                'total_processed' => count($rows),
            ];

            $certType = CertificateType::find($certificateTypeId);
            $minScore = $activity->passingScoreForIssuance($certType);

            // Cache de beneficiarios existentes
            $existingBeneficiariesByCi = Beneficiary::all()->mapWithKeys(function ($ben) {
                return [$this->normalizeDocumentNumber($ben->document_number) => $ben];
            })->all();

            // Certificados existentes en la actividad
            $alreadyCertifiedBeneficiaryIds = Certificate::where('activity_id', $activity->id)
                ->where('certificate_type_id', $certificateTypeId)
                ->notRevoked()
                ->pluck('beneficiary_id')
                ->flip()
                ->toArray();

            $lockedGrades = $activity->certificates()->notRevoked()
                ->orderBy('id')->get(['beneficiary_id', 'score', 'score_label'])->keyBy('beneficiary_id');
            $enrolledParticipants = ActivityParticipant::where('activity_id', $activity->id)->get()->keyBy('beneficiary_id');
            $processedDocuments = [];

            foreach ($rows as $item) {
                $status = $item['status'] ?? '';
                if (! in_array($status, ['new_student', 'existing_student', 'ineligible_career', 'failing_student', 'unscored_student', 'already_certified'], true)) {
                    $skippedCount++;
                    if ($status === 'already_certified') {
                        $duplicateCount++;
                    } else {
                        $invalidCount++;
                    }

                    continue;
                }

                $data = $item['data'] ?? [];
                $docNumber = $this->normalizeDocumentNumber($data['document_number'] ?? '');

                if (empty($docNumber) || empty($data['first_name']) || empty($data['last_name'])) {
                    $skippedCount++;
                    $invalidCount++;

                    continue;
                }

                // 1. Localizar exclusivamente beneficiarios ya registrados por CI.
                if (isset($processedDocuments[$docNumber])) {
                    $skippedCount++;
                    $duplicateCount++;

                    continue;
                }
                $processedDocuments[$docNumber] = true;

                $beneficiary = $existingBeneficiariesByCi[$docNumber] ?? null;
                if (! $beneficiary) {
                    $skippedCount++;
                    $invalidCount++;

                    continue;
                }

                $registrationNumber = trim((string) ($data['registration_number'] ?? ''));
                $registrationNumberRecord = null;
                if ($registrationNumber !== '') {
                    $registrationNumberRecord = $beneficiary->registrationNumbers()
                        ->where('registration_number', $registrationNumber)
                        ->first();

                    if (! $registrationNumberRecord) {
                        $skippedCount++;
                        $invalidCount++;

                        continue;
                    }
                }

                $resolvedUnit = ! empty($data['institution_or_department']) ? $this->resolveOrganizationalUnit($data['institution_or_department']) : null;
                $studentUnitId = $registrationNumberRecord?->organizational_unit_id
                    ?? $beneficiary->primary_organizational_unit_id
                    ?? $resolvedUnit?->id;

                if ($registrationNumberRecord === null && ! $beneficiary->primary_organizational_unit_id && $resolvedUnit) {
                    $beneficiary->update(['primary_organizational_unit_id' => $resolvedUnit->id]);
                    $beneficiariesUpdatedCount++;
                }

                if ($status === 'existing_student') {
                    $existingStudentsCount++;
                }

                if ($lockedGrades->has($beneficiary->id)) {
                    $grade = $enrolledParticipants->get($beneficiary->id) ?? $lockedGrades->get($beneficiary->id);
                    $data['score'] = $grade->score;
                    $data['score_label'] = $grade->score_label;
                }

                // 2. Verificar que la carrera esté autorizada en este evento según resolución
                $isAllowedCareer = $activity->isCareerAllowed($studentUnitId);
                if (! $isAllowedCareer) {
                    $skippedCount++;
                    $ineligibleCount++;
                    $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricción de unidad';
                    $activity->participants()->syncWithoutDetaching([
                        $beneficiary->id => [
                            'role' => 'Participante',
                            'status' => 'observado',
                            'registration_number_id' => $registrationNumberRecord?->id,
                            'career_eligible' => false,
                            'ineligibility_reason' => "Carrera no autorizada ({$resText})",
                            'score' => isset($data['score']) && $data['score'] !== '' ? (float) $data['score'] : null,
                            'score_label' => $data['score_label'] ?? null,
                        ],
                    ]);

                    continue;
                }

                // 3. Verificar que no tenga certificado ya emitido para esta actividad
                if (isset($alreadyCertifiedBeneficiaryIds[$beneficiary->id])) {
                    $skippedCount++;
                    $duplicateCount++;

                    continue;
                }

                // 4. Validación de aprobación reglamentaria: si exige puntaje, omitir a reprobados o sin nota
                $rawScore = $data['score'] ?? null;
                $scoreNum = ($rawScore !== null && $rawScore !== '') ? (float) $rawScore : null;

                if ($minScore !== null) {
                    if ($scoreNum === null) {
                        $unscoredCount++;
                        $skippedCount++;
                        $activity->participants()->syncWithoutDetaching([
                            $beneficiary->id => [
                                'role' => 'Participante',
                                'status' => 'observado',
                                'registration_number_id' => $registrationNumberRecord?->id,
                                'career_eligible' => true,
                                'ineligibility_reason' => null,
                                'score' => null,
                                'score_label' => $data['score_label'] ?? null,
                            ],
                        ]);

                        continue;
                    }
                    if ($scoreNum < $minScore) {
                        $failingCount++;
                        $skippedCount++;
                        $activity->participants()->syncWithoutDetaching([
                            $beneficiary->id => [
                                'role' => 'Participante',
                                'status' => 'reprobado',
                                'registration_number_id' => $registrationNumberRecord?->id,
                                'career_eligible' => true,
                                'ineligibility_reason' => null,
                                'score' => $scoreNum,
                                'score_label' => $data['score_label'] ?? null,
                            ],
                        ]);

                        continue;
                    }
                }

                if ($activity->requires_payment) {
                    $enrollmentResult = $this->enrollParticipantsFromRows(
                        [$item],
                        $activity,
                        $user,
                        self::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE,
                        false
                    );
                    foreach (['enrolled_count', 'updated_count', 'already_enrolled_count', 'locked_count', 'error_count'] as $countKey) {
                        $participantEnrollmentSummary[$countKey] += $enrollmentResult[$countKey];
                    }
                    $confirmed = ActivityParticipant::where('activity_id', $activity->id)
                        ->where('beneficiary_id', $beneficiary->id)->lockForUpdate()->value('payment_confirmed');
                    if (! $confirmed) {
                        $paymentPendingCount++;
                        $skippedCount++;

                        continue;
                    }
                    if ($activity->certificates()->where('beneficiary_id', $beneficiary->id)
                        ->where('certificate_type_id', $certificateTypeId)->notRevoked()->lockForUpdate()->value('id')) {
                        $duplicateCount++;
                        $skippedCount++;

                        continue;
                    }
                }

                // 5. Emitir el certificado institucional con snapshot inmutable y token QR
                $activity->participants()->syncWithoutDetaching([
                    $beneficiary->id => [
                        'role' => 'Participante',
                        'status' => 'inscrito',
                        'registration_number_id' => $registrationNumberRecord?->id,
                        'career_eligible' => true,
                        'ineligibility_reason' => null,
                        'score' => $scoreNum,
                        'score_label' => $data['score_label'] ?? null,
                    ],
                ]);

                $certificateService->issueCertificate([
                    'beneficiary_id' => $beneficiary->id,
                    'activity_id' => $activity->id,
                    'certificate_type_id' => $certificateTypeId,
                    'certificate_template_id' => $templateId,
                    'issue_date' => $issueDate,
                    'score' => $scoreNum,
                    'score_label' => $data['score_label'] ?? null,
                ], $user, recordAudit: false);

                $activity->participants()->syncWithoutDetaching([
                    $beneficiary->id => [
                        'role' => 'Participante',
                        'status' => 'certificado',
                        'registration_number_id' => $registrationNumberRecord?->id,
                        'career_eligible' => true,
                        'ineligibility_reason' => null,
                        'score' => $scoreNum,
                        'score_label' => $data['score_label'] ?? null,
                    ],
                ]);

                $alreadyCertifiedBeneficiaryIds[$beneficiary->id] = true;
                $issuedCount++;
            }

            // Registrar en auditoría
            $participantEnrollmentSummary['new_students_count'] = $newStudentsCount;
            $participantEnrollmentSummary['beneficiaries_updated_count'] = $beneficiariesUpdatedCount;

            if ($this->hasParticipantEnrollmentChanges($participantEnrollmentSummary)) {
                $this->logParticipantEnrollmentSummary($activity, $user, self::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE, $participantEnrollmentSummary);
            }

            AuditLog::log(
                'activity_bulk_certified',
                "Emision masiva de actividad '{$activity->name}': {$issuedCount} certificados emitidos ({$existingStudentsCount} beneficiarios existentes asociados, {$failingCount} reprobados omitidos, {$skippedCount} omitidos).",
                $activity,
                null,
                [
                    'activity_id' => $activity->id,
                    'activity_name' => $activity->name,
                    'source' => self::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE,
                    'issued_count' => $issuedCount,
                    'new_students_count' => $newStudentsCount,
                    'existing_students_count' => $existingStudentsCount,
                    'skipped_count' => $skippedCount,
                    'failing_count' => $failingCount,
                    'unscored_count' => $unscoredCount,
                    'ineligible_count' => $ineligibleCount,
                    'duplicate_count' => $duplicateCount,
                    'invalid_count' => $invalidCount,
                    'payment_pending_count' => $paymentPendingCount,
                    'participants_enrolled_count' => $participantEnrollmentSummary['enrolled_count'],
                    'participants_updated_count' => $participantEnrollmentSummary['updated_count'],
                    'participants_already_enrolled_count' => $participantEnrollmentSummary['already_enrolled_count'],
                    'total_processed' => count($rows),
                    'executed_by_user_id' => $user->id,
                ]
            );

            return [
                'issued_count' => $issuedCount,
                'new_students_count' => $newStudentsCount,
                'existing_students_count' => $existingStudentsCount,
                'skipped_count' => $skippedCount,
                'failing_count' => $failingCount,
                'min_passing_score' => $minScore,
                'unscored_count' => $unscoredCount,
                'ineligible_count' => $ineligibleCount,
                'duplicate_count' => $duplicateCount,
                'invalid_count' => $invalidCount,
                'payment_pending_count' => $paymentPendingCount,
                'total_processed' => count($rows),
            ];
        }, attempts: 3);
    }

    /**
     * Registra a los participantes de una nómina en la lista de la actividad (activity_participants)
     * sin emitir certificados aún.
     */
    public function enrollParticipantsFromRows(
        array $rows,
        Activity $activity,
        User $user,
        string $auditSource = self::AUDIT_SOURCE_ROSTER_IMPORT,
        bool $recordAuditSummary = true
    ): array {
        if (! $user->canAccessOrganizationalUnit($activity->organizational_unit_id)) {
            throw new AuthorizationException('No puede gestionar la nómina de otra carrera o unidad.');
        }

        return DB::transaction(function () use ($rows, $activity, $user, $auditSource, $recordAuditSummary) {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            if (! $user->canAccessOrganizationalUnit($activity->organizational_unit_id)) {
                throw new AuthorizationException('No puede gestionar la nómina de otra carrera o unidad.');
            }
            $enrolledCount = 0;
            $newStudentsCount = 0;
            $alreadyEnrolledCount = 0;
            $lockedCount = 0;
            $errorCount = 0;
            $updatedCount = 0;
            $beneficiariesUpdatedCount = 0;

            $certType = $activity->certificateType;
            $minScore = $certType?->supportsScore() ? $activity->min_passing_score : null;
            $supportsScore = $certType?->supportsScore() ?? false;

            $existingBeneficiariesByCi = Beneficiary::all()->mapWithKeys(function ($ben) {
                return [$this->normalizeDocumentNumber($ben->document_number) => $ben];
            })->all();

            $currentlyEnrolledParticipants = ActivityParticipant::query()
                ->where('activity_id', $activity->id)
                ->get()
                ->keyBy('beneficiary_id');
            $issuedCertificates = $activity->certificates()->notRevoked()->pluck('beneficiary_id')->flip();

            foreach ($rows as $item) {
                $rowStatus = $item['status'] ?? null;
                if ($rowStatus !== null && ! in_array($rowStatus, [
                    'existing_student',
                    'ineligible_career',
                    'failing_student',
                    'unscored_student',
                ], true)) {
                    $errorCount++;

                    continue;
                }

                $data = $item['data'] ?? [];
                $docNumber = $this->normalizeDocumentNumber($data['document_number'] ?? '');

                if (empty($docNumber) || empty($data['first_name']) || empty($data['last_name'])) {
                    $errorCount++;

                    continue;
                }

                $beneficiary = $existingBeneficiariesByCi[$docNumber] ?? null;
                if (! $beneficiary) {
                    $errorCount++;

                    continue;
                }

                $registrationNumber = trim((string) ($data['registration_number'] ?? ''));
                $registrationNumberRecord = null;
                if ($registrationNumber !== '') {
                    $registrationNumberRecord = $beneficiary->registrationNumbers()
                        ->where('registration_number', $registrationNumber)
                        ->first();

                    if (! $registrationNumberRecord) {
                        $errorCount++;

                        continue;
                    }
                }

                $resolvedUnit = ! empty($data['institution_or_department']) ? $this->resolveOrganizationalUnit($data['institution_or_department']) : null;
                if (isset($issuedCertificates[$beneficiary->id])) {
                    $alreadyEnrolledCount++;
                    $lockedCount++;

                    continue;
                }

                $studentUnitId = $registrationNumberRecord?->organizational_unit_id
                    ?? $beneficiary->primary_organizational_unit_id
                    ?? $resolvedUnit?->id;

                if ($registrationNumberRecord === null && ! $beneficiary->primary_organizational_unit_id && $resolvedUnit) {
                    $beneficiary->update(['primary_organizational_unit_id' => $resolvedUnit->id]);
                    $beneficiariesUpdatedCount++;
                }

                $rawScore = $data['score'] ?? null;
                $scoreNum = $supportsScore && $rawScore !== null && $rawScore !== '' ? (float) $rawScore : null;
                $scoreLabel = $supportsScore && ! empty($data['score_label']) ? trim((string) $data['score_label']) : null;
                $isFailing = $minScore !== null && $scoreNum !== null && $scoreNum < $minScore;
                $hasImportedAmountPaid = $activity->requires_payment
                    && is_numeric($data['amount_paid'] ?? null)
                    && (float) $data['amount_paid'] > 0;
                $importedAmountPaid = $hasImportedAmountPaid
                    ? number_format((float) $data['amount_paid'], 2, '.', '')
                    : null;
                $importedPaymentConfirmed = $hasImportedAmountPaid
                    && (float) $data['amount_paid'] >= (float) $activity->cost_amount;

                $isAllowedCareer = $activity->isCareerAllowed($studentUnitId);
                $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricción de unidad';
                $ineligibilityReason = $isAllowedCareer ? null : "Carrera no autorizada ({$resText})";

                if ($currentlyEnrolledParticipants->has($beneficiary->id)) {
                    if (isset($data['score']) || isset($data['score_label']) || ! $isAllowedCareer || $registrationNumberRecord !== null || $hasImportedAmountPaid) {
                        $updateData = array_filter([
                            'score' => $scoreNum,
                            'score_label' => $scoreLabel,
                            'career_eligible' => $isAllowedCareer,
                            'ineligibility_reason' => $ineligibilityReason,
                            'registration_number_id' => $registrationNumberRecord?->id,
                        ], fn ($v) => $v !== null);

                        if ($hasImportedAmountPaid) {
                            $updateData['amount_paid'] = $importedAmountPaid;
                            $updateData['payment_confirmed'] = $importedPaymentConfirmed;
                        }

                        if (! $supportsScore) {
                            $updateData['score'] = null;
                            $updateData['score_label'] = null;
                        }

                        if (! $isAllowedCareer) {
                            $updateData['status'] = 'observado';
                        } elseif ($isFailing) {
                            $updateData['status'] = 'reprobado';
                        } elseif ($scoreNum !== null) {
                            $updateData['status'] = 'inscrito';
                        }
                        $participant = $currentlyEnrolledParticipants->get($beneficiary->id);
                        $hasChanges = collect($updateData)->contains(fn (mixed $value, string $key): bool => $this->pivotValueHasChanged($key, $participant->getAttribute($key), $value));

                        if ($hasChanges) {
                            $activity->participants()->updateExistingPivot($beneficiary->id, $updateData);
                            foreach ($updateData as $key => $value) {
                                $participant->setAttribute($key, $value);
                            }
                            $updatedCount++;
                        }
                    }
                    $alreadyEnrolledCount++;

                    continue;
                }

                // Verificar si ya cuenta con certificado emitido previamente en esta actividad
                $hasCert = Certificate::where('activity_id', $activity->id)
                    ->where('beneficiary_id', $beneficiary->id)
                    ->notRevoked()
                    ->exists();

                $participantStatus = ! $isAllowedCareer ? 'observado' : ($hasCert ? 'certificado' : ($isFailing ? 'reprobado' : 'inscrito'));

                $activity->participants()->attach($beneficiary->id, [
                    'role' => 'Participante',
                    'status' => $participantStatus,
                    'registration_number_id' => $registrationNumberRecord?->id,
                    'career_eligible' => $isAllowedCareer,
                    'ineligibility_reason' => $ineligibilityReason,
                    'score' => $scoreNum,
                    'score_label' => $scoreLabel,
                    'payment_confirmed' => $importedPaymentConfirmed,
                    'amount_paid' => $importedAmountPaid,
                ]);

                $currentlyEnrolledParticipants->put($beneficiary->id, new ActivityParticipant([
                    'activity_id' => $activity->id,
                    'beneficiary_id' => $beneficiary->id,
                    'role' => 'Participante',
                    'status' => $participantStatus,
                    'registration_number_id' => $registrationNumberRecord?->id,
                    'career_eligible' => $isAllowedCareer,
                    'ineligibility_reason' => $ineligibilityReason,
                    'score' => $scoreNum,
                    'score_label' => ! empty($data['score_label']) ? trim((string) $data['score_label']) : null,
                    'payment_confirmed' => $importedPaymentConfirmed,
                    'amount_paid' => $importedAmountPaid,
                ]));
                $enrolledCount++;
            }

            $summary = [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'source' => $auditSource,
                'enrolled_count' => $enrolledCount,
                'updated_count' => $updatedCount,
                'new_students_count' => $newStudentsCount,
                'beneficiaries_updated_count' => $beneficiariesUpdatedCount,
                'already_enrolled_count' => $alreadyEnrolledCount,
                'locked_count' => $lockedCount,
                'error_count' => $errorCount,
                'total_processed' => count($rows),
                'executed_by_user_id' => $user->id,
            ];

            if ($recordAuditSummary && $this->hasParticipantEnrollmentChanges($summary)) {
                AuditLog::log(
                    'activity_participants_enrolled',
                    "Nomina actualizada en '{$activity->name}': {$enrolledCount} participantes agregados ({$alreadyEnrolledCount} ya estaban en la lista).",
                    $activity,
                    null,
                    $summary
                );
            }

            return [
                'enrolled_count' => $enrolledCount,
                'updated_count' => $updatedCount,
                'new_students_count' => $newStudentsCount,
                'beneficiaries_updated_count' => $beneficiariesUpdatedCount,
                'already_enrolled_count' => $alreadyEnrolledCount,
                'locked_count' => $lockedCount,
                'error_count' => $errorCount,
                'total_processed' => count($rows),
            ];
        }, attempts: 3);
    }

    /**
     * Emite masivamente los certificados para los participantes registrados en la nómina de la actividad
     * que se encuentren pendientes de certificado, omitiendo automáticamente a estudiantes reprobados.
     */
    public function issueCertificatesToActivityParticipants(
        Activity $activity,
        int $certificateTypeId,
        ?int $templateId,
        string $issueDate,
        User $user,
        CertificateService $certificateService,
        ?array $selectedBeneficiaryIds = null,
        string $auditSource = self::AUDIT_SOURCE_ACTIVITY_ROSTER
    ): array {
        if (! $user->canAccessOrganizationalUnit($activity->organizational_unit_id)) {
            throw new AuthorizationException('No puede emitir certificados de otra carrera o unidad.');
        }

        return DB::transaction(function () use ($activity, $certificateTypeId, $templateId, $issueDate, $user, $certificateService, $selectedBeneficiaryIds, $auditSource) {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            $query = $activity->participants();
            if (! empty($selectedBeneficiaryIds)) {
                $query->whereIn('beneficiaries.id', $selectedBeneficiaryIds);
            }
            $participants = $query->get();

            $certType = CertificateType::find($certificateTypeId);
            $minScore = $activity->passingScoreForIssuance($certType);

            $issuedCount = 0;
            $skippedCount = 0;
            $failingCount = 0;
            $unscoredCount = 0;
            $paymentPendingCount = 0;
            $duplicateCount = 0;

            $alreadyCertifiedBeneficiaryIds = Certificate::where('activity_id', $activity->id)
                ->where('certificate_type_id', $certificateTypeId)
                ->notRevoked()
                ->pluck('beneficiary_id')
                ->flip()
                ->toArray();

            $ineligibleCount = 0;

            foreach ($participants as $participant) {
                if (isset($alreadyCertifiedBeneficiaryIds[$participant->id])) {
                    $skippedCount++;
                    $duplicateCount++;
                    $activity->participants()->updateExistingPivot($participant->id, ['status' => 'certificado']);

                    continue;
                }

                // Validación de carrera autorizada según resolución
                $isAllowedCareer = $activity->isParticipantCareerAllowed($participant, $participant->registration_number_id);
                if (! $isAllowedCareer) {
                    $ineligibleCount++;
                    $resText = $activity->resolution_number ? "según Resolución {$activity->resolution_number}" : 'por restricción de unidad';
                    $activity->participants()->updateExistingPivot($participant->id, [
                        'status' => 'observado',
                        'career_eligible' => false,
                        'ineligibility_reason' => $participant->pivot->ineligibility_reason ?? "Carrera no autorizada ({$resText})",
                    ]);

                    continue;
                }

                $score = $participant->pivot->score !== null ? (float) $participant->pivot->score : null;

                // Validación de aprobación reglamentaria: si el tipo exige puntaje, omitir reprobados o sin nota
                if ($minScore !== null) {
                    if ($score === null) {
                        $unscoredCount++;
                        $activity->participants()->updateExistingPivot($participant->id, ['status' => 'observado']);

                        continue;
                    }
                    if ($score < $minScore) {
                        $failingCount++;
                        $activity->participants()->updateExistingPivot($participant->id, ['status' => 'reprobado']);

                        continue;
                    }
                }

                if ($activity->requires_payment) {
                    $confirmed = ActivityParticipant::where('activity_id', $activity->id)
                        ->where('beneficiary_id', $participant->id)->lockForUpdate()->value('payment_confirmed');
                    if (! $confirmed) {
                        $paymentPendingCount++;
                        $skippedCount++;

                        continue;
                    }
                    if ($activity->certificates()->where('beneficiary_id', $participant->id)
                        ->where('certificate_type_id', $certificateTypeId)->notRevoked()->lockForUpdate()->value('id')) {
                        $duplicateCount++;
                        $skippedCount++;

                        continue;
                    }
                }

                $certificateService->issueCertificate([
                    'beneficiary_id' => $participant->id,
                    'activity_id' => $activity->id,
                    'certificate_type_id' => $certificateTypeId,
                    'certificate_template_id' => $templateId,
                    'issue_date' => $issueDate,
                    'score' => $score,
                    'score_label' => $participant->pivot->score_label ?? null,
                ], $user, recordAudit: false);

                $activity->participants()->updateExistingPivot($participant->id, ['status' => 'certificado', 'career_eligible' => true, 'ineligibility_reason' => null]);
                $alreadyCertifiedBeneficiaryIds[$participant->id] = true;
                $issuedCount++;
            }

            AuditLog::log(
                'activity_bulk_certified',
                "Emisión masiva a la nómina de '{$activity->name}': {$issuedCount} certificados emitidos, {$skippedCount} omitidos por duplicados o requisitos.",
                $activity,
                null,
                [
                    'activity_id' => $activity->id,
                    'activity_name' => $activity->name,
                    'source' => $auditSource,
                    'issued_count' => $issuedCount,
                    'payment_pending_count' => $paymentPendingCount,
                    'failing_count' => $failingCount,
                    'unscored_count' => $unscoredCount,
                    'ineligible_count' => $ineligibleCount,
                    'duplicate_count' => $duplicateCount,
                    'skipped_count' => $skippedCount,
                    'total_candidates' => $participants->count(),
                    'executed_by_user_id' => $user->id,
                ]
            );

            return [
                'issued_count' => $issuedCount,
                'payment_pending_count' => $paymentPendingCount,
                'duplicate_count' => $duplicateCount,
                'skipped_count' => $skippedCount,
                'ineligible_count' => $ineligibleCount,
                'failing_count' => $failingCount,
                'min_passing_score' => $minScore,
                'unscored_count' => $unscoredCount,
                'total_candidates' => $participants->count(),
            ];
        }, attempts: 3);
    }

    /**
     * Mapea inteligentemente las cabeceras leídas contra los atributos del modelo Beneficiary.
     */
    public function mapHeadersToFields(array $headers): array
    {
        $mapped = [];

        foreach ($headers as $colIndex => $headerText) {
            $cleanHeader = $this->sanitizeString($headerText);
            $matchedField = null;

            // 1. Primero intentar coincidencia exacta
            foreach ($this->headerSynonyms as $field => $synonyms) {
                foreach ($synonyms as $synonym) {
                    $cleanSynonym = $this->sanitizeString($synonym);
                    if ($cleanHeader === $cleanSynonym) {
                        $matchedField = $field;
                        break 2;
                    }
                }
            }

            // 2. Segundo intento: coincidencia de palabra completa o subcadena segura (mínimo 4 caracteres)
            if (! $matchedField) {
                foreach ($this->headerSynonyms as $field => $synonyms) {
                    foreach ($synonyms as $synonym) {
                        $cleanSynonym = $this->sanitizeString($synonym);
                        if (strlen($cleanSynonym) >= 4 && str_contains($cleanHeader, $cleanSynonym)) {
                            $matchedField = $field;
                            break 2;
                        } elseif (preg_match('/(^|_|\s)'.preg_quote($cleanSynonym, '/').'($|_|\s)/', $cleanHeader)) {
                            $matchedField = $field;
                            break 2;
                        }
                    }
                }
            }

            // No sobreescribir un campo que ya fue asignado por una columna previa más específica
            if ($matchedField && ! isset($mapped[$matchedField])) {
                $mapped[$matchedField] = $colIndex;
            }
        }

        return $mapped;
    }

    /**
     * Maps beneficiary import headers, including RU aliases without changing activity roster mapping.
     *
     * @param  array<int, string>  $headers
     * @return array<string, int>
     */
    private function mapBeneficiaryHeadersToFields(array $headers, bool $includePaymentColumns = false): array
    {
        $mapped = $this->mapHeadersToFields($headers);
        $registrationNumberHeaders = ['ru', 'reguniv', 'registrouniversitario', 'registrouniv', 'numeroru', 'nroru'];
        $paymentAmountHeaders = ['costo', 'monto', 'abono', 'montopagado'];

        foreach ($headers as $index => $header) {
            $cleanHeader = $this->sanitizeString((string) $header);

            if (in_array($cleanHeader, $registrationNumberHeaders, true)) {
                $mapped['registration_number'] ??= $index;
            }

            if ($includePaymentColumns && in_array($cleanHeader, $paymentAmountHeaders, true)) {
                $mapped['amount_paid'] ??= $index;
            }
        }

        return $mapped;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $mappedColumns
     */
    private function extractRegistrationNumber(array $row, array $mappedColumns): ?string
    {
        $columnIndex = $mappedColumns['registration_number'] ?? null;
        $value = $columnIndex !== null && isset($row[$columnIndex])
            ? trim((string) $row[$columnIndex])
            : '';

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $mappedColumns
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function providedBeneficiaryFields(array $row, array $mappedColumns, array $data): array
    {
        $providedFields = [];

        foreach ($mappedColumns as $field => $columnIndex) {
            if ($field === 'registration_number') {
                continue;
            }

            if (isset($row[$columnIndex]) && trim((string) $row[$columnIndex]) !== '') {
                $providedFields[] = $field;
            }
        }

        if (! isset($mappedColumns['last_name']) && ! empty($data['last_name'])) {
            $providedFields[] = 'last_name';
        }

        return array_values(array_unique($providedFields));
    }

    /**
     * Extrae los datos de una fila utilizando las columnas mapeadas.
     */
    protected function extractRowData(array $row, array $mappedColumns): array
    {
        $data = [
            'document_type' => 'CI',
            'document_number' => '',
            'first_name' => '',
            'last_name' => '',
            'academic_title' => 'Univ.',
            'institution_or_department' => 'Facultad de Tecnología - UMSA',
            'email' => null,
            'phone' => null,
            'score' => null,
            'score_label' => null,
            'score_error' => null,
            'amount_paid' => null,
            'amount_paid_error' => null,
        ];

        foreach ($mappedColumns as $field => $colIndex) {
            if (isset($row[$colIndex])) {
                $val = trim((string) $row[$colIndex]);
                if ($val !== '') {
                    $data[$field] = $val;
                }
            }
        }

        // Si el archivo viene con columnas separadas de Paterno y/o Materno
        if (isset($data['paterno']) || isset($data['materno'])) {
            $paterno = trim((string) ($data['paterno'] ?? ''));
            $materno = trim((string) ($data['materno'] ?? ''));
            $combined = trim($paterno.' '.$materno);
            if ($combined !== '') {
                $data['last_name'] = $combined;
            }
            unset($data['paterno'], $data['materno']);
        }

        // Si el archivo contiene el nombre completo en una sola columna y no vino columna separada de apellidos
        if (empty($data['last_name']) && ! empty($data['first_name'])) {
            [$firstName, $lastName] = $this->splitFullName($data['first_name']);
            $data['first_name'] = $firstName;
            $data['last_name'] = $lastName;
        }

        // Procesar y normalizar calificación/puntaje si existe en el archivo
        if (isset($data['score'])) {
            $rawScore = trim((string) $data['score']);
            if ($rawScore !== '') {
                // Verificar si contiene número (ej. "85", "92.5", "85/100")
                if (preg_match('/^(-?[0-9]+(?:[\.,][0-9]+)?)/', $rawScore, $matches)) {
                    $numericVal = (float) str_replace(',', '.', $matches[1]);
                    $data['score'] = $numericVal;
                    if ($numericVal < 0 || $numericVal > 100) {
                        $data['score_error'] = 'La nota debe estar entre 0 y 100.';
                    }
                    // Si no había score_label explícito, usar el texto raw si aporta contexto (ej. "85/100")
                    if (empty($data['score_label']) && str_contains($rawScore, '/')) {
                        $data['score_label'] = $rawScore;
                    }
                } else {
                    // Si el contenido era puramente texto cualitativo (ej. "Aprobado con Excelencia")
                    if (empty($data['score_label'])) {
                        $data['score_label'] = $rawScore;
                    }
                    $data['score'] = null;
                }
            } else {
                $data['score'] = null;
            }
        }

        if (isset($data['amount_paid']) && trim((string) $data['amount_paid']) !== '') {
            $amountPaid = $this->normalizePaymentAmount((string) $data['amount_paid']);

            if ($amountPaid === null) {
                $data['amount_paid_error'] = 'El monto pagado debe ser un importe válido mayor o igual a cero.';
            } else {
                $data['amount_paid'] = $amountPaid;
            }
        } else {
            $data['amount_paid'] = null;
        }

        return $data;
    }

    private function normalizePaymentAmount(string $value): ?float
    {
        $normalized = preg_replace('/^(?:bs\.?|bob)\s*/iu', '', trim($value));
        $normalized = preg_replace('/\s*(?:bs\.?|bob)$/iu', '', $normalized);
        $normalized = preg_replace('/[\s\x{00A0}]+/u', '', $normalized);

        if ($normalized === '' || ! preg_match('/^-?(?:\d+(?:[.,]\d*)?|[.,]\d+)$/', $normalized)) {
            return null;
        }

        $hasComma = str_contains($normalized, ',');
        $hasDot = str_contains($normalized, '.');

        if ($hasComma && $hasDot) {
            if (strrpos($normalized, ',') > strrpos($normalized, '.')) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif ($hasComma) {
            $normalized = preg_match('/^\d{1,3}(?:,\d{3})+$/', $normalized)
                ? str_replace(',', '', $normalized)
                : str_replace(',', '.', $normalized);
        } elseif ($hasDot && preg_match('/^\d{1,3}(?:\.\d{3})+$/', $normalized)) {
            $normalized = str_replace('.', '', $normalized);
        }

        if (! is_numeric($normalized)) {
            return null;
        }

        $amount = round((float) $normalized, 2);

        return $amount >= 0 && $amount <= 99999999.99 ? $amount : null;
    }

    /**
     * Divide inteligentemente un nombre completo en Nombres y Apellidos respetando convenciones hispanas.
     */
    public function splitFullName(string $fullName): array
    {
        $fullName = trim(preg_replace('/\s+/', ' ', $fullName));

        if (empty($fullName)) {
            return ['', ''];
        }

        // Si viene con formato "Apellidos, Nombres" (separado por coma)
        if (str_contains($fullName, ',')) {
            $parts = explode(',', $fullName, 2);
            $lastName = trim($parts[0]);
            $firstName = trim($parts[1]);

            return [$firstName ?: $lastName, $lastName ?: '-'];
        }

        $words = explode(' ', $fullName);
        $totalWords = count($words);

        if ($totalWords === 1) {
            return [$words[0], '-'];
        }

        if ($totalWords === 2) {
            // Ejemplo: Juan Pérez -> Nombres: Juan, Apellidos: Pérez
            return [$words[0], $words[1]];
        }

        if ($totalWords === 3) {
            // Ejemplo: Juan Pérez Choque -> Nombres: Juan, Apellidos: Pérez Choque
            return [$words[0], $words[1].' '.$words[2]];
        }

        // 4 o más palabras: por estándar en Bolivia / Latinoamérica, los últimos 2 son los apellidos (Paterno y Materno)
        // Ejemplo: Ana Lucía Quispe Mamani -> Nombres: Ana Lucía, Apellidos: Quispe Mamani
        $lastName = implode(' ', array_slice($words, -2));
        $firstName = implode(' ', array_slice($words, 0, $totalWords - 2));

        return [$firstName, $lastName];
    }

    /**
     * Parser nativo para archivos CSV con detección de delimitador (, ; \t) y codificación UTF-8.
     */
    public function parseCsv(string $filePath): array
    {
        if (! file_exists($filePath) || ! is_readable($filePath)) {
            return [];
        }

        $rawContent = file_get_contents($filePath);
        if ($rawContent === false || trim($rawContent) === '') {
            return [];
        }

        // Eliminar BOM UTF-8 (\xEF\xBB\xBF) si está presente
        if (str_starts_with($rawContent, "\xEF\xBB\xBF")) {
            $rawContent = substr($rawContent, 3);
        }

        // Asegurar codificación UTF-8 limpia si viniera en Windows-1252 o ISO-8859-1
        if (! mb_check_encoding($rawContent, 'UTF-8')) {
            $rawContent = mb_convert_encoding($rawContent, 'UTF-8', ['ISO-8859-1', 'Windows-1252', 'ASCII']);
        }

        // Detectar delimitador inspeccionando las primeras líneas
        $firstLines = explode("\n", substr($rawContent, 0, 4096));
        $delimiter = ',';
        $candidates = [',', ';', "\t"];
        $maxCount = 0;

        foreach ($candidates as $cand) {
            $count = substr_count($firstLines[0] ?? '', $cand);
            if ($count > $maxCount) {
                $maxCount = $count;
                $delimiter = $cand;
            }
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $rawContent);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            if (count($rows) >= self::MAX_IMPORT_DATA_ROWS + 1) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo no puede superar las 1.500 filas de datos.',
                ]);
            }

            $cleaned = array_map(fn ($item) => is_string($item) ? trim($item) : '', $row);
            $rows[] = $cleaned;
        }

        fclose($stream);

        return $rows;
    }

    /**
     * Reads delimited or SpreadsheetML files presented with the legacy .xls extension.
     *
     * @return array<int, array<int, string>>
     */
    public function parseXls(string $filePath): array
    {
        $contents = file_get_contents($filePath);
        if ($contents === false) {
            throw new \InvalidArgumentException('No se pudo leer el archivo .xls adjunto.');
        }

        if (str_starts_with($contents, "PK\x03\x04")) {
            return $this->parseXlsx($filePath);
        }

        if (str_starts_with($contents, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            throw new \InvalidArgumentException('El archivo usa el formato binario Excel 97–2003 (.xls), que este sistema no puede leer sin añadir un lector XLS. Guárdelo como .xlsx o .csv.');
        }

        if (str_contains($contents, '<Workbook') || str_contains($contents, ':Workbook')) {
            return $this->parseSpreadsheetXml($contents);
        }

        return $this->parseCsv($filePath);
    }

    /**
     * Converts the Excel 2003 XML Spreadsheet format into row values.
     *
     * @return array<int, array<int, string>>
     */
    private function parseSpreadsheetXml(string $contents): array
    {
        $xml = @simplexml_load_string($contents);
        if ($xml === false) {
            throw new \InvalidArgumentException('El archivo .xls XML tiene un formato inválido.');
        }

        $namespaces = $xml->getNamespaces(true);
        $spreadsheetNamespace = $namespaces['ss'] ?? 'urn:schemas-microsoft-com:office:spreadsheet';
        $workbook = $xml->children($spreadsheetNamespace);
        $worksheet = $workbook->Worksheet[0] ?? null;
        $table = $worksheet?->children($spreadsheetNamespace)->Table[0] ?? null;
        if ($table === null) {
            throw new \InvalidArgumentException('El archivo .xls XML no contiene una hoja de cálculo.');
        }

        $rows = [];
        foreach ($table->children($spreadsheetNamespace)->Row as $row) {
            $values = [];
            foreach ($row->children($spreadsheetNamespace)->Cell as $cell) {
                $values[] = trim((string) $cell->children($spreadsheetNamespace)->Data);
            }
            $rows[] = $values;
        }

        return $rows;
    }

    /**
     * Parses the first worksheet from an XLSX workbook.
     */
    public function parseXlsx(string $filePath): array
    {
        $zip = null;
        $archive = null;

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;
            if ($zip->open($filePath) !== true) {
                throw new \InvalidArgumentException('El archivo .xlsx está dañado o no es un libro Excel válido.');
            }
        } else {
            try {
                $archive = new \PharData($filePath, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS, null, \Phar::ZIP);
            } catch (\Throwable $exception) {
                throw new \InvalidArgumentException('No se pudo abrir el archivo .xlsx. El archivo debe ser un libro Excel válido.', previous: $exception);
            }
        }

        $getEntry = static function (string $entry) use ($zip, $archive): string|false {
            if ($zip instanceof ZipArchive) {
                return $zip->getFromName($entry);
            }

            if ($archive instanceof \PharData && $archive->offsetExists($entry)) {
                return $archive[$entry]->getContent();
            }

            return false;
        };
        // 1. Leer tabla de cadenas compartidas (sharedStrings.xml) si existe
        $sharedStrings = [];
        $sharedStringsXml = $getEntry('xl/sharedStrings.xml');
        if ($sharedStringsXml !== false) {
            $xml = @simplexml_load_string($sharedStringsXml);
            if ($xml !== false) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // 2. Leer la primera hoja de cálculo (sheet1.xml)
        $sheetXml = $getEntry('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            if ($zip instanceof ZipArchive) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    if (preg_match('#xl/worksheets/sheet\d+\.xml#', $stat['name'])) {
                        $sheetXml = $zip->getFromIndex($i);
                        break;
                    }
                }
            } elseif ($archive instanceof \PharData) {
                foreach (new \RecursiveIteratorIterator($archive) as $entry) {
                    $entryName = str_replace('\\', '/', $entry->getPathName());
                    if (preg_match('#xl/worksheets/sheet\d+\.xml$#', $entryName)) {
                        $sheetXml = $entry->getContent();
                        break;
                    }
                }
            }
        }

        $zip?->close();

        if ($sheetXml === false) {
            throw new \InvalidArgumentException('El archivo .xlsx no contiene una hoja de cálculo legible.');
        }

        $xml = @simplexml_load_string($sheetXml);
        if ($xml === false || ! isset($xml->sheetData->row)) {
            throw new \InvalidArgumentException('La hoja del archivo .xlsx está vacía o tiene un formato XML inválido.');
        }

        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $rowData = [];
            $currentCol = 0;

            foreach ($row->c as $cell) {
                // Calcular índice de columna a partir de referencia tipo 'A1', 'B1', etc.
                $cellRef = (string) $cell['r'];
                $colLetters = preg_replace('/[0-9]/', '', $cellRef);
                $targetCol = $this->columnIndexFromLetters($colLetters);

                // Rellenar celdas intermedias vacías si las hubiera
                while ($currentCol < $targetCol) {
                    $rowData[] = '';
                    $currentCol++;
                }

                $type = (string) $cell['t'];
                $val = isset($cell->v) ? (string) $cell->v : '';

                if ($type === 's' && isset($sharedStrings[(int) $val])) {
                    $val = $sharedStrings[(int) $val];
                } elseif ($type === 'inlineStr' && isset($cell->is->t)) {
                    $val = (string) $cell->is->t;
                }

                $rowData[] = trim($val);
                $currentCol++;
            }

            if (count($rows) >= self::MAX_IMPORT_DATA_ROWS + 1) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo no puede superar las 1.500 filas de datos.',
                ]);
            }

            $rows[] = $rowData;
        }

        return $rows;
    }

    /**
     * Convierte letras de columna de Excel (A, B, AA, etc.) a índice base cero.
     */
    protected function columnIndexFromLetters(string $letters): int
    {
        $letters = strtoupper($letters);
        $len = strlen($letters);
        $col = 0;
        for ($i = 0; $i < $len; $i++) {
            $col = $col * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $col - 1);
    }

    /**
     * Genera el contenido de una plantilla CSV oficial con datos de ejemplo de la FT-UMSA.
     */
    public function generateTemplateCsv(): string
    {
        $headers = ['CI', 'NOMBRES', 'APELLIDOS', 'TITULO_GRADO', 'CARRERA_UNIDAD', 'CORREO_ELECTRONICO', 'TELEFONO', 'NOTA', 'MENCION', 'RU'];
        $sampleRows = [
            ['8492019', 'Juan Carlos', 'Mamani Quispe', 'Univ.', 'Licenciatura en Informática', 'juan.mamani@umsa.bo', '71234567', '92.5', 'Aprobado con Excelencia', ''],
            ['6948201', 'Carla Patricia', 'Flores Choque', 'Univ.', 'Ingeniería Electrónica', 'carla.flores@umsa.bo', '76543210', '85.0', 'Aprobado', ''],
            ['5123940', 'Rodrigo Fernando', 'Gutiérrez Condori', 'Lic.', 'Química Industrial', 'rodrigo.gutierrez@umsa.bo', '70112233', '98.0', 'Mención de Honor', ''],
            ['7234912', 'Elena Beatriz', 'Ramos Fernández', 'Univ.', 'Mecánica Automotriz', 'elena.ramos@umsa.bo', '72098765', '75.0', 'Aprobado', ''],
        ];

        $output = "\xEF\xBB\xBF"; // UTF-8 BOM para que Microsoft Excel lo abra con tildes y caracteres en español
        $stream = fopen('php://memory', 'r+');

        fputcsv($stream, $headers, ';');
        foreach ($sampleRows as $row) {
            fputcsv($stream, $row, ';');
        }

        rewind($stream);
        $output .= stream_get_contents($stream);
        fclose($stream);

        return $output;
    }

    /**
     * Normaliza el carnet de identidad eliminando espacios redundantes y homogeneizando a mayúsculas.
     */
    public function normalizeDocumentNumber(string $doc): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($doc));

        return strtoupper($clean);
    }

    /**
     * Sanea un texto para comparaciones flexibles (elimina tildes, caracteres especiales y espacios extras).
     */
    protected function sanitizeString(string $str): string
    {
        $unwanted = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
            'ñ' => 'n', 'Ñ' => 'n', 'ü' => 'u', 'Ü' => 'u',
        ];
        $str = strtr($str, $unwanted);
        $str = strtolower($str);
        $str = preg_replace('/[^a-z0-9]/', '', $str);

        return trim($str);
    }

    /**
     * Resuelve una unidad organizacional (Carrera o Departamento) a partir de un texto o sigla.
     */
    public function resolveOrganizationalUnit(?string $nameOrCode): ?OrganizationalUnit
    {
        if (empty($nameOrCode)) {
            return null;
        }

        $clean = $this->sanitizeString($nameOrCode);
        $units = OrganizationalUnit::all();

        $matches = [];
        foreach ($units as $unit) {
            $uName = $this->sanitizeString($unit->name);
            $uCode = $this->sanitizeString($unit->code);

            if ($clean === $uName || $clean === $uCode) {
                return $unit;
            }

            if ((strlen($uCode) >= 3 && str_contains($clean, $uCode)) ||
                (strlen($clean) >= 4 && (str_contains($clean, $uName) || str_contains($uName, $clean)))) {
                $matches[] = $unit;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Verifica si una fila está completamente vacía.
     */
    /**
     * Determines whether roster processing made a change or encountered a relevant exception.
     *
     * @param  array<string, int|string>  $summary
     */
    private function hasParticipantEnrollmentChanges(array $summary): bool
    {
        foreach (['enrolled_count', 'updated_count', 'new_students_count', 'beneficiaries_updated_count', 'locked_count', 'error_count'] as $countKey) {
            if (($summary[$countKey] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Records one operation-level summary for an activity roster change.
     *
     * @param  array<string, int|string>  $summary
     */
    private function logParticipantEnrollmentSummary(Activity $activity, User $user, string $source, array $summary): void
    {
        AuditLog::log(
            'activity_participants_enrolled',
            "Nomina procesada: {$summary['enrolled_count']} agregados, {$summary['updated_count']} actualizados, {$summary['already_enrolled_count']} ya inscritos, {$summary['locked_count']} protegidos y {$summary['error_count']} con errores.",
            $activity,
            null,
            [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'source' => $source,
                ...$summary,
                'executed_by_user_id' => $user->id,
            ]
        );
    }

    private function pivotValueHasChanged(string $key, mixed $currentValue, mixed $newValue): bool
    {
        if ($key === 'score') {
            return ($currentValue === null) !== ($newValue === null)
                || ($currentValue !== null && (float) $currentValue !== (float) $newValue);
        }

        if ($key === 'amount_paid') {
            return ($currentValue === null) !== ($newValue === null)
                || ($currentValue !== null && (float) $currentValue !== (float) $newValue);
        }

        if (in_array($key, ['career_eligible', 'payment_confirmed'], true)) {
            return (bool) $currentValue !== (bool) $newValue;
        }

        return $currentValue !== $newValue;
    }

    protected function isRowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
