@extends('layouts.app')

@section('page-title', 'Detalle del Certificado')
@section('page-subtitle', 'Información completa, código QR, trazabilidad y estado de vigencia')

@section('content')
<div class="space-y-6" x-data="{ revokeModal: false }">

    <!-- Top Navigation & Breadcrumb -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
        <!-- Breadcrumbs (Left) -->
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs">
            <a href="{{ route('certificates.index') }}" class="text-slate-400 hover:text-brand transition-colors font-medium flex items-center gap-1.5 group">
                <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <span>Certificados</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-bold font-mono">{{ $certificate->certificate_code }}</span>
        </nav>

        <!-- Back Button (Right) -->
        <a href="{{ route('certificates.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-brand bg-white hover:bg-slate-50 border border-slate-200/90 hover:border-brand/30 rounded-xl shadow-2xs hover:shadow-xs transition-all group active:scale-95">
            <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand group-hover:-translate-x-1 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            <span>Volver a Certificados</span>
        </a>
    </div>

    <!-- Top Action Bar -->
    <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-5 rounded-2xl shadow-xs border border-slate-200/80">
        <div class="flex min-w-0 items-center gap-3">
            <div class="w-12 h-12 shrink-0 rounded-xl bg-red-50 text-action font-mono font-bold flex items-center justify-center text-xl">
                <x-icon name="scroll-text" class="size-4 align-middle" />
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-lg font-bold font-mono text-brand">{{ $certificate->certificate_code }}</h3>
                    @if($certificate->isRevoked())
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-100 text-red-800">
                            REVOCADO
                        </span>
                    @elseif($certificate->isExpired())
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                            EXPIRADO
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                            VIGENTE
                        </span>
                    @endif
                </div>
                <p class="break-all text-xs text-slate-400 font-mono">Token: {{ $certificate->verification_token }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('certificates.preview', $certificate) }}" target="_blank"
               class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-brand text-xs font-semibold rounded-lg border border-slate-200 transition-all flex items-center gap-1.5">
                <span><x-icon name="eye" class="size-4 align-middle" /> Vista Previa PDF</span>
            </a>

            <a href="{{ route('certificates.download', $certificate) }}"
               class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-all flex items-center gap-1.5">
                <span><x-icon name="inbox" class="size-4 align-middle" /> Descargar PDF</span>
            </a>

            @if(auth()->user()->isAdmin() && !$certificate->isRevoked())
                <button @click="revokeModal = true"
                        class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-semibold rounded-lg border border-red-200 transition-all flex items-center gap-1.5">
                    <span><x-icon name="ban" class="size-4 align-middle" /> Anular / Revocar</span>
                </button>
            @endif
        </div>
    </div>

    @if($certificate->isRevoked())
        <div class="p-5 bg-red-50 rounded-2xl border border-red-200 text-sm text-red-900 flex items-start gap-4">
            <span class="text-2xl"><x-icon name="alert-triangle" class="size-4 align-middle" /></span>
            <div>
                <h4 class="font-bold text-red-950">Certificado Revocado</h4>
                <p class="text-xs mt-0.5">Revocado el {{ $certificate->revoked_at->format('d/m/Y H:i') }} por <strong>{{ $certificate->revokedBy->name ?? 'Administrador' }}</strong>.</p>
                <p class="text-xs mt-1.5 bg-red-100/60 p-2.5 rounded-lg"><strong>Motivo:</strong> {{ $certificate->revocation_reason }}</p>
            </div>
        </div>
    @endif

    <!-- Main Grid: Info + QR Card -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Details Column (2 Cols) -->
        <div class="lg:col-span-2 space-y-6">

            <!-- Information Card -->
            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-5">
                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100 pb-2">Información del Certificado</h4>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-slate-400 block font-semibold">Beneficiario</span>
                        <a href="{{ route('beneficiaries.show', $certificate->beneficiary) }}" class="text-sm font-bold text-brand-hover hover:underline block mt-0.5">
                            {{ $certificate->beneficiary->full_title_name }}
                        </a>
                        <span class="text-slate-500">{{ $certificate->beneficiary->formatted_document }}</span>
                    </div>

                    <div>
                        <span class="text-slate-400 block font-semibold">Tipo de Certificación</span>
                        <span class="text-sm font-bold text-slate-800 block mt-0.5">{{ $certificate->certificateType->name }}</span>
                        <span class="text-slate-500">{{ $certificate->certificateTemplate->name ?? 'Plantilla Oficial' }}</span>
                    </div>

                    <div class="sm:col-span-2">
                        <span class="text-slate-400 block font-semibold">Actividad Académica</span>
                        <a href="{{ route('activities.show', $certificate->activity) }}" class="text-sm font-semibold text-slate-900 hover:underline block mt-0.5">
                            {{ $certificate->activity->name }}
                        </a>
                        <span class="text-slate-500">{{ $certificate->activity->formatted_date_range }} - {{ $certificate->activity->academic_hours }} horas</span>
                    </div>

                    <div>
                        <span class="text-slate-400 block font-semibold">Fecha de Emisión</span>
                        <span class="text-sm font-semibold text-slate-800 block mt-0.5">{{ $certificate->issue_date->format('d/m/Y') }}</span>
                    </div>

                    <div>
                        <span class="text-slate-400 block font-semibold">Vigencia / Expiración</span>
                        @if($certificate->isPermanent())
                            <span class="text-sm font-bold text-purple-700 block mt-0.5"><x-icon name="infinity" class="size-4 align-middle" /> VIGENCIA PERMANENTE</span>
                            <span class="text-[10px] text-purple-600 font-medium">Documento vitalicio (sin caducidad)</span>
                        @else
                            <span class="text-sm font-semibold text-slate-800 block mt-0.5">{{ $certificate->expiration_date?->format('d/m/Y') ?? 'No definida' }}</span>
                            <span class="text-[10px] text-emerald-600 font-medium">Vigencia temporal</span>
                        @endif
                    </div>

                    @if($certificate->hasScore())
                        <div class="sm:col-span-2 p-3 bg-amber-50 rounded-xl border border-amber-200">
                            <span class="text-amber-900 block font-bold text-xs uppercase tracking-wider">Calificación / Nota Obtenida</span>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="text-lg"><x-icon name="chart-no-axes-column-increasing" class="size-4 align-middle" /></span>
                                <span class="text-base font-extrabold text-amber-950">{{ $certificate->formatted_score }}</span>
                                @if($certificate->score !== null)
                                    <span class="text-xs text-amber-700 font-semibold">({{ $certificate->score }} puntos)</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div>
                        <span class="text-slate-400 block font-semibold">Emitido Por</span>
                        <span class="text-slate-800 font-medium block mt-0.5">{{ $certificate->generatedBy->name ?? 'Personal del Vicedecanato' }}</span>
                        <span class="text-[10px] text-slate-400">{{ $certificate->created_at->format('d/m/Y H:i') }}</span>
                    </div>

                    <div>
                        <span class="text-slate-400 block font-semibold">Hash SHA-256 de Integridad</span>
                        <span class="font-mono text-[10px] text-slate-600 block mt-0.5 break-all">{{ $certificate->integrity_hash }}</span>
                    </div>
                </div>
            </div>

            <!-- Frozen Documental Snapshot Card -->
            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <div class="flex items-center gap-2">
                        <span class="text-base"><x-icon name="snowflake" class="size-4 align-middle" /></span>
                        <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Estado Documental Congelado (Inmutabilidad)</h4>
                    </div>
                    <span class="bg-emerald-50 text-emerald-800 text-[10px] font-bold px-2.5 py-0.5 rounded-full border border-emerald-200">
                        <x-icon name="check" class="size-4 align-middle" /> Inalterable
                    </span>
                </div>

                <p class="text-xs text-slate-500">
                    Este certificado cuenta con un snapshot criptográfico inmutable. Cualquier edición posterior en la plantilla o en las autoridades institucionales no afectará el diseño, firmas ni redacción original de este documento emitido.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs pt-1">
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200">
                        <span class="text-slate-400 block text-[11px] font-semibold">Plantilla Utilizada</span>
                        <span class="font-bold text-slate-800 block mt-0.5">
                            {{ $certificate->snapshot_data['template_name'] ?? $certificate->certificateTemplate->name ?? 'Plantilla Oficial' }}
                        </span>
                        <span class="text-[10px] text-slate-500 font-mono">
                            Versión: v{{ $certificate->snapshot_data['template_version'] ?? ($certificate->templateVersion->version_number ?? 1) }}.0
                        </span>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200">
                        <span class="text-slate-400 block text-[11px] font-semibold">Autoridad(es) Firmante(s)</span>
                        @if(!empty($certificate->snapshot_data['signatures']))
                            @foreach($certificate->snapshot_data['signatures'] as $sig)
                                <div class="mt-1 text-slate-800 font-medium">
                                    • {{ $sig['name'] ?? '' }} ({{ $sig['position'] ?? '' }})
                                </div>
                            @endforeach
                        @else
                            <span class="font-medium text-slate-800 mt-0.5 block">Ing. Aniceto Velarde Forest (Vicedecano)</span>
                        @endif
                    </div>
                </div>

                @if(!empty($certificate->custom_fields_data['nota_especial']))
                    <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs">
                        <span class="text-amber-800 font-bold block">Personalización Especial de este Certificado:</span>
                        <span class="text-amber-900 mt-0.5 block">{{ $certificate->custom_fields_data['nota_especial'] }}</span>
                    </div>
                @endif
            </div>

            <!-- Verification History Log -->
            <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <div class="p-5 border-b border-slate-100">
                    <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Registro de Consultas Públicas (Escaneos QR)</h4>
                    <p class="text-xs text-slate-400 mt-0.5">Total de comprobaciones: {{ $certificate->verifications->count() }}</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="px-5 py-2.5">Fecha y Hora</th>
                                <th class="px-5 py-2.5">Método</th>
                                <th class="px-5 py-2.5">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($certificate->verifications()->latest('id')->take(5)->get() as $ver)
                                <tr>
                                    <td class="px-5 py-2.5 font-medium text-slate-800">{{ $ver->verified_at->format('d/m/Y H:i:s') }}</td>
                                    <td class="px-5 py-2.5">{{ $ver->verification_method === 'qr_scan' ? 'Escaneo QR' : 'Código Manual' }}</td>
                                    <td class="px-5 py-2.5 font-mono text-slate-500">{{ $ver->ip_address }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-5 py-6 text-center text-slate-400">
                                        Aún no se han registrado escaneos del código QR para este certificado.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- QR Column (1 Col) -->
        <div class="space-y-6">

            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 text-center space-y-4">
                <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Código QR de Autenticidad</h4>

                <div class="p-4 bg-slate-50 rounded-2xl inline-block border border-slate-100 shadow-inner">
                    {!! SimpleSoftwareIO\QrCode\Facades\QrCode::size(170)->generate($certificate->verification_url) !!}
                </div>

                <div class="text-xs text-slate-500">
                    <span class="font-bold text-slate-700 block">URL de Verificación Segura</span>
                    <input type="text" readonly value="{{ $certificate->verification_url }}"
                           class="mt-1 w-full text-[11px] font-mono py-1.5 px-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-600 text-center select-all">
                </div>

                <div class="pt-2">
                    <a href="{{ $certificate->verification_url }}" target="_blank"
                       class="w-full py-2.5 px-4 bg-action hover:bg-action-hover text-white text-xs font-bold rounded-xl shadow-xs transition-all inline-block">
                        Probar Verificación Pública &rarr;
                    </a>
                </div>
            </div>

        </div>

    </div>

    <!-- Revocation Modal -->
    <div x-show="revokeModal" role="dialog" aria-modal="true" aria-labelledby="revoke-certificate-title" @keydown.escape.window="revokeModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="ft-form-dialog max-w-lg w-full p-4 sm:p-6 space-y-5" @click.away="revokeModal = false">
            <div class="ft-dialog-heading">
                <div><h3 id="revoke-certificate-title">Revocar certificado</h3><p class="ft-field-help">Acción sobre el certificado {{ $certificate->certificate_code }}.</p></div>
                <button type="button" @click="revokeModal = false" class="ft-dialog-close" aria-label="Cerrar">&times;</button>
            </div>

            <p class="rounded-xl border border-action/15 bg-action-soft p-4 text-sm leading-relaxed text-ink">
                Está a punto de anular el certificado <strong class="font-mono text-slate-900">{{ $certificate->certificate_code }}</strong>. Una vez revocado, la página pública de verificación mostrará inmediatamente el estado <strong>REVOCADO</strong>.
            </p>

            <form method="POST" action="{{ route('certificates.revoke', $certificate) }}" class="space-y-4">
                @csrf
                <div>
                    <label for="revocation_reason" class="ft-field-label">
                        Motivo de la revocación <span class="text-red-500">*</span>
                    </label>
                    <textarea name="revocation_reason" id="revocation_reason" rows="3" required
                              class="ft-input"
                              placeholder="Indique claramente la justificación institucional..."></textarea>
                </div>

                <div class="ft-dialog-actions">
                    <button type="button" @click="revokeModal = false" class="ft-form-secondary">
                        Cancelar
                    </button>
                    <button type="submit" class="ft-form-primary">
                        Confirmar Revocación
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
