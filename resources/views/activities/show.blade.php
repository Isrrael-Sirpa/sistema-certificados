@extends('layouts.app')

@section('page-title', 'Detalle de la Actividad')
@section('page-subtitle', 'Gestión de participantes, calificaciones y emisión de certificados')

@section('content')
<div class="space-y-6" x-data="{
    enrollExcelModal: false,
    manualAddModal: false,
    selectedBeneficiaryRegistrationNumberId: '',
    issueRosterModal: false,
    editParticipantModal: false,
    editingParticipant: { id: null, name: '', doc: '', role: 'Participante', score: '', score_label: '', actionUrl: '' },
    searchAdd: '',
    paymentFilter: 'all',
    availableBeneficiariesUrl: @js(route('activities.available-beneficiaries', $activity)),
    availableBeneficiaries: [],
    beneficiarySearchLoading: false,
    beneficiarySearchError: '',
    beneficiarySearchRequest: 0,
    beneficiaryPage: 1,
    beneficiaryLastPage: 1,
    async searchAvailableBeneficiaries(page = 1) {
        const requestId = ++this.beneficiarySearchRequest;
        this.beneficiarySearchLoading = true;
        this.beneficiarySearchError = '';
        const searchUrl = new URL(this.availableBeneficiariesUrl, window.location.origin);
        searchUrl.searchParams.set('q', this.searchAdd);
        searchUrl.searchParams.set('page', page);

        try {
            const response = await fetch(searchUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error('No se pudo buscar en el padrón.');
            }

            const result = await response.json();
            if (requestId === this.beneficiarySearchRequest) {
                this.availableBeneficiaries = result.data || [];
                this.beneficiaryPage = result.current_page || 1;
                this.beneficiaryLastPage = result.last_page || 1;
            }
        } catch (error) {
            if (requestId === this.beneficiarySearchRequest) {
                this.availableBeneficiaries = [];
                this.beneficiarySearchError = error.message || 'No se pudo buscar en el padrón.';
            }
        } finally {
            if (requestId === this.beneficiarySearchRequest) {
                this.beneficiarySearchLoading = false;
            }
        }
    }
}">

    <!-- Top Navigation & Breadcrumb -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
        <!-- Breadcrumbs (Left) -->
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs">
            <a href="{{ route('activities.index') }}" class="text-slate-400 hover:text-brand transition-colors font-medium flex items-center gap-1.5 group">
                <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                </svg>
                <span>Actividades Académicas</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-bold truncate max-w-xs sm:max-w-md">{{ $activity->name }}</span>
        </nav>

        <!-- Back Button (Right) -->
        <a href="{{ route('activities.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-brand bg-white hover:bg-slate-50 border border-slate-200/90 hover:border-brand/30 rounded-xl shadow-2xs hover:shadow-xs transition-all group active:scale-95">
            <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand group-hover:-translate-x-1 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            <span>Volver a Actividades</span>
        </a>
    </div>

    <!-- Activity Header Card -->
    <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80">
        <div class="flex flex-col lg:flex-row justify-between gap-6">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider bg-brand/10 text-brand border border-brand/20">
                        {{ $activity->activity_type }}
                    </span>

                    @if($activity->certificateType)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider"
                              style="background-color: {{ $activity->certificateType->badge_color ?? '#3b82f6' }}20; color: {{ $activity->certificateType->badge_color ?? '#1e40af' }};">
                            <x-icon name="scroll-text" class="size-4" />
                            <span>{{ $activity->certificateType->name }}</span>
                        </span>
                    @endif

                    @php
                        $isPerm = ($config?->validity_mode ?? ($activity->certificateType?->validity_mode ?? 'permanent')) === 'permanent';
                    @endphp
                    @if($isPerm)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                            <x-icon name="infinity" class="size-4 align-middle" /> VIGENCIA VITALICIA
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                            <x-icon name="hourglass" class="size-4 align-middle" /> VALIDEZ: {{ $config?->validity_years ?? ($activity->certificateType?->default_validity_years ?? 3) }} AÑOS
                        </span>
                    @endif

                    @if($activity->status === 'activa')
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                            ACTIVA
                        </span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700">
                            {{ strtoupper($activity->status) }}
                        </span>
                    @endif

                    @if($activity->certificateType?->has_score)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                            <x-icon name="chart-no-axes-column-increasing" class="size-4 align-middle" /> CALIFICACIONES ACTIVAS
                        </span>
                    @endif
                </div>

                <h1 class="text-2xl font-bold text-brand leading-tight">{{ $activity->name }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $activity->description ?? 'Sin descripción.' }}</p>
            </div>

            <div class="flex flex-wrap items-start gap-2 lg:w-64 lg:shrink-0 lg:flex-col">
                @if($activity->certificates->whereNull('revoked_at')->count() > 0)
                    <a href="{{ route('activities.download-zip', $activity) }}"
                       class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-xl shadow-xs transition-all flex items-center gap-1.5"
                       title="Descargar todos los certificados vigentes en archivo comprimido ZIP">
                        <span><x-icon name="package" class="size-4 align-middle" /> Descargar ZIP</span>
                    </a>
                @endif

            </div>
        </div>

        <div class="mt-3 grid grid-cols-1 md:grid-cols-3 gap-x-3 gap-y-1.5">
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                <strong>Costo:</strong> {{ $activity->requires_payment ? 'Actividad con costo fijo: ' : '' }}{{ $activity->formatted_cost }}
            </div>
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                <x-icon name="calendar-days" class="size-4 align-middle text-slate-400" />
                <strong>Fechas:</strong> {{ $activity->formatted_date_range }}
            </div>
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                <x-icon name="clock-3" class="size-4 align-middle text-slate-400" />
                <strong>Carga:</strong> {{ $activity->academic_hours }} horas académicas
            </div>
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                <x-icon name="map-pin" class="size-4 align-middle text-slate-400" />
                <strong>Lugar:</strong> {{ $activity->location ?? 'No especificado' }}
            </div>
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                <x-icon name="building-2" class="size-4 align-middle text-slate-400" />
                <strong>Unidad:</strong> {{ $activity->organizationalUnit?->name ?? $activity->organizer ?? 'Vicedecanato' }}
            </div>
            @if($activity->resolution_number)
                <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600">
                    <x-icon name="scroll-text" class="size-4 align-middle text-slate-400" />
                    <strong>Resolución:</strong> {{ $activity->resolution_number }}
                </div>
            @endif
            <div class="rounded-xl bg-slate-50/80 px-3.5 py-2.5 text-xs text-slate-600"
                 @if($activity->target_audience_mode === 'specific_units') title="{{ $activity->allowedUnits->pluck('name')->join(', ') }}" @endif>
                @if($activity->target_audience_mode === 'all_faculty')
                    <x-icon name="globe-2" class="size-4 align-middle text-slate-400" />
                    <strong>Alcance:</strong> TODA LA FACULTAD (9 CARRERAS)
                @elseif($activity->target_audience_mode === 'specific_units')
                    <x-icon name="users-round" class="size-4 align-middle text-slate-400" />
                    <strong>Alcance:</strong> {{ $activity->allowedUnits->count() }} CARRERAS AUTORIZADAS
                @else
                    <x-icon name="lock-keyhole" class="size-4 align-middle text-slate-400" />
                    <strong>Alcance:</strong> SOLO {{ $activity->organizationalUnit->code ?? 'PROPIA CARRERA' }}
                @endif
            </div>
        </div>

        <div class="mt-5 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-end gap-3">
            <a href="{{ route('activities.edit', $activity) }}"
               class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-xs font-semibold text-white shadow-xs transition-all hover:bg-brand-deep"
               title="Editar datos de la actividad">
                <x-icon name="pencil" class="size-4 align-middle" />
                <span>Editar Actividad</span>
            </a>

            <a href="{{ route('activities.certificate-preview', $activity) }}"
               class="inline-flex items-center justify-center gap-2 rounded-xl border border-accent bg-accent px-4 py-2.5 text-xs font-semibold text-brand-deep transition-all hover:bg-accent/90">
                <x-icon name="eye" class="size-4 align-middle" />
                <span>Vista previa del certificado</span>
            </a>
        </div>
    </div>

    @php
        $hasScoreType = (bool) ($activity->certificateType?->has_score);
        $minPassingScore = $activity->min_passing_score;

        $totalCount = $participants->count();
        $certifiedCount = $participants->filter(fn ($p) => isset($issuedCertificatesByBenId[$p->id]))->count();

        if ($hasScoreType) {
            $failingParticipants = $participants->filter(fn ($p) => $minPassingScore !== null && ! isset($issuedCertificatesByBenId[$p->id]) && $p->pivot->career_eligible && $p->pivot->score !== null && (float) $p->pivot->score < $minPassingScore);
            $unscoredParticipants = $participants->filter(fn ($p) => ! isset($issuedCertificatesByBenId[$p->id]) && $p->pivot->career_eligible && $p->pivot->score === null);
            $ineligibleParticipants = $participants->filter(fn ($p) => ! isset($issuedCertificatesByBenId[$p->id]) && ! $p->pivot->career_eligible);
            $eligibleParticipants = $participants->filter(fn ($p) => $minPassingScore !== null && ! isset($issuedCertificatesByBenId[$p->id]) && $p->pivot->career_eligible && $p->pivot->score !== null && (float) $p->pivot->score >= $minPassingScore);

            $pendingCount = $eligibleParticipants->count();
            $failingCount = $failingParticipants->count();
            $unscoredCount = $unscoredParticipants->count();
            $ineligibleCount = $ineligibleParticipants->count();
        } else {
            $ineligibleParticipants = $participants->filter(fn ($p) => ! isset($issuedCertificatesByBenId[$p->id]) && ! $p->pivot->career_eligible);
            $eligibleParticipants = $participants->filter(fn ($p) => ! isset($issuedCertificatesByBenId[$p->id]) && $p->pivot->career_eligible);
            $pendingCount = $eligibleParticipants->count();
            $failingCount = 0;
            $unscoredCount = 0;
            $ineligibleCount = $ineligibleParticipants->count();
        }
        $paymentPendingCount = $activity->requires_payment ? $participants->filter(fn ($p) => ! $p->pivot->payment_confirmed)->count() : 0;
        $paymentCompletedCount = $activity->requires_payment ? $totalCount - $paymentPendingCount : 0;
        if ($activity->requires_payment) {
            $eligibleParticipants = $eligibleParticipants->filter(fn ($p) => (bool) $p->pivot->payment_confirmed);
            $pendingCount = $eligibleParticipants->count();
        }
    @endphp

    <!-- Activity Participants Roster Section -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="rounded-t-2xl bg-brand text-white p-5 sm:p-6 shadow-sm space-y-4">
            @if($minPassingScore !== null)
                <div class="flex flex-wrap items-center gap-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-white">NOTA MÍNIMA DE APROBACIÓN</h3>
                    <span class="inline-flex items-center gap-2 rounded-md bg-amber-400/20 border border-amber-300/30 px-2.5 py-1 text-sm font-semibold text-amber-100">
                        En la actividad: <strong>{{ $minPassingScore }} puntos</strong>
                    </span>
                </div>
            @endif

            @if($activity->requires_payment)
                <div>
    <h3 class="text-xs font-bold uppercase tracking-wider text-white">
        Confirmación manual del encargado: {{ $activity->formatted_cost }}
        <span class="ml-1.5 font-normal normal-case tracking-normal text-accent">- Marcar Completado solo con pago íntegro; los abonos parciales quedan pendientes. La emisión también valida carrera y nota.</span>
    </h3>
