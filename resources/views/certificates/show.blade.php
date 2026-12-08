@extends('layouts.app')

@section('page-title', 'Detalle del Certificado')
@section('page-subtitle', 'Información completa, código QR, trazabilidad y estado de vigencia')

@section('content')
<div class="space-y-6" x-data="{ revokeModal: false, copiedHash: false, copiedUrl: false }">

    <!-- Top Navigation & Breadcrumb -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs">
            <a href="{{ route('certificates.index') }}" class="text-slate-400 hover:text-brand transition-colors font-medium flex items-center gap-1.5 group">
                <x-icon name="scroll-text" class="size-3.5 text-slate-400 group-hover:text-brand transition-colors" />
                <span>Certificados</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-bold font-mono">{{ $certificate->certificate_code }}</span>
        </nav>

        <a href="{{ route('certificates.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-brand bg-white hover:bg-slate-50 border border-slate-200/90 hover:border-brand/30 rounded-xl shadow-2xs hover:shadow-xs transition-all group active:scale-95">
            <x-icon name="arrow-left" class="size-3.5 text-slate-400 group-hover:text-brand group-hover:-translate-x-1 transition-transform duration-200" />
            <span>Volver a Certificados</span>
        </a>
    </div>

    <!-- Banner Institucional del Certificado -->
    <section class="ft-hero relative overflow-hidden rounded-3xl p-6 text-white">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
            <div class="min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="ft-eyebrow text-accent">Documento Certificado</span>
                    @if($certificate->isRevoked())
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-500/20 text-red-100 border border-red-300/30">
                            <span class="size-1.5 rounded-full bg-red-300"></span>
                            REVOCADO
                        </span>
                    @elseif($certificate->isExpired())
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-400/20 text-amber-100 border border-amber-300/30">
                            <span class="size-1.5 rounded-full bg-amber-300"></span>
                            EXPIRADO
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-100 border border-emerald-300/30">
                            <span class="size-1.5 rounded-full bg-emerald-300"></span>
                            VIGENTE
                        </span>
                    @endif

                    @if($certificate->is_public)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-white/10 text-white/90 border border-white/15">
                            <x-icon name="globe" class="size-3 text-accent" /> Portal Público: Visible
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-white/5 text-white/70 border border-white/10">
                            <x-icon name="eye-off" class="size-3" /> Portal Público: Oculto
                        </span>
                    @endif
                </div>

                <h2 class="text-2xl font-bold font-mono tracking-tight text-white">
                    {{ $certificate->certificate_code }}
                </h2>

                <p class="break-all text-xs text-white/70 font-mono">
                    Token: {{ $certificate->verification_token }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <a href="{{ route('certificates.preview', $certificate) }}" target="_blank"
                   class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur-xs transition-all hover:bg-white/20">
                    <x-icon name="eye" class="size-4 text-white/85" />
                    <span>Vista Previa PDF</span>
                </a>

                <a href="{{ route('certificates.download', $certificate) }}"
                   class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-accent hover:bg-accent/90 px-4 py-2.5 text-xs font-bold text-brand-deep shadow-xs transition-all">
                    <x-icon name="download" class="size-4" />
                    <span>Descargar PDF</span>
                </a>

                @if(auth()->user()->isAdmin() && !$certificate->isRevoked())
                    <button type="button" @click="revokeModal = true"
                            class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-red-300/35 bg-red-950/45 hover:bg-red-900/70 px-4 py-2.5 text-xs font-semibold text-red-100 transition-all cursor-pointer">
                        <x-icon name="ban" class="size-4" />
                        <span>Anular / Revocar</span>
                    </button>
                @endif
            </div>
        </div>
    </section>

    @if($certificate->isRevoked())
        <div class="p-5 bg-red-50 rounded-2xl border border-red-200 text-sm text-red-900 flex items-start gap-4">
            <div class="p-2 rounded-xl bg-red-100 text-red-700 shrink-0">
                <x-icon name="alert-triangle" class="size-5" />
            </div>
            <div>
                <h4 class="font-bold text-red-950">Certificado Revocado</h4>
                <p class="text-xs mt-0.5">Revocado el {{ $certificate->revoked_at->format('d/m/Y H:i') }} por <strong>{{ $certificate->revokedBy->name ?? 'Administrador' }}</strong>.</p>
                <p class="text-xs mt-2 bg-red-100/70 p-2.5 rounded-xl border border-red-200/70"><strong>Motivo:</strong> {{ $certificate->revocation_reason }}</p>
            </div>
        </div>
    @endif

    <!-- Main Grid: Info + QR Card -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Details Column (2 Cols) -->
        <div class="lg:col-span-2 space-y-6">

            <!-- Information Card -->
            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Información del Certificado</h4>
                    @if($certificate->organizationalUnit)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-brand-soft text-brand">
                            [{{ $certificate->organizationalUnit->code }}] {{ $certificate->organizationalUnit->name }}
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Beneficiario</span>
                        <a href="{{ route('beneficiaries.show', $certificate->beneficiary) }}" class="text-sm font-bold text-brand hover:text-action hover:underline block mt-1 transition-colors">
                            {{ $certificate->beneficiary->full_title_name }}
                        </a>
                        <span class="text-slate-500 font-mono mt-0.5 block">{{ $certificate->beneficiary->formatted_document }}</span>
                    </div>

                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Tipo de Certificación</span>
                        <span class="text-sm font-bold text-slate-800 block mt-1">{{ $certificate->certificateType->name }}</span>
                        <span class="text-slate-500 mt-0.5 block">{{ $certificate->certificateTemplate->name ?? 'Plantilla Oficial' }}</span>
                    </div>

                    <div class="sm:col-span-2 rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Actividad Académica</span>
                        <a href="{{ route('activities.show', $certificate->activity) }}" class="text-sm font-bold text-slate-900 hover:text-brand hover:underline block mt-1 transition-colors">
                            {{ $certificate->activity->name }}
                        </a>
                        <span class="text-slate-500 mt-0.5 block">{{ $certificate->activity->formatted_date_range }} &bull; <strong>{{ $certificate->activity->academic_hours }}</strong> horas académicas</span>
                    </div>

                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Fecha de Emisión</span>
                        <span class="text-sm font-bold text-slate-800 block mt-1">{{ $certificate->issue_date->format('d/m/Y') }}</span>
                        <span class="text-[11px] text-slate-500 mt-0.5 block">Registrado a las {{ $certificate->created_at->format('H:i') }}</span>
                    </div>

                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Vigencia / Expiración</span>
                        @if($certificate->isPermanent())
                            <span class="text-sm font-bold text-slate-800 inline-flex items-center gap-1.5 mt-1">
                                <x-icon name="infinity" class="size-4 text-brand" /> Vigencia Permanente
                            </span>
                            <span class="text-[11px] text-slate-500 block mt-0.5">Documento vitalicio (sin caducidad)</span>
                        @else
                            <span class="text-sm font-bold text-slate-800 block mt-1">{{ $certificate->expiration_date?->format('d/m/Y') ?? 'No definida' }}</span>
                            <span class="text-[11px] text-emerald-700 font-medium block mt-0.5">Vigencia temporal</span>
                        @endif
                    </div>

                    @if($certificate->hasScore())
                        <div class="sm:col-span-2 p-3.5 bg-amber-50/80 rounded-xl border border-amber-200/90">
                            <span class="text-amber-900 block font-bold text-[11px] uppercase tracking-wider">Calificación / Nota Obtenida</span>
                            <div class="flex items-center gap-2 mt-1">
                                <x-icon name="chart-no-axes-column-increasing" class="size-4 text-amber-700" />
                                <span class="text-base font-extrabold text-amber-950">{{ $certificate->formatted_score }}</span>
                                @if($certificate->score !== null)
                                    <span class="text-xs text-amber-800 font-semibold">({{ $certificate->score }} puntos)</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Emitido Por</span>
                        <span class="text-slate-800 font-semibold block mt-1">{{ $certificate->generatedBy->name ?? 'Personal del Vicedecanato' }}</span>
                        <span class="text-[11px] text-slate-500 mt-0.5 block">{{ $certificate->created_at->format('d/m/Y H:i') }}</span>
                    </div>

                    <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Hash SHA-256 de Integridad</span>
                            <button type="button"
                                    @click="navigator.clipboard.writeText('{{ $certificate->integrity_hash }}'); copiedHash = true; setTimeout(() => copiedHash = false, 2000)"
                                    class="text-[11px] font-semibold text-brand hover:text-action transition-colors cursor-pointer">
                                <span x-show="!copiedHash">Copiar</span>
                                <span x-show="copiedHash" x-cloak class="text-emerald-700">Copiado</span>
                            </button>
                        </div>
                        <span class="font-mono text-[11px] text-slate-600 block mt-1.5 truncate" title="{{ $certificate->integrity_hash }}">
                            {{ $certificate->integrity_hash }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Frozen Documental Snapshot Card -->
            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <x-icon name="snowflake" class="size-4 text-brand" />
                        <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Estado Documental Congelado (Inmutabilidad)</h4>
                    </div>
                    <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-800 text-[10px] font-bold px-2.5 py-1 rounded-full border border-emerald-200">
                        <x-icon name="check" class="size-3.5" /> Inalterable
                    </span>
                </div>

                <p class="text-xs text-slate-500 leading-relaxed">
                    Este certificado cuenta con un snapshot criptográfico inmutable. Cualquier edición posterior en la plantilla o en las autoridades institucionales no afectará el diseño, firmas ni redacción original de este documento emitido.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs pt-1">
                    <div class="p-3.5 bg-slate-50/90 rounded-xl border border-slate-100">
                        <span class="text-slate-400 block text-[11px] font-semibold uppercase tracking-wider">Plantilla Utilizada</span>
                        <span class="font-bold text-slate-800 block mt-1">
                            {{ $certificate->snapshot_data['template_name'] ?? $certificate->certificateTemplate->name ?? 'Plantilla Oficial' }}
                        </span>
                        <span class="text-[11px] text-slate-500 font-mono mt-0.5 block">
                            Versión: v{{ $certificate->snapshot_data['template_version'] ?? ($certificate->templateVersion->version_number ?? 1) }}.0
                        </span>
                    </div>

                    <div class="p-3.5 bg-slate-50/90 rounded-xl border border-slate-100">
                        <span class="text-slate-400 block text-[11px] font-semibold uppercase tracking-wider">Autoridad(es) Firmante(s)</span>
                        @if(!empty($certificate->snapshot_data['signatures']))
                            @foreach($certificate->snapshot_data['signatures'] as $sig)
                                <div class="mt-1 text-slate-800 font-medium">
                                    &bull; {{ $sig['name'] ?? '' }} <span class="text-slate-500">({{ $sig['position'] ?? '' }})</span>
                                </div>
                            @endforeach
                        @else
                            <span class="font-medium text-slate-800 mt-1 block">Ing. Aniceto Velarde Forest (Vicedecano)</span>
                        @endif
                    </div>
                </div>

                @if(!empty($certificate->custom_fields_data['nota_especial']))
                    <div class="p-3.5 bg-amber-50 rounded-xl border border-amber-200 text-xs">
                        <span class="text-amber-800 font-bold block">Personalización Especial de este Certificado:</span>
                        <span class="text-amber-900 mt-0.5 block">{{ $certificate->custom_fields_data['nota_especial'] }}</span>
                    </div>
                @endif
            </div>

            <!-- Verification History Log -->
            <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Registro de Consultas Públicas (Escaneos QR)</h4>
                        <p class="text-xs text-slate-500 mt-0.5">Total de comprobaciones: <strong class="text-slate-800">{{ $certificate->verifications->count() }}</strong></p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                            <tr>
                                <th class="px-5 py-3">Fecha y Hora</th>
                                <th class="px-5 py-3">Método</th>
                                <th class="px-5 py-3">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($certificate->verifications()->latest('id')->take(5)->get() as $ver)
                                <tr>
                                    <td class="px-5 py-3 font-medium text-slate-800">{{ $ver->verified_at->format('d/m/Y H:i:s') }}</td>
                                    <td class="px-5 py-3">{{ $ver->verification_method === 'qr_scan' ? 'Escaneo QR' : 'Código Manual' }}</td>
                                    <td class="px-5 py-3 font-mono text-slate-500">{{ $ver->ip_address }}</td>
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

        <!-- QR & Public Portal Column (1 Col) -->
        <div class="space-y-6">

            <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 text-center space-y-4">
                <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Código QR de Autenticidad</h4>

                <div class="p-4 bg-slate-50 rounded-2xl inline-block border border-slate-200/80 shadow-inner">
                    {!! SimpleSoftwareIO\QrCode\Facades\QrCode::size(170)->generate($certificate->verification_url) !!}
                </div>

                <div class="text-xs text-slate-500 text-left space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-700">URL de Verificación Segura</span>
                        <button type="button"
                                @click="navigator.clipboard.writeText('{{ $certificate->verification_url }}'); copiedUrl = true; setTimeout(() => copiedUrl = false, 2000)"
                                class="text-[11px] font-semibold text-brand hover:text-action transition-colors cursor-pointer">
                            <span x-show="!copiedUrl">Copiar URL</span>
                            <span x-show="copiedUrl" x-cloak class="text-emerald-700">Copiada</span>
                        </button>
                    </div>
                    <input type="text" readonly value="{{ $certificate->verification_url }}"
                           class="w-full text-[11px] font-mono py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-600 select-all">
                </div>

                <div class="pt-1">
                    <a href="{{ $certificate->verification_url }}" target="_blank"
                       class="w-full py-2.5 px-4 bg-brand hover:bg-brand-deep text-white text-xs font-bold rounded-xl shadow-xs transition-all inline-flex items-center justify-center gap-1.5">
                        <span>Probar Verificación Pública</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            <!-- Control de Visibilidad en Portal Público -->
            <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Portal Público</h4>
                    @if($certificate->is_public)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>Visible
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-slate-50 text-slate-600 border border-slate-200">
                            <span class="size-1.5 rounded-full bg-slate-400"></span>Oculto
                        </span>
                    @endif
                </div>

                <p class="text-xs text-slate-500 leading-relaxed">
                    {{ $certificate->is_public
                        ? 'Este certificado aparece en las búsquedas públicas por CI o código.'
                        : 'Este certificado está oculto en las búsquedas generales del portal público.' }}
                </p>

                <form method="POST" action="{{ route('certificates.portal-visibility.update', $certificate) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="is_public" value="{{ $certificate->is_public ? '0' : '1' }}">
                    <button type="submit"
                            class="w-full py-2 px-3 rounded-xl border border-slate-200 bg-slate-50 hover:bg-accent/20 hover:border-accent text-xs font-semibold text-brand transition-all cursor-pointer">
                        {{ $certificate->is_public ? 'Ocultar en el portal público' : 'Hacer visible en el portal público' }}
                    </button>
                </form>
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