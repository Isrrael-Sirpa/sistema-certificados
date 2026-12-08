@extends('layouts.app')

@section('page-title', 'Editar Actividad Académica')
@section('page-subtitle', 'Modificación de fechas, carga horaria y parámetros de certificación')

@section('content')
<div class="ft-form-page max-w-4xl" x-data="{
    typesData: {{ Js::from($types->keyBy('id')) }},
    selectedTypeId: '{{ old('certificate_type_id', $activity->certificate_type_id ?? $types->first()?->id) }}',
    targetAudienceMode: '{{ old('target_audience_mode', $activity->target_audience_mode ?? 'own_unit') }}',
    validityMode: '{{ old('validity_mode', $config?->validity_mode ?? ($activity->certificateType?->validity_mode ?? 'permanent')) }}',
    validityYears: {{ old('validity_years', $config?->validity_years ?? ($activity->certificateType?->default_validity_years ?? 3)) }},
    showScorePdf: {{ old('show_score_on_pdf', $config?->show_score_on_pdf ?? true) ? 'true' : 'false' }},
    showScorePortal: {{ old('show_score_on_portal', $config?->show_score_on_portal ?? true) ? 'true' : 'false' }},
    selectedTemplateId: @js((string) old('certificate_template_id', $config?->certificate_template_id ?? '')),
    requiresPayment: @js((string) old('requires_payment', $activity->requires_payment ? '1' : '0')),
    modality: @js(old('modality', $config?->custom_fields_schema['modalidad'] ?? 'Presencial')),
    customTitle: @js(old('custom_title', $config?->custom_title ?? '')),
    organizerUnitId: @js((string) $organizerUnit?->id),
    templateUnits: @js($templates->pluck('organizational_unit_id', 'id')),
    templateAvailable(id) {
        const unitId = this.templateUnits[id];
        return !this.organizerUnitId || !unitId || String(unitId) === this.organizerUnitId;
    },
    onOrganizerChange() {
        if (!this.templateAvailable(this.selectedTemplateId)) this.selectedTemplateId = '';
    },

    get currentType() {
        return this.typesData[this.selectedTypeId] || null;
    },

    get isPermanent() {
        return this.validityMode === 'permanent';
    },

    onTypeSelect(id) {
        this.selectedTypeId = id;
        const tp = this.typesData[id];
        if (tp) {
            this.validityMode = tp.validity_mode || 'permanent';
            this.validityYears = tp.default_validity_years || 3;
        }
    }
}">
    <header class="ft-form-hero">
        <div class="min-w-0">
            <span class="ft-form-kicker">Gestión académica</span>
            <h2 class="wrap-break-word">{{ $activity->name }}</h2>
            <p>Actualiza los datos del evento, las carreras autorizadas y las condiciones de certificación.</p>
        </div>
        <a href="{{ route('activities.show', $activity) }}" class="ft-form-back">← Volver a la actividad</a>
    </header>

    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-border overflow-hidden">
        <form method="POST" action="{{ route('activities.update', $activity) }}" enctype="multipart/form-data" class="p-4 sm:p-8 space-y-8">
            @csrf
            @method('PUT')

            <!-- SECCIÓN 1: DATOS ACADÉMICOS -->
            <!-- SECCIÓN 1: DATOS ACADÉMICOS -->
            <div class="space-y-5">
                <div class="rounded-xl border border-brand/10 bg-brand-soft/60 p-3 sm:p-4">
                    <h4 class="text-xs font-bold text-brand uppercase tracking-wider flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-brand/10 text-brand flex items-center justify-center text-[11px] font-bold">1</span>
                        <span>Datos Académicos del Evento</span>
                    </h4>
                </div>

                <div>
                    <label for="name" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Nombre de la Actividad <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="name" id="name" value="{{ old('name', $activity->name) }}" required
                           class="w-full py-2.5 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="activity_type" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Tipo de Evento <span class="text-red-500">*</span>
                        </label>
                        <select name="activity_type" id="activity_type" required
                                class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                            <option value="Curso" {{ old('activity_type', $activity->activity_type) === 'Curso' ? 'selected' : '' }}>Curso</option>
                            <option value="Taller" {{ old('activity_type', $activity->activity_type) === 'Taller' ? 'selected' : '' }}>Taller</option>
                            <option value="Seminario" {{ old('activity_type', $activity->activity_type) === 'Seminario' ? 'selected' : '' }}>Seminario</option>
                            <option value="Congreso" {{ old('activity_type', $activity->activity_type) === 'Congreso' ? 'selected' : '' }}>Congreso</option>
                            <option value="Capacitación" {{ old('activity_type', $activity->activity_type) === 'Capacitación' ? 'selected' : '' }}>Capacitación</option>
                            <option value="Conferencia" {{ old('activity_type', $activity->activity_type) === 'Conferencia' ? 'selected' : '' }}>Conferencia</option>
                            <option value="Diplomado" {{ old('activity_type', $activity->activity_type) === 'Diplomado' ? 'selected' : '' }}>Diplomado</option>
                        </select>
                    </div>

                    <div>
                        <label for="academic_hours" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Carga Horaria (Horas) <span class="text-red-500">*</span>
                        </label>
                        <input type="number" name="academic_hours" id="academic_hours" value="{{ old('academic_hours', $activity->academic_hours) }}" min="0" required
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="modality" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Modalidad</label>
                        <select name="modality" id="modality" x-model="modality" class="ft-input w-full">
                            <option value="Presencial">Presencial</option>
                            <option value="Virtual">Virtual</option>
                            <option value="Semipresencial">Mixto</option>
                        </select>
                    </div>

                    <div>
                        <label for="location" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Lugar / Modalidad
                        </label>
                        <input type="text" name="location" id="location" value="{{ old('location', $activity->location) }}"
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="start_date" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Fecha de Inicio <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="start_date" id="start_date" value="{{ old('start_date', $activity->start_date->format('Y-m-d')) }}" required
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>

                    <div>
                        <label for="end_date" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Fecha de Conclusión <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="end_date" id="end_date" value="{{ old('end_date', $activity->end_date->format('Y-m-d')) }}" required
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="status" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Estado del Evento <span class="text-red-500">*</span>
                        </label>
                        <select name="status" id="status" required
                                class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                            <option value="activa" {{ old('status', $activity->status) === 'activa' ? 'selected' : '' }}>Activa</option>
                            <option value="finalizada" {{ old('status', $activity->status) === 'finalizada' ? 'selected' : '' }}>Finalizada</option>
                            <option value="cancelada" {{ old('status', $activity->status) === 'cancelada' ? 'selected' : '' }}>Cancelada</option>
                        </select>
                    </div>

                    <div>
                        <label for="responsible_authority" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Autoridad Responsable (Firma)
                        </label>
                        <input type="text" name="responsible_authority" id="responsible_authority" value="{{ old('responsible_authority', $activity->responsible_authority) }}"
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Descripción del Contenido Académico
                    </label>
                    <textarea name="description" id="description" rows="2"
                              class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">{{ old('description', $activity->description) }}</textarea>
                </div>
            </div>

            <!-- SECCIÓN 2: RESOLUCIÓN Y ALCANCE DE CARRERAS -->
            <div class="space-y-5 pt-6 border-t border-slate-200">
                <div class="rounded-xl border border-brand/10 bg-brand-soft/60 p-3 sm:p-4">
                    <h4 class="text-xs font-bold text-brand uppercase tracking-wider flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-brand/10 text-brand flex items-center justify-center text-[11px] font-bold">2</span>
                        <span>Marco Normativo y Carreras Habilitadas</span>
                    </h4>
                    <p class="text-xs text-slate-500 mt-0.5">Revisa quién organiza, qué estudiantes pueden participar y las condiciones de la actividad.</p>
                </div>

                @include('activities.organizer-field')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                    <div>
                        <label for="resolution_number" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            N° de Resolución Facultativa / Honorable Consejo
                        </label>
                        <input type="text" name="resolution_number" id="resolution_number" value="{{ old('resolution_number', $activity->resolution_number) }}"
                               class="w-full py-2 px-3 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand"
                               placeholder="Ej: Res. Facultativa N° 084/2026">
                    </div>

                    @include('activities.resolution-document-field', ['documentUrl' => $activity->resolution_document_path ? route('activities.resolution-document', $activity) : null, 'documentName' => $activity->resolution_document_name])
                </div>

                <div class="space-y-3">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Alcance de Estudiantes Habilitados <span class="text-red-500">*</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <label class="ft-template-choice flex items-start gap-3" :class="targetAudienceMode === 'own_unit' ? 'is-selected' : ''">
                            <input type="radio" name="target_audience_mode" value="own_unit" x-model="targetAudienceMode" class="mt-1 text-brand focus:ring-brand">
                            <span class="text-xs font-medium text-slate-800">Solo estudiantes de la unidad organizadora</span>
                        </label>

                        <label class="ft-template-choice flex items-start gap-3" :class="targetAudienceMode === 'all_faculty' ? 'is-selected' : ''">
                            <input type="radio" name="target_audience_mode" value="all_faculty" x-model="targetAudienceMode" class="mt-1 text-brand focus:ring-brand">
                            <span class="text-xs font-medium text-slate-800">Toda la Facultad de Tecnología (las 9 carreras)</span>
                        </label>

                        <label class="ft-template-choice flex items-start gap-3" :class="targetAudienceMode === 'specific_units' ? 'is-selected' : ''">
                            <input type="radio" name="target_audience_mode" value="specific_units" x-model="targetAudienceMode" class="mt-1 text-brand focus:ring-brand">
                            <span class="text-xs font-medium text-slate-800">Carreras específicas autorizadas por Resolución</span>
                        </label>
                    </div>
                </div>

                <!-- Selección de Carreras Específicas Habilitadas -->
                @php
                    $allowedIds = collect(old('allowed_unit_ids', $activity->allowedUnits->pluck('id')->toArray()))
                        ->push($activity->organizational_unit_id)
                        ->filter()
                        ->map(fn ($id): int => (int) $id)
                        ->all();
                @endphp
                <div x-show="targetAudienceMode === 'specific_units'" style="display: none;" class="p-4 bg-brand/5 border border-brand/20 rounded-xl space-y-3">
                    <div class="text-xs font-bold text-brand">Seleccione las carreras autorizadas para participar en este evento:</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                        @foreach($units->where('type', 'carrera') as $cu)
                            <label class="flex items-center gap-2 p-2 bg-white rounded-lg border border-slate-200 hover:border-brand cursor-pointer text-xs">
                                <input type="checkbox" name="allowed_unit_ids[]" value="{{ $cu->id }}"
                                       {{ in_array((int) $cu->id, $allowedIds, true) ? 'checked' : '' }}
                                       @if((int) $cu->id === (int) $activity->organizational_unit_id) disabled @endif
                                       class="rounded border-slate-300 text-brand focus:ring-brand">
                                @if((int) $cu->id === (int) $activity->organizational_unit_id)
                                    <input type="hidden" name="allowed_unit_ids[]" value="{{ $cu->id }}">
                                @endif
                                <span class="font-bold text-slate-800">[{{ $cu->code }}]</span>
                                <span class="truncate">{{ $cu->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-[10px] text-slate-500 italic">
                        * Estudiantes inscritos de otras carreras no autorizadas serán observados automáticamente según la resolución y no se emitirá su certificado.
                    </p>
                </div>

                @include('activities.cost-fields', ['activity' => $activity])
            </div>

            <!-- SECCIÓN 3: TIPO DE CERTIFICADO Y POLÍTICA DE VIGENCIA/NOTAS -->
            <div class="space-y-6 pt-6 border-t border-slate-200">
                <div class="rounded-xl border border-brand/10 bg-brand-soft/60 p-3 sm:p-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-bold text-brand uppercase tracking-wider flex items-center gap-2">
                            <span class="w-5 h-5 rounded-md bg-brand/10 text-brand flex items-center justify-center text-[11px] font-bold">3</span>
                            <span>Tipo de Certificado Oficial y Políticas de Emisión</span>
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">Defina o actualice el mérito que acreditará esta actividad</p>
                    </div>
                    <span class="text-[10px] bg-slate-100/80 border border-slate-200 text-slate-700 px-2.5 py-1 rounded-md font-bold">Multi-Tipo</span>
                </div>

                <input type="hidden" name="certificate_type_id" :value="selectedTypeId">

                <div>
                    <label for="activity-certificate-type" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        TIPO DE CERTIFICADO A EMITIR <span class="text-red-500">*</span>
                    </label>
                    <select id="activity-certificate-type" :value="selectedTypeId" @change="onTypeSelect($event.target.value)" class="w-full block py-3 px-4 text-base font-semibold text-slate-900 rounded-xl border-2 border-brand/25 bg-white shadow-xs transition hover:border-brand/50 focus:border-brand focus:ring-2 focus:ring-brand/20">
                        @foreach($types as $tp)
                            <option value="{{ $tp->id }}">{{ $tp->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-slate-500 mt-1.5">Determina el reconocimiento oficial y las reglas de emisión de este documento.</p>
                </div>

                <!-- Contextual Options for Selected Type -->
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-5">
                    <!-- Validity Scheme Options -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Esquema de Validez y Caducidad
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="flex items-start gap-3 p-3 bg-white rounded-xl border cursor-pointer hover:border-slate-300"
                                   :class="validityMode === 'permanent' ? 'border-brand ring-2 ring-brand/20 bg-brand/5' : 'border-slate-200'">
                                <input type="radio" name="validity_mode" value="permanent" x-model="validityMode" class="mt-0.5 text-brand focus:ring-brand">
                                <div>
                                    <div class="flex items-center gap-1.5 font-bold text-xs text-slate-900">
                                        <span><x-icon name="infinity" class="size-4 align-middle" /></span> Vigencia Permanente / Vitalicia
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5">El certificado no vence jamás. Solo registrará la fecha de emisión.</p>
                                </div>
                            </label>

                            <label class="flex items-start gap-3 p-3 bg-white rounded-xl border cursor-pointer hover:border-slate-300"
                                   :class="validityMode === 'temporal' ? 'border-brand ring-2 ring-brand/20 bg-brand/5' : 'border-slate-200'">
                                <input type="radio" name="validity_mode" value="temporal" x-model="validityMode" class="mt-0.5 text-brand focus:ring-brand">
                                <div>
                                    <div class="flex items-center gap-1.5 font-bold text-xs text-slate-900">
                                        <x-icon name="hourglass" class="size-4 align-middle" /> Con Vencimiento Temporal
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5">El certificado expirará luego del período configurado.</p>
                                </div>
                            </label>
                        </div>

                        <!-- Temporal Duration Selector -->
                        <div x-show="validityMode === 'temporal'" class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <h5 class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Duración de la Validez:</h5>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="flex items-center gap-1 text-xs cursor-pointer">
                                    <input type="radio" name="validity_years" value="1" x-model.number="validityYears" class="text-brand">
                                    <span>1 Año</span>
                                </label>
                                <label class="flex items-center gap-1 text-xs cursor-pointer">
                                    <input type="radio" name="validity_years" value="2" x-model.number="validityYears" class="text-brand">
                                    <span>2 Años</span>
                                </label>
                                <label class="flex items-center gap-1 text-xs cursor-pointer font-bold text-brand">
                                    <input type="radio" name="validity_years" value="3" x-model.number="validityYears" class="text-brand">
                                    <span>3 Años (Estándar UMSA)</span>
                                </label>
                                <label class="flex items-center gap-1 text-xs cursor-pointer">
                                    <input type="radio" name="validity_years" value="5" x-model.number="validityYears" class="text-brand">
                                    <span>5 Años</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Score and Evaluation Options -->
                    <div x-show="currentType && currentType.has_score" x-cloak class="pt-4 border-t border-slate-200 space-y-3">
                        <div class="flex items-start gap-2">
                            <span class="mt-0.5 text-base"><x-icon name="chart-no-axes-column-increasing" class="size-4 align-middle" /></span>
                            <h5 class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Configuración de Calificación y Puntajes</h5>
                        </div>
                        <p class="text-xs text-slate-500">
                            Esta actividad admite notas individuales detectadas desde la nómina Excel/CSV o asignadas manualmente.
                        </p>

                        @include('activities.passing-score-field', ['minimum' => $activity->min_passing_score])

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            <label class="flex items-center gap-2.5 p-3 bg-white rounded-xl border border-slate-200 cursor-pointer">
                                <input type="checkbox" name="show_score_on_pdf" value="1" x-model="showScorePdf" class="rounded text-brand focus:ring-brand">
                                <span class="text-xs font-medium text-slate-800">Mostrar puntaje / mención en el PDF impreso</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 bg-white rounded-xl border border-slate-200 cursor-pointer">
                                <input type="checkbox" name="show_score_on_portal" value="1" x-model="showScorePortal" class="rounded text-brand focus:ring-brand">
                                <span class="text-xs font-medium text-slate-800">Mostrar puntaje en el portal público de verificación QR</span>
                            </label>
                        </div>
                    </div>

                    <!-- Template Pre-Assignment (Optional) -->
                    <fieldset class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
                        <legend class="px-2 block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Presentación del certificado <span class="text-[10px] font-medium text-muted">Opcional</span></legend>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                    Plantilla Institucional para esta Actividad (Opcional)
                                </label>
                                <select name="certificate_template_id" x-model="selectedTemplateId"
                                        class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-brand">
                                    <option value="">-- Usar plantilla predeterminada del sistema --</option>
                                    @foreach($templates as $tpl)
                                        <option value="{{ $tpl->id }}" @selected(old('certificate_template_id', $config?->certificate_template_id) == $tpl->id)
                                                :hidden="!templateAvailable({{ $tpl->id }})" :disabled="!templateAvailable({{ $tpl->id }})">
                                            {{ $tpl->name }} ({{ $paperFormats[$tpl->configuration['page']['paper_format'] ?? 'a4']['name'] ?? 'A4' }} · {{ $tpl->orientation === 'landscape' ? 'Horizontal' : 'Vertical' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="custom_title" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Título especial del certificado (opcional)</label>
                                <input type="text" name="custom_title" id="custom_title" x-model="customTitle" maxlength="255" class="ft-input w-full" placeholder="Ej: CERTIFICADO DE APROBACIÓN CON MENCIÓN DE HONOR">
                                @error('custom_title')<p class="ft-field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="ft-dialog-actions">
                <a href="{{ route('activities.show', $activity) }}" class="ft-form-secondary">
                    Cancelar
                </a>
                <button type="submit" class="ft-form-primary">
                    Guardar Cambios
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