</div>
            @endif

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-3 border-t border-white/15">
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                    <span class="rounded-md bg-amber-300/20 border border-amber-200/30 px-2.5 py-1 text-amber-100">{{ $paymentPendingCount }} pendientes</span>
                    <span class="rounded-md bg-emerald-300/20 border border-emerald-200/30 px-2.5 py-1 text-emerald-100">{{ $paymentCompletedCount }} completados</span>
                </div>
                <div class="w-full max-w-xs">
                    <label for="payment-filter" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-white">Filtrar confirmaciones</label>
                    <select id="payment-filter" x-model="paymentFilter" class="bg-white text-slate-900 rounded-xl border-0 px-3 py-2 text-sm font-medium shadow-xs max-w-xs w-full">
                        <option value="all">Todos los participantes</option>
                        <option value="pending">Pendientes</option>
                        <option value="completed">Completados</option>
                    </select>
                </div>
            </div>
            @if($activity->requires_payment)
                <p x-show="(paymentFilter === 'pending' && {{ $paymentPendingCount }} === 0) || (paymentFilter === 'completed' && {{ $paymentCompletedCount }} === 0)" x-cloak class="text-xs text-blue-100">No hay participantes con esta confirmación.</p>
            @endif
        </div>

        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-xl"><x-icon name="users-round" class="size-4 align-middle" /></span>
                    <h4 class="text-sm font-bold text-brand uppercase tracking-wider">Nómina de Participantes de esta Actividad</h4>
                </div>
                <p class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-2">
                    <span>Total: <strong class="text-slate-800">{{ $totalCount }}</strong> participante(s) registrados</span> ·
                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800">
                        {{ $pendingCount }} {{ $activity->requires_payment ? 'habilitados para emitir' : ($hasScoreType ? 'aprobados pendientes' : 'pendientes de emitir') }}
                    </span> ·
                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800">
                        {{ $certifiedCount }} certificados
                    </span>
                    @if($ineligibleCount > 0)
                        ·
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200" title="No cumplen con la resolución de carreras autorizadas">
                            <span><x-icon name="alert-triangle" class="size-4 align-middle" /></span> {{ $ineligibleCount }} no habilitados por resolución
                        </span>
                    @endif
                    @if($hasScoreType && $failingCount > 0)
                        ·
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-red-100 text-red-800 border border-red-200">
                            <span><x-icon name="ban" class="size-4 align-middle" /></span> {{ $failingCount }} reprobados (&lt; {{ $minPassingScore }} pts)
                        </span>
                    @endif
                    @if($hasScoreType && $unscoredCount > 0)
                        ·
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-200 text-slate-700">
                            <x-icon name="hourglass" class="size-4 align-middle" /> {{ $unscoredCount }} sin nota
                        </span>
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="enrollExcelModal = true"
                        class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-xl shadow-xs transition-all flex items-center gap-1.5">
                    <span><x-icon name="folder-open" class="size-4 align-middle" /> Cargar Nómina por Excel</span>
                </button>

                <button type="button"
                        @click="manualAddModal = true; searchAdd = ''; selectedBeneficiaryRegistrationNumberId = ''; searchAvailableBeneficiaries()"
                        class="px-3.5 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl shadow-xs transition-all flex items-center gap-1.5">
                    <span>+ Agregar del Padrón</span>
                </button>

                @if($pendingCount > 0)
                    <button type="button"
                            @click="issueRosterModal = true"
                            class="px-4 py-2 bg-action hover:bg-action-hover text-white text-xs font-bold rounded-xl shadow-xs transition-all flex items-center gap-1.5 animate-pulse">
                        <span><x-icon name="zap" class="size-4 align-middle" /> Emitir a {{ $activity->requires_payment ? 'Habilitados' : ($hasScoreType ? 'Aprobados' : 'Pendientes') }} ({{ $pendingCount }})</span>
                    </button>
                @elseif($certifiedCount === $totalCount && $totalCount > 0)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                        <span><x-icon name="check" class="size-4 align-middle" /></span> Nómina al día (Todos certificados)
                    </span>
                @elseif($hasScoreType && $failingCount > 0 && $pendingCount === 0)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-red-50 text-red-700 border border-red-200">
                        <span><x-icon name="ban" class="size-4 align-middle" /></span> Sin aprobados pendientes ({{ $failingCount }} reprobados)
                    </span>
                @endif
            </div>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                    <tr>
                        <th class="px-5 py-3 w-12 text-center">#</th>
                        <th class="px-5 py-3">CI / Documento</th>
                        <th class="px-5 py-3">Participante / Estudiante</th>
                        <th class="px-5 py-3">Carrera / Unidad</th>
                        @if($hasScoreType)<th class="px-5 py-3">Calificación / Nota</th>@endif
                        @if($activity->requires_payment)<th class="px-5 py-3">Confirmación del encargado</th>@endif
                        <th class="px-5 py-3">Estado del Certificado</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @if(session('activity_unregistered_rows'))
                        @foreach(session('activity_unregistered_rows') as $unregisteredRow)
                            @php
                                $unregisteredData = $unregisteredRow['data'] ?? [];
                                $unregisteredOriginalRow = $unregisteredRow['original_row'] ?? [];
                                $unregisteredMappedColumns = session('activity_unregistered_mapped_columns', []);
                                $documentColumnIndex = $unregisteredMappedColumns['document_number'] ?? null;
                                $displayedColumnIndexes = array_values(array_filter([
                                    $documentColumnIndex,
                                    $unregisteredMappedColumns['first_name'] ?? null,
                                    $unregisteredMappedColumns['last_name'] ?? null,
                                    $unregisteredMappedColumns['academic_title'] ?? null,
                                    $unregisteredMappedColumns['institution_or_department'] ?? null,
                                    $unregisteredMappedColumns['registration_number'] ?? null,
                                    $hasScoreType ? ($unregisteredMappedColumns['score'] ?? null) : null,
                                    $hasScoreType ? ($unregisteredMappedColumns['score_label'] ?? null) : null,
                                ], fn ($columnIndex) => $columnIndex !== null));
                                $originalDocumentNumber = $documentColumnIndex !== null
                                    ? ($unregisteredOriginalRow[$documentColumnIndex] ?? $unregisteredData['document_number'] ?? '')
                                    : ($unregisteredData['document_number'] ?? '');
                            @endphp
                            <tr class="bg-red-50/60">
                                <td class="px-5 py-3 text-center text-slate-400 font-mono text-[10px]">{{ $unregisteredRow['row_number'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono font-bold text-slate-800">
                                    {{ $originalDocumentNumber }}
                                    <span class="mt-1 block font-sans text-[10px] font-semibold text-red-700">No registrado</span>
                                </td>
                                <td class="px-5 py-3 font-semibold text-slate-900">
                                    {{ trim(implode(' ', array_filter([$unregisteredData['academic_title'] ?? null, $unregisteredData['first_name'] ?? null, $unregisteredData['last_name'] ?? null]))) ?: '—' }}
                                    @if($unregisteredOriginalRow !== [])
                                        <div class="mt-1 space-y-0.5 break-words text-[10px] font-normal text-slate-600">
                                            @foreach($unregisteredOriginalRow as $columnIndex => $originalValue)
                                                @if(trim((string) $originalValue) !== '' && ! in_array($columnIndex, $displayedColumnIndexes, true))
                                                    <div><span class="font-semibold">{{ session('activity_unregistered_headers')[$columnIndex] ?? 'Columna '.($columnIndex + 1) }}:</span> {{ $originalValue }}</div>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ $unregisteredData['institution_or_department'] ?? '—' }}
                                    @if(! empty($unregisteredData['registration_number']))
                                        <div class="text-[10px]">RU: {{ $unregisteredData['registration_number'] }}</div>
                                    @endif
                                </td>
                                @if($hasScoreType)<td class="px-5 py-3 text-slate-600">{{ $unregisteredData['score_label'] ?? $unregisteredData['score'] ?? '—' }}</td>@endif
                                @if($activity->requires_payment)
                                    <td class="px-5 py-3">—</td>
                                @endif
                                <td class="px-5 py-3"></td>
                                <td class="px-5 py-3"></td>
                            </tr>
                        @endforeach
                    @endif
                    @forelse($participants as $index => $part)
                        @php
                            $cert = $issuedCertificatesByBenId[$part->id] ?? null;
                            $isCertified = $cert !== null;
                            $hasScore = $part->pivot->score !== null || !empty($part->pivot->score_label);
                            $isFailing = $hasScoreType && $minPassingScore !== null && ! $isCertified && $part->pivot->score !== null && (float) $part->pivot->score < $minPassingScore;
                            $isUnscored = $hasScoreType && $part->pivot->score === null;
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition-colors {{ $isFailing ? 'bg-red-50/30' : '' }}"
                            @if($activity->requires_payment) x-show="paymentFilter === 'all' || paymentFilter === @js($part->pivot->payment_confirmed ? 'completed' : 'pending')" @endif>
                            <td class="px-5 py-3 text-center text-slate-400 font-mono text-[10px]">
                                {{ $index + 1 }}
                            </td>
                            <td class="px-5 py-3 font-mono font-bold text-slate-800">
                                {{ $part->document_number }}
                            </td>
                            <td class="px-5 py-3 font-semibold text-slate-900">
                                {{ $part->full_title_name }}
                                <div class="flex items-center gap-2 mt-0.5">
                                    <span class="text-[10px] text-slate-400">{{ $part->email ?? 'Sin correo' }}</span>
                                    @if($part->pivot->role && $part->pivot->role !== 'Participante')
                                        <span class="px-1.5 py-0.2 bg-slate-100 text-slate-600 rounded text-[9px] font-bold">{{ $part->pivot->role }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                <div class="font-medium text-slate-800">
                                    {{ $part->primaryOrganizationalUnit?->name ?? $part->institution_or_department ?? 'Facultad de Tecnología' }}
                                </div>
                                @if(! $part->pivot->career_eligible)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700 mt-0.5" title="{{ $part->pivot->ineligibility_reason ?? 'Carrera no autorizada según resolución' }}">
                                        <x-icon name="alert-triangle" class="size-4 align-middle" /> Carrera No Habilitada
                                    </span>
                                @endif
                            </td>
                            @if($hasScoreType)<td class="px-5 py-3">
                                @if($hasScore)
                                    @if($isFailing)
                                        <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-100 border border-red-200 text-red-800 font-bold text-xs" title="Nota reprobatoria (< {{ $minPassingScore }} pts)">
                                            <span><x-icon name="x" class="size-4 align-middle" /></span>
                                            <span>{{ $part->pivot->formatted_score }}</span>
                                            <span class="text-[9px] font-semibold text-red-600 ml-0.5">(Reprobado)</span>
                                        </div>
                                    @elseif($hasScoreType && $minPassingScore !== null && ! $isCertified)
                                        <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 font-bold text-xs" title="Aprobado (&ge; {{ $minPassingScore }} pts)">
                                            <span><x-icon name="check" class="size-4 align-middle" /></span>
                                            <span>{{ $part->pivot->formatted_score }}</span>
                                            <span class="text-[9px] font-semibold text-emerald-700 ml-0.5">(Aprobado)</span>
                                        </div>
                                    @else
                                        <span class="rounded-lg bg-brand-soft px-2.5 py-1 text-xs font-semibold text-brand">{{ $part->pivot->formatted_score }}</span>
                                    @endif
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Sin nota</span>
                                @endif
                            </td>@endif
                            @if($activity->requires_payment)
                                <td class="px-5 py-3 min-w-48">
                                    @if($part->pivot->payment_confirmed)
                                        <span class="inline-flex rounded-md px-2.5 py-1 text-xs font-semibold bg-emerald-100 text-emerald-800">Completado</span>
                                    @elseif((float) $part->pivot->amount_paid > 0)
                                        <span class="inline-flex rounded-md px-2.5 py-1 text-xs font-semibold bg-amber-100 text-amber-800">
                                            Pendiente (Abonó Bs {{ number_format((float) $part->pivot->amount_paid, 2) }} / {{ number_format((float) $activity->cost_amount, 2) }})
                                        </span>
                                    @else
                                        <span class="inline-flex rounded-md px-2.5 py-1 text-xs font-semibold bg-amber-100 text-amber-800">Pendiente</span>
                                    @endif
                                    @if(! $isCertified)
                                        <form method="POST" action="{{ route('activities.participants.payment', [$activity, $part]) }}" class="mt-2" onsubmit="return confirm('¿Confirmas cambiar el estado de este participante a {{ $part->pivot->payment_confirmed ? 'Pendiente' : 'Completado' }} según el registro del encargado?')">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="payment_confirmed" value="{{ $part->pivot->payment_confirmed ? '0' : '1' }}">
                                            <button type="submit" class="inline-flex items-center min-h-11 text-xs font-semibold text-brand underline underline-offset-4">{{ $part->pivot->payment_confirmed ? 'Volver a Pendiente' : 'Marcar Completado' }}</button>
                                        </form>
                                    @else
                                        <p class="text-[11px] text-muted mt-2">Confirmación bloqueada</p>
                                    @endif
                                </td>
                            @endif
                            <td class="px-5 py-3">
                                @if($isCertified && $cert)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        <x-icon name="check-circle-2" class="size-4 align-middle" /> CERTIFICADO: {{ $cert->certificate_code }}
                                    </span>
                                @elseif($isCertified)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        <x-icon name="check-circle-2" class="size-4 align-middle" /> CERTIFICADO EMITIDO
                                    </span>
                                @elseif(! $part->pivot->career_eligible)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700" title="{{ $part->pivot->ineligibility_reason ?? 'No habilitado por resolución' }}">
                                        <span><x-icon name="alert-triangle" class="size-4 align-middle" /></span> OBSERVADO (Resolución)
                                    </span>
                                @elseif($isFailing)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800 border border-red-200" title="No alcanza la nota mínima de {{ $minPassingScore }} pts">
                                        <span><x-icon name="ban" class="size-4 align-middle" /></span> REPROBADO (No califica)
                                    </span>
                                @elseif($isUnscored)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-700" title="Requiere calificación aprobatoria">
                                        <x-icon name="hourglass" class="size-4 align-middle" /> OBSERVADO (Sin nota)
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                                        @if($activity->requires_payment && ! $part->pivot->payment_confirmed)
                                            PENDIENTE DE CONFIRMACIÓN
                                        @else
                                            <x-icon name="circle" class="size-4 align-middle" /> PENDIENTE DE EMISIÓN
                                        @endif
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                                @if($cert)
                                    <a href="{{ route('certificates.show', $cert) }}" class="p-1.5 text-slate-500 hover:text-brand hover:bg-slate-100 rounded inline-block" title="Ver Certificado">
                                        <x-icon name="eye" class="size-4 align-middle" />
                                    </a>
                                    <a href="{{ route('certificates.download', $cert) }}" class="p-1.5 text-slate-500 hover:text-green-700 hover:bg-slate-100 rounded inline-block" title="Descargar PDF">
                                        <x-icon name="inbox" class="size-4 align-middle" />
                                    </a>
                                @else
                                    <button type="button"
                                            x-on:click="editingParticipant = @js(['id' => $part->id, 'name' => $part->full_title_name, 'doc' => $part->document_number, 'role' => $part->pivot->role ?? 'Participante', 'score' => $part->pivot->score ?? '', 'score_label' => $part->pivot->score_label ?? '', 'actionUrl' => route('activities.participants.update', [$activity, $part])]); editParticipantModal = true;"
                                            class="p-1.5 text-slate-500 hover:text-brand hover:bg-slate-100 rounded inline-block"
                                            title="Editar Calificación / Rol">
                                        <x-icon name="file-pen-line" class="size-4 align-middle" />
                                    </button>
                                    <form method="POST" action="{{ route('activities.participants.remove', [$activity, $part]) }}" class="inline-block" onsubmit="return confirm('¿Quitar a este participante de la actividad?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded" title="Quitar de la nómina">
                                            <x-icon name="trash-2" class="size-4 align-middle" />
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $activity->requires_payment ? 8 : 7 }}" class="px-5 py-10 text-center text-slate-400">
                                <div class="text-3xl mb-2"><x-icon name="clipboard-list" class="size-4 align-middle" /></div>
                                <p class="font-semibold text-slate-600">No hay participantes registrados en la nómina de esta actividad.</p>
                                <p class="text-xs text-slate-400 mt-1">Cargue un archivo Excel o agregue estudiantes desde el padrón para comenzar. Las columnas de notas se detectan automáticamente.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Certificates Issued List -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Certificados Emitidos en este Evento</h4>
                <p class="text-xs text-slate-400">Total: {{ $activity->certificates->count() }} documento(s) emitido(s)</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('activities.portal-visibility.bulk', $activity) }}">
                    @csrf
                    <input type="hidden" name="is_public" value="1">
                    <button type="button" @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $hiddenCertificatesCount }} certificado(s) de esta actividad como visibles?' })" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold rounded-lg border border-emerald-200">Marcar todos como visibles ({{ $hiddenCertificatesCount }})</button>
                </form>
                <form method="POST" action="{{ route('activities.portal-visibility.bulk', $activity) }}">
                    @csrf
                    <input type="hidden" name="is_public" value="0">
                    <button type="button" @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $visibleCertificatesCount }} certificado(s) de esta actividad como ocultos?' })" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200">Marcar todos como ocultos ({{ $visibleCertificatesCount }})</button>
                </form>
            </div>

            @if($activity->certificates->whereNull('revoked_at')->count() > 0)
                <a href="{{ route('activities.download-zip', $activity) }}"
                   class="px-3.5 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-xl shadow-xs transition-all flex items-center gap-1.5"
                   title="Descargar todos los certificados en un archivo ZIP comprimido">
                    <span><x-icon name="package" class="size-4 align-middle" /> Descargar Todos en ZIP</span>
                </a>
            @endif
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                    <tr>
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Beneficiario</th>
                        <th class="px-5 py-3">Tipo</th>
                        @if($hasScoreType)<th class="px-5 py-3">Calificación</th>@endif
                        <th class="px-5 py-3">Vigencia</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3">Portal público</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($activity->certificates as $cert)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3 font-mono font-bold text-brand-hover">
                                <a href="{{ route('certificates.show', $cert) }}" class="hover:underline">
                                    {{ $cert->certificate_code }}
                                </a>
                            </td>
                            <td class="px-5 py-3 font-semibold text-slate-900">
                                {{ $cert->beneficiary->full_name }}
                                <span class="text-[10px] text-slate-400 block">{{ $cert->beneficiary->formatted_document }}</span>
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                {{ $cert->certificateType->name }}
                            </td>
                            @if($hasScoreType)<td class="px-5 py-3">
                                @if($cert->hasScore())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                                        {{ $cert->formatted_score }}
                                    </span>
                                @else
                                    <span class="text-slate-400 text-[10px]">—</span>
                                @endif
                            </td>@endif
                            <td class="px-5 py-3 text-slate-600">
                                @if($cert->isPermanent())
                                    <span class="font-bold text-slate-700"><x-icon name="infinity" class="size-4 align-middle" /> Vitalicia</span>
                                @else
                                    <span>Hasta {{ $cert->expiration_date->format('d/m/Y') }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if($cert->isRevoked())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800">
                                        REVOCADO
                                    </span>
                                @elseif($cert->isExpired())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                                        EXPIRADO
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        VIGENTE
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if($cert->is_public)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">Visible</span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-300">Oculto</span>
                                @endif
                                <form method="POST" action="{{ route('certificates.portal-visibility.update', $cert) }}" class="mt-1">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_public" value="{{ $cert->is_public ? '0' : '1' }}">
                                    <button type="button" @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Confirmar que desea marcar este certificado como {{ $cert->is_public ? 'oculto' : 'visible' }} en el portal público?' })" class="text-[10px] font-semibold text-brand-hover hover:underline">{{ $cert->is_public ? 'Ocultar' : 'Hacer visible' }}</button>
                                </form>
                            </td>
                            <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('certificates.preview', $cert) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded inline-block" title="Vista Previa">
                                    <x-icon name="eye" class="size-4 align-middle" />
                                </a>
                                <a href="{{ route('certificates.download', $cert) }}" class="p-1.5 text-slate-500 hover:text-green-700 hover:bg-slate-100 rounded inline-block" title="Descargar">
                                    <x-icon name="inbox" class="size-4 align-middle" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center text-slate-400">
                                No se han emitido certificados para esta actividad todavía.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal 1: Carga de Nómina por Excel / CSV -->
    <div x-show="enrollExcelModal" role="dialog" aria-modal="true" aria-labelledby="enroll-roster-title" @keydown.escape.window="enrollExcelModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="ft-form-dialog w-full max-w-xl space-y-5 p-4 sm:p-6" @click.away="enrollExcelModal = false">
            <div class="ft-dialog-heading">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-800 flex items-center justify-center text-xl font-bold">
                        <x-icon name="folder-open" class="size-4 align-middle" />
                    </div>
                    <div>
                        <h3 id="enroll-roster-title">Cargar Nómina a la Actividad</h3>
                        <p class="text-xs text-slate-500">Importe estudiantes y calificaciones desde una planilla Excel o CSV.</p>
                    </div>
                </div>
                <button type="button" @click="enrollExcelModal = false" class="ft-dialog-close" aria-label="Cerrar">&times;</button>
            </div>

            <form method="POST" action="{{ route('activities.roster.enroll', $activity) }}" enctype="multipart/form-data" class="space-y-4" x-data="{
                selectedRosterFile: null,
                selectFile(event) { this.selectedRosterFile = event.target.files[0] || null; },
                clearFile() { this.$refs.rosterFile.value = ''; this.selectedRosterFile = null; },
                get fileExtension() { return this.selectedRosterFile?.name.includes('.') ? this.selectedRosterFile.name.split('.').pop().toUpperCase() : 'Sin extensión'; },
                get fileSize() {
                    if (!this.selectedRosterFile) return '';
                    const bytes = this.selectedRosterFile.size;
                    if (bytes < 1024) return `${bytes} B`;
                    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
                    return `${(bytes / 1048576).toFixed(1)} MB`;
                }
            }">
                @csrf

                <div class="p-4 bg-emerald-50/70 border border-emerald-200/80 rounded-xl space-y-2">
                    <h5 class="text-xs font-bold text-emerald-900 flex items-center gap-1.5">
                        <span><x-icon name="sparkles" class="size-4 align-middle" /></span> Reconocimiento Automático Inteligente
                    </h5>
                    <ul class="text-[11px] text-emerald-800 space-y-1 list-disc pl-4">
                        <li><strong>Datos Personales:</strong> Detecta columnas <code>CI</code>, <code>Nombre Completo</code> (o <code>Nombres</code> y <code>Apellidos</code>), <code>Correo</code>, <code>Carrera</code> y <code>RU</code> (opcional).</li>
                        @if($hasScoreType)<li><strong>Calificaciones y Notas:</strong> Detecta automáticamente columnas <code>NOTA</code>, <code>PUNTAJE</code>, <code>CALIFICACION</code>, <code>MENCION</code> y las asocia al participante.</li>@endif
                        @if($activity->requires_payment)<li><strong>Pagos:</strong> Detecta <code>COSTO</code>, <code>MONTO</code>, <code>ABONO</code> o <code>MONTO_PAGADO</code> para registrar el importe recibido.</li>@endif
                        <li><strong>Inscripción segura:</strong> Requiere que el participante ya esté registrado en el padrón general.</li>
                    </ul>
                    <a href="{{ route('beneficiaries.template.download') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-900 underline hover:text-emerald-700">
                        Descargar plantilla de ejemplo (CSV)
                    </a>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">
                        Seleccionar Archivo Excel o CSV <span class="text-red-500">*</span>
                    </label>
                    <div class="border-2 border-dashed border-slate-300 rounded-2xl p-6 text-center bg-slate-50 hover:bg-slate-100/60 transition-all cursor-pointer relative">
                        <input type="file"
                               x-ref="rosterFile"
                               @change="selectFile($event)"
                               name="file"
                               required
                               accept=".xlsx,.xls,.csv"
                               class="absolute inset-0 z-0 h-full w-full cursor-pointer opacity-0">
                        <div class="relative z-10 space-y-1.5 pointer-events-none">
                            <div class="text-3xl"><x-icon name="chart-no-axes-column-increasing" class="size-4 align-middle" /></div>
                            <p class="text-xs font-bold text-slate-700">Haga clic o arrastre el archivo Excel aquí</p>
                            <p class="text-[11px] text-slate-400">Formatos soportados: .xlsx, .xls, .csv</p>
                            <div x-show="selectedRosterFile" x-cloak class="mx-auto mt-3 max-w-full rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-left sm:max-w-md">
                                <div class="flex min-w-0 items-start gap-2">
                                    <x-icon name="file-spreadsheet" class="mt-0.5 size-5 shrink-0 text-blue-800" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-semibold text-blue-950" x-text="selectedRosterFile?.name" :title="selectedRosterFile?.name"></p>
                                        <p class="mt-1 text-[11px] text-blue-800"><span x-text="fileExtension"></span> <span aria-hidden="true">·</span> <span x-text="fileSize"></span></p>
                                    </div>
                                    <button type="button" @click.stop="clearFile()" class="pointer-events-auto shrink-0 rounded-lg px-2 py-1 text-[11px] font-semibold text-blue-800 hover:bg-blue-100">Quitar</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="ft-dialog-actions">
                    <button type="button" @click="clearFile(); enrollExcelModal = false" class="ft-form-secondary">
                        Cancelar
                    </button>
                    <button type="submit" class="ft-form-primary">
                        <span><x-icon name="inbox" class="size-4 align-middle" /> Cargar y Procesar Nómina</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Agregar Participante Manual desde el Padrón -->
    <div x-show="manualAddModal" role="dialog" aria-modal="true" aria-labelledby="add-participant-title" @keydown.escape.window="manualAddModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="ft-form-dialog w-full max-w-lg space-y-5 p-4 sm:p-6" @click.away="manualAddModal = false">
            <div class="ft-dialog-heading">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-100 text-brand flex items-center justify-center text-xl font-bold">
                        <x-icon name="user-round" class="size-4 align-middle" />
                    </div>
                    <div>
                        <h3 id="add-participant-title">Agregar del Padrón a la Nómina</h3>
                        <p class="text-xs text-slate-500">Busque un participante y asigne opcionalmente su calificación.</p>
                    </div>
                </div>
                <button type="button" @click="manualAddModal = false" class="ft-dialog-close" aria-label="Cerrar">&times;</button>
            </div>

            <form method="POST" action="{{ route('activities.participants.add-manual', $activity) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="registration_number_id" :value="selectedBeneficiaryRegistrationNumberId">

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Buscar por CI, RU o Nombre
                    </label>
                    <div class="relative">
                        <input type="text"
                               x-model="searchAdd"
                               @input.debounce.300ms="searchAvailableBeneficiaries()"
                               placeholder="Escriba CI, RU o nombre..."
                               class="w-full text-xs py-2 pl-8 pr-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                        <span class="absolute left-2.5 top-2.5 text-slate-400 text-xs"><x-icon name="search" class="size-4 align-middle" /></span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Seleccione el Participante <span class="text-red-500">*</span>
                    </label>
                    <div class="border border-slate-200 rounded-xl max-h-48 overflow-y-auto p-2 divide-y divide-slate-100 bg-slate-50">
                        <template x-for="beneficiary in availableBeneficiaries" :key="beneficiary.id">
                            <label class="flex items-center gap-3 py-2 px-2 hover:bg-white rounded-lg cursor-pointer transition-colors text-xs">
                                <input type="radio"
                                       name="beneficiary_id"
                                       :value="beneficiary.id"
                                       @change="selectedBeneficiaryRegistrationNumberId = beneficiary.registration_number_id || ''"
                                       required
                                       class="text-brand focus:ring-brand">
                                <div class="flex-1">
                                    <span class="font-bold text-slate-800" x-text="beneficiary.full_title_name"></span>
                                    <span class="text-slate-400 font-mono ml-2" x-text="'(' + beneficiary.formatted_document + ')'"></span>
                                </div>
                            </label>
                        </template>
                        <p x-show="beneficiarySearchLoading" class="p-3 text-xs text-slate-500" role="status">Buscando en el padrón…</p>
                        <p x-show="!beneficiarySearchLoading && beneficiarySearchError" x-text="beneficiarySearchError" class="p-3 text-xs text-red-700" role="alert"></p>
                        <p x-show="!beneficiarySearchLoading && !beneficiarySearchError && availableBeneficiaries.length === 0" class="p-3 text-xs text-slate-500">No se encontraron participantes disponibles.</p>
                    </div>
                    <div x-show="beneficiaryLastPage > 1" class="flex items-center justify-between pt-2">
                        <button type="button" @click="searchAvailableBeneficiaries(beneficiaryPage - 1)" :disabled="beneficiaryPage <= 1 || beneficiarySearchLoading" class="ft-form-secondary">Anterior</button>
                        <span class="text-[10px] text-slate-500" x-text="'Página ' + beneficiaryPage + ' de ' + beneficiaryLastPage"></span>
                        <button type="button" @click="searchAvailableBeneficiaries(beneficiaryPage + 1)" :disabled="beneficiaryPage >= beneficiaryLastPage || beneficiarySearchLoading" class="ft-form-secondary">Siguiente</button>
                    </div>
                </div>

                @if($hasScoreType)<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Calificación Numérica (Opcional)</label>
                        <input type="number" step="0.1" name="score" placeholder="Ej: 85" min="0" max="100"
                               class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Mención o Texto (Opcional)</label>
                        <input type="text" name="score_label" placeholder="Ej: 85/100 o Con Excelencia"
                               class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>
                </div>@endif

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Rol en la Actividad (Opcional)</label>
                    <select name="role" class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                        <option value="Participante">Participante</option>
                        <option value="Expositor">Expositor / Disertante</option>
                        <option value="Organizador">Organizador</option>
                        <option value="Asistente">Asistente</option>
                    </select>
                </div>

                <div class="ft-dialog-actions">
                    <button type="button" @click="manualAddModal = false" class="ft-form-secondary">
                        Cancelar
                    </button>
                    <button type="submit" class="ft-form-primary">
                        <span>+ Agregar a la Nómina</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Emisión Masiva a la Nómina de Participantes -->
    <div x-show="issueRosterModal" role="dialog" aria-modal="true" aria-labelledby="issue-roster-title" @keydown.escape.window="issueRosterModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="ft-form-dialog w-full max-w-lg space-y-5 p-4 sm:p-6"
             @click.away="issueRosterModal = false"
             x-data="{ showAdvancedOptions: false }">
            <div class="ft-dialog-heading">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-red-100 text-action flex items-center justify-center text-xl font-bold">
                        <x-icon name="zap" class="size-4 align-middle" />
                    </div>
                    <div>
                        <h3 id="issue-roster-title">Emitir Certificados a la Nómina</h3>
                        <p class="text-xs text-slate-500">Se generarán los certificados con firma digital, QR y validez oficial.</p>
                    </div>
                </div>
                <button type="button" @click="issueRosterModal = false" class="ft-dialog-close" aria-label="Cerrar">&times;</button>
            </div>

            <form method="POST" action="{{ route('activities.participants.issue-certificates', $activity) }}" class="space-y-4">
                @csrf

                <div class="p-3.5 {{ $hasScoreType && $pendingCount === 0 ? 'bg-red-50 border-red-200 text-red-800' : 'bg-amber-50 border-amber-200 text-amber-800' }} border rounded-xl text-xs space-y-1.5">
                    @if($hasScoreType)
                        <p><strong>Aprobación de la actividad.</strong> Podrán recibir el certificado los participantes que alcancen {{ $minPassingScore }} puntos y cumplan los demás requisitos.</p>
                        @if($failingCount > 0)
                            <p class="text-[11px] text-red-700 font-semibold flex items-center gap-1.5">
                                <span><x-icon name="ban" class="size-4 align-middle" /></span>
                                <span>Se omitirán <strong>{{ $failingCount }} participantes</strong> con nota inferior al mínimo.</span>
                            </p>
                        @endif
                        @if($unscoredCount > 0)
                            <p class="text-[11px] text-amber-700 flex items-center gap-1.5">
                                <x-icon name="hourglass" class="size-4 align-middle" />
                                <span>Hay <strong>{{ $unscoredCount }} estudiante(s) sin nota registrada</strong> que no recibirán certificado hasta registrar su nota aprobatoria.</span>
                            </p>
                        @endif
                    @else
                        <p><strong>¡Atención!</strong> Se emitirán certificados digitales para los <strong class="text-slate-900">{{ $pendingCount }}</strong> participantes pendientes.</p>
                        <p class="text-[11px] text-amber-700">Se generará la certificación digital oficial con firma y código de verificación QR.</p>
                    @endif
                </div>

                @if($activity->certificateType)
                    <!-- Resumen Oficial de Certificación Configurada -->
                    <div class="bg-slate-50 border border-slate-200/90 rounded-2xl p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Certificación Configurada</span>
                            @php
                                $isPermConfig = ($config?->validity_mode ?? ($activity->certificateType?->validity_mode ?? 'permanent')) === 'permanent';
                            @endphp
                            @if($isPermConfig)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                                    <span><x-icon name="infinity" class="size-4 align-middle" /></span> Vigencia Vitalicia
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                                    <x-icon name="hourglass" class="size-4 align-middle" /> Validez {{ $config?->validity_years ?? ($activity->certificateType->default_validity_years ?? 3) }} Años
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-3">
                            <x-icon name="scroll-text" class="size-6" />
                            <div class="flex-1 min-w-0">
                                <h4 class="text-sm font-bold text-slate-800 truncate">{{ $activity->certificateType->name }}</h4>
                                <p class="text-[11px] text-slate-500 line-clamp-1">{{ $activity->certificateType->description }}</p>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-200/80 flex flex-wrap items-center justify-between text-[11px] gap-2 text-slate-600">
                            <div class="flex items-center gap-1.5">
                                <span class="text-slate-400">Plantilla:</span>
                                <span class="font-semibold text-slate-800">{{ $config?->template?->name ?? 'Predeterminada de la Facultad' }}</span>
                            </div>
                            @if($activity->certificateType->has_score)
                                <div class="flex items-center gap-1 text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-lg border border-amber-200">
                                    <span><x-icon name="chart-no-axes-column-increasing" class="size-4 align-middle" /></span> Con Notas / Calificaciones
                                </div>
                            @else
                                <div class="flex items-center gap-1 text-slate-600 font-semibold bg-slate-100 px-2 py-0.5 rounded-lg">
                                    <span><x-icon name="shield-check" class="size-4 align-middle" /></span> Acreditación Directa
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Campos ocultos con la configuración de la actividad -->
                    <input type="hidden" name="certificate_type_id" value="{{ $activity->certificate_type_id }}">
                    <input type="hidden" name="certificate_template_id" value="{{ $config?->certificate_template_id ?? '' }}">

                    <!-- Fecha de Emisión -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Fecha Oficial de Emisión <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="issue_date" value="{{ now()->toDateString() }}" required
                               class="w-full text-xs py-2.5 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white shadow-2xs font-medium">
                        <p class="text-[11px] text-slate-400 mt-1">Fecha oficial registrada en el certificado y QR de verificación.</p>
                    </div>

                    <!-- Opciones avanzadas opcionales -->
                    <div class="pt-1">
                        <button type="button" @click="showAdvancedOptions = !showAdvancedOptions"
                                class="text-xs text-brand hover:text-brand-deep font-semibold flex items-center gap-1.5 focus:outline-hidden group">
                            <span class="group-hover:translate-x-0.5 transition-transform" x-html="lucideIconSvg(showAdvancedOptions ? 'chevron-down' : 'chevron-right', 'size-4')"></span>
                                    <x-icon name="settings" class="size-4" />
                                    <span x-text="showAdvancedOptions ? 'Ocultar opciones avanzadas' : 'Opciones avanzadas (modificar tipo o plantilla para este lote)'"></span>
                        </button>

                        <div x-show="showAdvancedOptions" x-cloak class="mt-3 p-3.5 bg-slate-50/80 rounded-xl border border-slate-200 space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Cambiar Tipo de Certificado (Opcional)</label>
                                <select name="override_certificate_type_id"
                                        @change="$el.form.querySelector('input[name=certificate_type_id]').value = $el.value"
                                        class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                                    @foreach($types as $tp)
                                        <option value="{{ $tp->id }}" {{ ($activity->certificate_type_id == $tp->id) ? 'selected' : '' }}>
                                            {{ $tp->name }} (Predeterminado: {{ $tp->validity_mode === 'permanent' ? 'Vitalicio' : 'Temporal' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Cambiar Plantilla (Opcional)</label>
                                <select name="override_certificate_template_id"
                                        @change="$el.form.querySelector('input[name=certificate_template_id]').value = $el.value"
                                        class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                                    <option value="">Predeterminada (Configurada en la actividad)</option>
                                    @foreach($templates as $tpl)
                                        <option value="{{ $tpl->id }}" {{ ($config?->certificate_template_id == $tpl->id) ? 'selected' : '' }}>
                                            {{ $tpl->name }} ({{ $tpl->orientation === 'horizontal' ? 'Horizontal' : 'Vertical' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                @else
                    <!-- Fallback para actividades antiguas sin tipo configurado -->
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tipo de Certificado a Otorgar <span class="text-red-500">*</span></label>
                            <select name="certificate_type_id" required class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                                @foreach($types as $tp)
                                    <option value="{{ $tp->id }}">
                                        {{ $tp->name }} ({{ $tp->validity_mode === 'permanent' ? 'Vitalicio' : 'Temporal' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Fecha de Emisión <span class="text-red-500">*</span></label>
                            <input type="date" name="issue_date" value="{{ now()->toDateString() }}" required class="w-full text-xs py-1.5 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Plantilla de Certificado</label>
                            <select name="certificate_template_id" class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand bg-white">
                                <option value="">Predeterminada de la Facultad</option>
                                @foreach($templates as $tpl)
                                    <option value="{{ $tpl->id }}">
                                        {{ $tpl->name }} ({{ $tpl->orientation === 'horizontal' ? 'Horizontal' : 'Vertical' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif

                <div class="ft-dialog-actions">
                    <button type="button" @click="issueRosterModal = false" class="ft-form-secondary">
                        Cancelar
                    </button>
                    @if($pendingCount > 0)
                        <button type="submit" class="ft-form-primary">
                            <span><x-icon name="rocket" class="size-4 align-middle" /> Confirmar y Emitir a {{ $hasScoreType ? 'Aprobados' : 'Todos' }} ({{ $pendingCount }})</span>
                        </button>
                    @else
                        <button type="button" disabled class="px-5 py-2.5 bg-slate-300 text-slate-500 text-xs font-bold rounded-xl cursor-not-allowed">
                            Sin estudiantes aprobados para emitir
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Editar Calificación y Rol del Participante en la Nómina -->
    <div x-show="editParticipantModal" role="dialog" aria-modal="true" aria-labelledby="edit-participant-title" @keydown.escape.window="editParticipantModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="ft-form-dialog w-full max-w-md space-y-5 p-4 sm:p-6" @click.away="editParticipantModal = false">
            <div class="ft-dialog-heading">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center text-xl font-bold">
                        <x-icon name="file-pen-line" class="size-4 align-middle" />
                    </div>
                    <div>
                        <h3 id="edit-participant-title">Calificación del Estudiante</h3>
                        <p class="text-xs text-slate-500" x-text="editingParticipant.name + ' (' + editingParticipant.doc + ')'"></p>
                    </div>
                </div>
                <button type="button" @click="editParticipantModal = false" class="ft-dialog-close" aria-label="Cerrar">&times;</button>
            </div>

            <form method="POST" :action="editingParticipant.actionUrl" class="space-y-4">
                @csrf
                @method('PATCH')

                @if($hasScoreType)
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Calificación Numérica</label>
                    <input type="number" step="0.1" min="0" max="100" name="score" x-model="editingParticipant.score"
                           placeholder="Ej: 90"
                           class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    <p class="text-[10px] text-slate-400 mt-1">Puntaje numérico sobre la escala del curso.</p>
                </div>@endif

                @if($hasScoreType)
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Mención o Calificación Cualitativa</label>
                    <input type="text" name="score_label" x-model="editingParticipant.score_label"
                           placeholder="Ej: 90/100 o Aprobado con Excelencia"
                           class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    <p class="text-[10px] text-slate-400 mt-1">Texto descriptivo de la nota que aparecerá en el certificado y QR.</p>
                </div>@endif

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Rol</label>
                    <input type="text" name="role" x-model="editingParticipant.role"
                           class="w-full text-xs py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                </div>

                <div class="ft-dialog-actions">
                    <button type="button" @click="editParticipantModal = false" class="ft-form-secondary">
                        Cancelar
                    </button>
                    <button type="submit" class="ft-form-primary">
                        Guardar Calificación
                    </button>
                </div>
            </form>
        </div>
    </div>

<div x-data="{ visibilityForm: null, visibilityMessage: '' }" @confirm-visibility.window="visibilityForm = $event.detail.form; visibilityMessage = $event.detail.message" x-show="visibilityForm !== null" x-cloak role="dialog" aria-modal="true" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
        <p class="text-sm text-slate-700" x-text="visibilityMessage"></p>
        <div class="mt-6 flex justify-end gap-3">
            <button type="button" @click="visibilityForm = null" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancelar</button>
            <button type="button" @click="visibilityForm.submit(); visibilityForm = null" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Confirmar</button>
        </div>
    </div>
</div>
</div>
@endsection
