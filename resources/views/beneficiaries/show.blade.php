@extends('layouts.app')

@section('page-title', 'Perfil del Beneficiario')
@section('page-subtitle', 'Historial académico y certificados oficiales emitidos')

@section('content')
<div class="space-y-6">

    <!-- Top Navigation & Breadcrumb -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
        <!-- Breadcrumbs (Left) -->
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs">
            <a href="{{ route('beneficiaries.index') }}" class="text-slate-400 hover:text-brand transition-colors font-medium flex items-center gap-1.5 group">
                <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
                </svg>
                <span>Padrón de Beneficiarios</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-bold truncate max-w-xs sm:max-w-md">{{ $beneficiary->full_name }}</span>
        </nav>

        <!-- Back Button (Right) -->
        <a href="{{ route('beneficiaries.index') }}"
           class="inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-brand bg-white hover:bg-slate-50 border border-slate-200/90 hover:border-brand/30 rounded-xl shadow-2xs hover:shadow-xs transition-all group active:scale-95">
            <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-brand group-hover:-translate-x-1 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            <span>Volver al Padrón</span>
        </a>
    </div>

    <!-- Header Card -->
    <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 flex flex-wrap items-center justify-between gap-4">
        <div class="flex min-w-0 items-center gap-4">
            <div class="w-14 h-14 shrink-0 rounded-2xl bg-brand text-white flex items-center justify-center font-bold text-xl shadow-md">
                {{ substr($beneficiary->first_name, 0, 1) }}{{ substr($beneficiary->last_name, 0, 1) }}
            </div>
            <div class="min-w-0 break-words">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <h3 class="text-xl font-bold text-brand">{{ $beneficiary->full_title_name }}</h3>
                    @if($organizationalUnit)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold bg-brand/10 text-brand border border-brand/20">
                            <x-icon name="graduation-cap" class="size-4 align-middle" />
                            @if(auth()->user()->isUnitScoped())
                                Unidad: [{{ $organizationalUnit->code }}] {{ $organizationalUnit->name }}
                            @else
                                Carrera: {{ $organizationalUnit->name }}
                            @endif
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 font-mono">{{ $beneficiary->formatted_document }} - {{ $beneficiary->institution_or_department ?? 'Padrón Central UMSA' }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->isSuperAdmin())
            <a href="{{ route('beneficiaries.edit', $beneficiary) }}"
               class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition-all flex items-center gap-1.5">
                <span><x-icon name="pencil" class="size-4 align-middle" /></span>
                <span>Editar Beneficiario</span>
            </a>
            @endif
        </div>
    </div>

    <!-- Details and Certificate History -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Beneficiary Info -->
        <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100 pb-2">Información de Contacto</h4>

            <div class="space-y-3 break-words text-xs">
                <div>
                    <span class="text-slate-400 block font-semibold">Correo Electrónico</span>
                    <span class="text-slate-800 font-medium">{{ $beneficiary->email ?? 'No registrado' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-semibold">Teléfono</span>
                    <span class="text-slate-800 font-medium">{{ $beneficiary->phone ?? 'No registrado' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-semibold">Grado / Título Académico</span>
                    <span class="text-slate-800 font-medium">{{ $beneficiary->academic_title ?? 'Sin título' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-semibold">Fecha de Registro</span>
                    <span class="text-slate-800 font-medium">{{ $beneficiary->created_at->format('d/m/Y H:i') }}</span>
                </div>
                @if($beneficiary->notes)
                    <div>
                        <span class="text-slate-400 block font-semibold">Notas</span>
                        <p class="text-slate-600 bg-slate-50 p-2.5 rounded-lg mt-1">{{ $beneficiary->notes }}</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="ft-panel bg-white rounded-2xl p-6 shadow-xs border border-slate-200/80 space-y-4">
            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100 pb-2">Registros Universitarios</h4>
            @forelse($beneficiary->registrationNumbers as $registrationNumber)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-3">
                    <span class="font-mono text-sm font-semibold text-slate-800">{{ $registrationNumber->registration_number }}</span>
                    <span class="text-xs text-slate-600">[{{ $registrationNumber->organizationalUnit->code }}] {{ $registrationNumber->organizationalUnit->name }}</span>
                </div>
            @empty
                <p class="text-xs text-amber-700">No hay RU registrados.</p>
            @endforelse
        </div>
        </div>
        <!-- Certificate History -->
        <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden w-full">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h4 class="text-xs font-bold text-brand uppercase tracking-wider">Portafolio Académico 360° (Historial Unificado)</h4>
                    <p class="text-xs text-slate-400">{{ $beneficiary->certificates->count() }} certificado(s) emitidos tanto por su carrera como por la Facultad u otras unidades</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                        <tr>
                            <th class="px-5 py-3">Código</th>
                            <th class="px-5 py-3">Actividad Académica</th>
                            <th class="px-5 py-3">Unidad Emisora / Respaldo</th>
                            <th class="px-5 py-3">Tipo / Nota</th>
                            <th class="px-5 py-3">Emisión</th>
                            <th class="px-5 py-3">Estado</th>
                            <th class="px-5 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($beneficiary->certificates as $cert)
                            @php
                                $isOwnCareer = $cert->organizational_unit_id && $beneficiary->primary_organizational_unit_id && $cert->organizational_unit_id === $beneficiary->primary_organizational_unit_id;
                                $isFacultyWide = $cert->activity?->target_audience_mode === 'all_faculty' || ($cert->organizationalUnit && $cert->organizationalUnit->code === 'VICEDECANATO');
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-5 py-3 font-mono font-bold text-brand-hover">
                                    <a href="{{ route('certificates.show', $cert) }}" class="hover:underline">
                                        {{ $cert->certificate_code }}
                                    </a>
                                </td>
                                <td class="px-5 py-3 text-slate-800 max-w-xs truncate" title="{{ $cert->activity->name }}">
                                    {{ $cert->activity->name }}
                                </td>
                                <td class="px-5 py-3">
                                    @if($isOwnCareer)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <x-icon name="check-circle-2" class="size-4 align-middle" /> Propia Carrera ({{ $cert->organizationalUnit->code ?? 'CARRERA' }})
                                        </span>
                                    @elseif($isFacultyWide)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700">
                                            <x-icon name="globe-2" class="size-4 align-middle" /> Facultad de Tecnología
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-slate-100/80 border border-slate-200 text-slate-700" title="{{ $cert->activity?->resolution_number }}">
                                            <x-icon name="scroll-text" class="size-4 align-middle" /> {{ $cert->activity?->resolution_number ?? 'Resolución' }} / {{ $cert->organizationalUnit->code ?? 'Ext.' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="text-slate-800 font-semibold">{{ $cert->certificateType->name }}</div>
                                    @if($cert->score !== null || !empty($cert->score_label))
                                        <div class="text-[10px] text-emerald-700 font-bold">Nota: {{ $cert->score_label ?? ($cert->score . ' pts') }}</div>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ $cert->issue_date->format('d/m/Y') }}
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
                                <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                                    <a href="{{ route('certificates.preview', $cert) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded inline-block" title="Vista Previa PDF">
                                        <x-icon name="eye" class="size-4 align-middle" />
                                    </a>
                                    <a href="{{ route('certificates.download', $cert) }}" class="p-1.5 text-slate-500 hover:text-green-700 hover:bg-slate-100 rounded inline-block" title="Descargar">
                                        <x-icon name="inbox" class="size-4 align-middle" />
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-8 text-center text-slate-400">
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
