@extends('layouts.app')

@section('page-title', 'Panel de Control Principal')

@section('content')
<div class="space-y-6">

    <!-- Institutional Authority Banner -->
    <div class="ft-hero relative overflow-hidden rounded-3xl p-6 sm:p-8 text-white">
        <div class="absolute -right-8 -bottom-10 opacity-10 mix-blend-soft-light pointer-events-none select-none">
            <img src="{{ asset('assets/institutional/logo_ft_umsa.svg') }}" class="w-64 h-64 object-contain" alt="">
        </div>

        <div class="relative z-10 flex flex-col 2xl:flex-row 2xl:items-center 2xl:justify-between gap-6">
            <div class="flex min-w-0 flex-col sm:flex-row items-start sm:items-center gap-5">
                <div class="inline-flex items-center gap-3.5 bg-white/8 backdrop-blur-md px-3.5 py-2.5 rounded-2xl border border-white/15 shrink-0">
                    <div class="w-12 h-14 flex items-center justify-center">
                        <img src="{{ asset('assets/institutional/logo_umsa.svg') }}" class="w-full h-full object-contain drop-shadow" alt="Escudo UMSA" onerror="this.onerror=null; this.src='{{ asset('assets/institutional/logo_umsa.png') }}';">
                    </div>
                    <div class="h-10 w-px bg-white/15"></div>
                    <div class="w-13 h-14 flex items-center justify-center">
                        <img src="{{ asset('assets/institutional/logo_ft_umsa.svg') }}" class="w-full h-full object-contain drop-shadow" alt="Escudo FT-UMSA" onerror="this.onerror=null; this.src='{{ asset('assets/institutional/logo_ft_umsa.png') }}';">
                    </div>
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="text-[10px] font-extrabold uppercase tracking-widest text-accent bg-accent/15 px-2.5 py-0.5 rounded-md border border-accent/25">
                            FT - UMSA
                        </span>
                        <span class="text-xs text-white/75 italic font-serif">
                            "Ciencia, cálculo y jerarquía Adelante Tecnología"
                        </span>
                    </div>

                    <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-white mt-2">
                        El mérito académico, bien respaldado.
                    </h2>

                    <p class="text-xs text-white/75 mt-2 leading-relaxed">
                        <span class="font-semibold text-white/95">Facultad de Tecnología</span>
                        <span class="mx-2 text-white/30">•</span>
                        <span class="font-medium text-white/90">{{ $settings['dean_position'] ?? 'Decano' }}:</span> {{ $settings['dean_name'] ?? 'Sin asignar' }}
                        <span class="mx-2 text-white/30">•</span>
                        <span class="font-medium text-white/90">{{ $settings['authority_position'] ?? 'Vicedecano' }}:</span> {{ $settings['authority_name'] ?? 'Sin asignar' }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <a href="{{ route('beneficiaries.import') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white text-xs font-medium rounded-xl border border-white/15 backdrop-blur-xs transition-all cursor-pointer">
                    <x-icon name="upload" class="w-4 h-4 text-accent" />
                    <span>Importar Estudiantes</span>
                </a>

                <a href="{{ route('activities.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white text-xs font-medium rounded-xl border border-white/15 backdrop-blur-xs transition-all cursor-pointer">
                    <x-icon name="calendar-days" class="w-4 h-4 text-white/80" />
                    <span>Nueva Actividad</span>
                </a>

                <a href="{{ route('templates.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white text-xs font-medium rounded-xl border border-white/15 backdrop-blur-xs transition-all cursor-pointer">
                    <x-icon name="layout-dashboard" class="w-4 h-4 text-white/80" />
                    <span>Plantillas</span>
                </a>
            </div>
        </div>
    </div>

    <!-- KPI Metric Cards Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

        <!-- Total Emitidos -->
        <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Certificados</p>
                <h3 class="text-2xl font-bold text-brand mt-1">{{ number_format($totalCertificates) }}</h3>
                <span class="text-[11px] text-slate-400">Histórico de emisiones</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-brand-soft text-brand flex items-center justify-center border border-brand/10">
                <x-icon name="file-text" class="w-6 h-6" />
            </div>
        </div>

        <!-- Vigentes -->
        <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Certificados Vigentes</p>
                <h3 class="text-2xl font-bold text-brand mt-1">{{ number_format($totalActive) }}</h3>
                <span class="text-[11px] text-slate-400 font-medium flex items-center gap-1 mt-0.5">
                    Regla de 3 años activa
                </span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-100">
                <x-icon name="check-circle-2" class="w-6 h-6" />
            </div>
        </div>

        <!-- Expirados -->
        <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Certificados Expirados</p>
                <h3 class="text-2xl font-bold text-brand mt-1">{{ number_format($totalExpired) }}</h3>
                <span class="text-[11px] text-slate-400 font-medium flex items-center gap-1 mt-0.5">
                    Mayor a 3 años
                </span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100">
                <x-icon name="clock-3" class="w-6 h-6" />
            </div>
        </div>

        <!-- Revocados -->
        <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 flex items-center justify-between hover:shadow-md transition-shadow">
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Revocados / Anulados</p>
                <h3 class="text-2xl font-bold text-brand mt-1">{{ number_format($totalRevoked) }}</h3>
                <span class="text-[11px] text-slate-400 font-medium flex items-center gap-1 mt-0.5">
                    Sin validez legal
                </span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-red-50 text-red-600 flex items-center justify-center border border-red-100">
                <x-icon name="ban" class="w-6 h-6" />
            </div>
        </div>

    </div>

    <!-- Quick Stats Secondary Row -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="ft-panel bg-white rounded-2xl p-4 shadow-xs border border-slate-200/80 flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-brand-soft text-brand flex items-center justify-center border border-brand/10">
                <x-icon name="users-round" class="w-5 h-5" />
            </div>
            <div>
                <span class="text-xs text-slate-500 font-medium block">Beneficiarios Registrados</span>
                <span class="text-lg font-bold text-brand">{{ number_format($totalBeneficiaries) }}</span>
            </div>
        </div>

        <div class="ft-panel bg-white rounded-2xl p-4 shadow-xs border border-slate-200/80 flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-brand-soft text-brand flex items-center justify-center border border-brand/10">
                <x-icon name="calendar-days" class="w-5 h-5" />
            </div>
            <div>
                <span class="text-xs text-slate-500 font-medium block">Actividades Académicas</span>
                <span class="text-lg font-bold text-brand">{{ number_format($totalActivities) }}</span>
            </div>
        </div>

        <div class="ft-panel bg-white rounded-2xl p-4 shadow-xs border border-slate-200/80 flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-slate-100 text-brand flex items-center justify-center border border-slate-200">
                <x-icon name="qr-code" class="w-5 h-5" />
            </div>
            <div>
                <span class="text-xs text-slate-500 font-medium block">Verificaciones QR Consultadas</span>
                <span class="text-lg font-bold text-brand">{{ number_format($totalVerifications) }}</span>
            </div>
        </div>
    </div>

    <!-- Recent Certificates Table & Verifications Feed -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Recent Certificates (2 Cols) -->
        <div class="lg:col-span-2 ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-brand">Últimos Certificados Emitidos</h3>
                    <p class="text-xs text-slate-500">Documentos generados recientemente por el personal</p>
                </div>
                <a href="{{ route('certificates.index') }}" class="text-xs font-semibold text-brand-hover hover:underline flex items-center gap-1">
                    <span>Ver todos</span>
                    <x-icon name="chevron-right" class="w-3.5 h-3.5" />
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3">Código</th>
                            <th class="px-5 py-3">Beneficiario</th>
                            <th class="px-5 py-3">Actividad</th>
                            <th class="px-5 py-3">Estado</th>
                            <th class="px-5 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentCertificates as $cert)
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-brand-hover">
                                    <a href="{{ route('certificates.show', $cert) }}" class="hover:underline">
                                        {{ $cert->certificate_code }}
                                    </a>
                                </td>
                                <td class="px-5 py-3 font-medium text-slate-900">
                                    {{ $cert->beneficiary->full_name }}
                                </td>
                                <td class="px-5 py-3 text-slate-600 truncate max-w-xs" title="{{ $cert->activity->name }}">
                                    {{ $cert->activity->name }}
                                </td>
                                <td class="px-5 py-3">
                                    @if($cert->isRevoked())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-red-100 text-red-800">
                                            REVOCADO
                                        </span>
                                    @elseif($cert->isExpired())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800">
                                            EXPIRADO
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800">
                                            VIGENTE
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right space-x-1">
                                    <a href="{{ route('certificates.preview', $cert) }}" target="_blank" title="Vista Previa PDF" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded-lg inline-block transition-colors">
                                        <x-icon name="eye" class="w-4 h-4" />
                                    </a>
                                    <a href="{{ route('certificates.download', $cert) }}" title="Descargar PDF" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded-lg inline-block transition-colors">
                                        <x-icon name="download" class="w-4 h-4" />
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-8 text-center text-slate-400">
                                    No hay certificados emitidos registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Verifications (1 Col) -->
        <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h3 class="text-sm font-bold text-brand">Actividad de Verificación QR</h3>
                <p class="text-xs text-slate-500">Últimas consultas públicas realizadas</p>
            </div>

            <div class="p-4 divide-y divide-slate-100">
                @forelse($recentVerifications as $ver)
                    <div class="py-3 flex items-start gap-3">
                        <span class="p-2 rounded-xl bg-slate-100 text-brand border border-slate-200 shrink-0">
                            <x-icon name="qr-code" class="w-4 h-4" />
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-semibold text-slate-800 truncate font-mono">
                                {{ $ver->certificate->certificate_code }}
                            </p>
                            <p class="text-[11px] text-slate-500 truncate">
                                {{ $ver->certificate->beneficiary->full_name }}
                            </p>
                            <div class="flex items-center justify-between text-[10px] text-slate-400 mt-1">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium">
                                    {{ $ver->verification_method === 'qr_scan' ? 'Escaneo QR' : 'Código Manual' }}
                                </span>
                                <span>{{ $ver->verified_at->diffForHumans() }}</span>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="py-8 text-center text-xs text-slate-400">
                        No hay consultas de verificación registradas aún.
                    </div>
                @endforelse
            </div>
        </div>

    </div>

</div>
@endsection