@extends('layouts.app')

@section('page-title', 'Perfil del Beneficiario')
@section('page-subtitle', 'Historial académico y certificados oficiales emitidos')

@section('content')
<div class="space-y-6">

    <!-- Top Navigation & Breadcrumb -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs">
            <a href="{{ route('beneficiaries.index') }}" class="text-slate-400 hover:text-brand transition-colors font-medium flex items-center gap-1.5 group">
                <x-icon name="users" class="size-3.5 text-slate-400 group-hover:text-brand transition-colors" />
                <span>Padrón de Beneficiarios</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-bold truncate max-w-xs sm:max-w-md">{{ $beneficiary->full_name }}</span>
        </nav>

        <a href="{{ route('beneficiaries.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-brand bg-white hover:bg-slate-50 border border-slate-200/90 hover:border-brand/30 rounded-xl shadow-2xs hover:shadow-xs transition-all group active:scale-95">
            <x-icon name="arrow-left" class="size-3.5 text-slate-400 group-hover:text-brand group-hover:-translate-x-1 transition-transform duration-200" />
            <span>Volver al Padrón</span>
        </a>
    </div>

    <!-- Banner Institucional del Beneficiario -->
    <section class="ft-hero relative overflow-hidden rounded-3xl p-6 text-white">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
            <div class="flex min-w-0 items-center gap-4">
                <div class="w-14 h-14 shrink-0 rounded-2xl bg-white/10 border border-accent/50 text-accent flex items-center justify-center font-bold text-xl shadow-inner backdrop-blur-xs">
                    {{ substr($beneficiary->first_name, 0, 1) }}{{ substr($beneficiary->last_name, 0, 1) }}
                </div>

                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="ft-eyebrow text-accent">Expediente Académico</span>
                        @if($organizationalUnit)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/10 text-white/95 border border-white/15">
                                <x-icon name="graduation-cap" class="size-3.5 text-accent" />
                                @if(auth()->user()->isUnitScoped())
                                    [{{ $organizationalUnit->code }}] {{ $organizationalUnit->name }}
                                @else
                                    {{ $organizationalUnit->name }}
                                @endif
                            </span>
                        @endif
                    </div>

                    <h2 class="text-xl sm:text-2xl font-bold text-white leading-snug break-words">
                        {{ $beneficiary->full_title_name }}
                    </h2>

                    <p class="text-xs text-white/75 font-mono">
                        {{ $beneficiary->formatted_document }} &bull; {{ $beneficiary->institution_or_department ?? 'Padrón Central UMSA' }}
                    </p>
                </div>
            </div>

            @if(auth()->user()->isSuperAdmin())
                <div class="shrink-0">
                    <a href="{{ route('beneficiaries.edit', $beneficiary) }}"
                       class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur-xs transition-all hover:bg-white/20">
                        <x-icon name="pencil" class="size-4 text-accent" />
                        <span>Editar Beneficiario</span>
                    </a>
                </div>
            @endif
        </div>
    </section>

    <!-- Información de Contacto y Registros Universitarios -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Información de Contacto -->
        <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Información de Contacto</h4>
                <span class="text-[11px] text-slate-400">Datos personales</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 break-words text-xs">
                <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Correo Electrónico</span>
                    <span class="text-slate-800 font-semibold block mt-1">{{ $beneficiary->email ?? 'No registrado' }}</span>
                </div>

                <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Teléfono / Celular</span>
                    <span class="text-slate-800 font-mono font-semibold block mt-1">{{ $beneficiary->phone ?? 'No registrado' }}</span>
                </div>

                <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Grado / Título Académico</span>
                    <span class="text-slate-800 font-semibold block mt-1">{{ $beneficiary->academic_title ?? 'Sin título especificado' }}</span>
                </div>

                <div class="rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Fecha de Registro</span>
                    <span class="text-slate-800 font-semibold block mt-1">{{ $beneficiary->created_at->format('d/m/Y H:i') }}</span>
                </div>

                @if($beneficiary->notes)
                    <div class="sm:col-span-2 rounded-xl bg-amber-50/70 border border-amber-200/80 p-3.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-900 block">Observaciones / Notas</span>
                        <p class="text-amber-950 mt-1 leading-relaxed">{{ $beneficiary->notes }}</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- Registros Universitarios -->
        <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Registros Universitarios (RU)</h4>
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-brand-soft text-brand">
                    {{ $beneficiary->registrationNumbers->count() }} matrícula(s)
                </span>
            </div>

            <div class="space-y-2.5">
                @forelse($beneficiary->registrationNumbers as $registrationNumber)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50/90 border border-slate-100 p-3.5">
                        <div class="flex items-center gap-2.5">
                            <span class="p-1.5 rounded-lg bg-brand-soft text-brand">
                                <x-icon name="id-card" class="size-4" />
                            </span>
                            <span class="font-mono text-sm font-bold text-brand">{{ $registrationNumber->registration_number }}</span>
                        </div>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-semibold bg-white text-slate-700 border border-slate-200/80">
                            [{{ $registrationNumber->organizationalUnit->code }}] {{ $registrationNumber->organizationalUnit->name }}
                        </span>
                    </div>
                @empty
                    <div class="rounded-xl bg-amber-50/70 border border-amber-200/80 p-4 text-xs text-amber-800 flex items-center gap-2.5">
                        <x-icon name="info" class="size-4 shrink-0 text-amber-700" />
                        <span>No hay Registros Universitarios (RU) asociados a este beneficiario.</span>
                    </div>
                @endforelse
            </div>
        </div>

    </div>

    <!-- Portafolio Académico 360 -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden w-full">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h4 class="text-sm font-bold text-brand uppercase tracking-wider">
                    {{ auth()->user()->isAdmin() ? 'Portafolio Académico 360° (Historial Unificado)' : 'Historial de Certificados Emitidos por tu Unidad' }}
                </h4>
                <p class="text-xs text-slate-500 mt-0.5">
                    @if(auth()->user()->isAdmin())
                        <strong class="text-slate-800">{{ $beneficiary->certificates->count() }}</strong> certificado(s) emitidos tanto por su carrera como por la Facultad u otras unidades
                    @else
                        <strong class="text-slate-800">{{ $beneficiary->certificates->count() }}</strong> certificado(s) emitidos por tu unidad organizacional
                    @endif
                </p>
            </div>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 whitespace-nowrap">Código</th>
                        <th class="px-5 py-3.5">Actividad Académica</th>
                        <th class="px-5 py-3.5">Unidad Emisora / Respaldo</th>
                        <th class="px-5 py-3.5">Tipo / Nota</th>
                        <th class="px-5 py-3.5 whitespace-nowrap">Emisión</th>
                        <th class="px-5 py-3.5">Estado</th>
                        <th class="px-5 py-3.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($beneficiary->certificates as $cert)
                        @php
                            $isOwnCareer = $cert->organizational_unit_id && $beneficiary->primary_organizational_unit_id && $cert->organizational_unit_id === $beneficiary->primary_organizational_unit_id;
                            $isFacultyWide = $cert->activity?->target_audience_mode === 'all_faculty' || ($cert->organizationalUnit && $cert->organizationalUnit->code === 'VICEDECANATO');
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3.5 font-mono font-bold text-brand whitespace-nowrap">
                                <a href="{{ route('certificates.show', $cert) }}" class="hover:text-action hover:underline transition-colors">
                                    {{ $cert->certificate_code }}
                                </a>
                            </td>

                            <td class="px-5 py-3.5 text-slate-800 font-medium max-w-xs truncate" title="{{ $cert->activity->name }}">
                                <a href="{{ route('activities.show', $cert->activity) }}" class="hover:text-brand hover:underline">
                                    {{ $cert->activity->name }}
                                </a>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($isOwnCareer)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        <x-icon name="check-circle-2" class="size-3.5" /> Propia ({{ $cert->organizationalUnit->code ?? 'CARRERA' }})
                                    </span>
                                @elseif($isFacultyWide)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-brand-soft text-brand border border-brand/15">
                                        <x-icon name="globe-2" class="size-3.5" /> Facultad de Tecnología
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100 border border-slate-200 text-slate-700" title="{{ $cert->activity?->resolution_number }}">
                                        <x-icon name="scroll-text" class="size-3.5 text-slate-500" /> {{ $cert->activity?->resolution_number ?? 'Resolución' }} / {{ $cert->organizationalUnit->code ?? 'Ext.' }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="text-slate-800 font-semibold">{{ $cert->certificateType->name }}</div>
                                @if($cert->score !== null || !empty($cert->score_label))
                                    <div class="text-[11px] text-emerald-700 font-bold mt-0.5">Nota: {{ $cert->score_label ?? ($cert->score . ' pts') }}</div>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-slate-600 whitespace-nowrap">
                                {{ $cert->issue_date->format('d/m/Y') }}
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($cert->isRevoked())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-50 text-red-700 border border-red-200">
                                        REVOCADO
                                    </span>
                                @elseif($cert->isExpired())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                        EXPIRADO
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                        VIGENTE
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('certificates.show', $cert) }}" class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/20 rounded-lg inline-block transition-colors" title="Detalle y QR">
                                    <x-icon name="qr-code" class="size-4 align-middle" />
                                </a>
                                <a href="{{ route('certificates.preview', $cert) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/20 rounded-lg inline-block transition-colors" title="Vista Previa PDF">
                                    <x-icon name="eye" class="size-4 align-middle" />
                                </a>
                                <a href="{{ route('certificates.download', $cert) }}" class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/20 rounded-lg inline-block transition-colors" title="Descargar PDF">
                                    <x-icon name="download" class="size-4 align-middle" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-slate-400">
                                No se han emitido certificados para este beneficiario todavía.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection