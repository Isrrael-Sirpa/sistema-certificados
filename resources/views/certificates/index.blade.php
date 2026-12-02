@extends('layouts.app')

@section('page-title', 'Gestión de Certificados')
@section('page-subtitle', 'Consulta, filtrado, emisión y control de vigencia institucional')

@section('content')
<div class="space-y-6">

    <!-- Filters & Search Bar Card -->
    <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('certificates.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">

            <!-- Search -->
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Buscar</label>
                <div class="relative">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Código, beneficiario, CI..."
                           class="w-full pl-9 pr-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand focus:border-transparent">
                    <span class="absolute left-3 top-2.5 text-slate-400 text-xs"><x-icon name="search" class="size-4 align-middle" /></span>
                </div>
            </div>

            <!-- Status -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Estado</label>
                <select name="status" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand">
                    <option value="">Todos los Estados</option>
                    <option value="VIGENTE" {{ request('status') === 'VIGENTE' ? 'selected' : '' }}>Vigentes (Válidos)</option>
                    <option value="EXPIRADO" {{ request('status') === 'EXPIRADO' ? 'selected' : '' }}>Expirados</option>
                    <option value="REVOCADO" {{ request('status') === 'REVOCADO' ? 'selected' : '' }}>Revocados / Anulados</option>
                </select>
            </div>

            <!-- Activity -->
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Actividad</label>
                <select name="activity_id" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand">
                    <option value="">Todas las Actividades</option>
                    @foreach($activities as $act)
                        <option value="{{ $act->id }}" {{ request('activity_id') == $act->id ? 'selected' : '' }}>{{ Str::limit($act->name, 35) }}</option>
                    @endforeach
                </select>
            </div>

            @if(auth()->user()->isAdmin())
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Carrera / Unidad</label>
                    <select name="unit_id" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand">
                        <option value="">Todas las Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>[{{ $u->code }}] {{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <!-- Buttons -->
            <div class="flex items-end gap-2">
                <button type="submit" class="w-full py-2 px-4 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-lg transition-all shadow-xs">
                    Filtrar
                </button>
                @if(request()->hasAny(['search', 'status', 'activity_id', 'certificate_type_id']))
                    <a href="{{ route('certificates.index') }}"
                   class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg text-xs font-semibold whitespace-nowrap transition-colors"
                    title="Limpiar filtros">Limpiar
                    </a>
                @endif
            </div>

        </form>
    </div>

    <!-- Certificates Table Card -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">

        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-brand">Listado General de Certificados</h3>
                <p class="text-xs text-slate-500">Mostrando {{ $certificates->total() }} certificado(s) registrados</p>
            </div>

            <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('certificates.portal-visibility.bulk') }}">
                    @csrf
                    <input type="hidden" name="is_public" value="1">
                    @foreach(request()->only(['search', 'status', 'activity_id', 'certificate_type_id', 'unit_id']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button type="button" @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $hiddenCount }} certificado(s) de los resultados filtrados como visibles?' })" class="px-3 py-2 bg-slate-100/80 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200">Marcar todos como visibles ({{ $hiddenCount }})</button>
                </form>
                <form method="POST" action="{{ route('certificates.portal-visibility.bulk') }}">
                    @csrf
                    <input type="hidden" name="is_public" value="0">
                    @foreach(request()->only(['search', 'status', 'activity_id', 'certificate_type_id', 'unit_id']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button type="button" @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $visibleCount }} certificado(s) de los resultados filtrados como ocultos?' })" class="px-3 py-2 bg-slate-100/80 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200">Marcar todos como ocultos ({{ $visibleCount }})</button>
                </form>
                <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 px-3.5 py-2 bg-slate-50 hover:bg-slate-100 text-brand text-xs font-semibold rounded-xl border border-slate-200/80 transition-all hover:border-slate-300 shadow-2xs">
                    <x-icon name="chart-no-axes-column-increasing" class="w-4 h-4 text-brand-hover" />
                    <span>Reportes y Estadísticas</span>
                </a>
            </div>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Beneficiario / Doc</th>
                        <th class="px-5 py-3">Actividad</th>
                        <th class="px-5 py-3">Tipo</th>
                        <th class="px-5 py-3">Emisión</th>
                        <th class="px-5 py-3">Vencimiento</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3">Portal público</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($certificates as $cert)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3 font-mono font-bold text-brand-hover">
                                <a href="{{ route('certificates.show', $cert) }}" class="hover:underline">
                                    {{ $cert->certificate_code }}
                                </a>
                            </td>
                            <td class="px-5 py-3">
                                <a href="{{ route('beneficiaries.show', $cert->beneficiary) }}" class="font-semibold text-slate-900 hover:text-brand-hover block">
                                    {{ $cert->beneficiary->full_name }}
                                </a>
                                <span class="text-[10px] text-slate-400">{{ $cert->beneficiary->formatted_document }}</span>
                            </td>
                            <td class="px-5 py-3 text-slate-700 max-w-xs truncate" title="{{ $cert->activity->name }}">
                                <div>{{ $cert->activity->name }}</div>
                                @if($cert->organizationalUnit)
                                    <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-100 text-slate-700 border border-slate-200 mt-0.5">
                                        [{{ $cert->organizationalUnit->code }}] {{ $cert->organizationalUnit->name }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                {{ $cert->certificateType->name }}
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                {{ $cert->issue_date->format('d/m/Y') }}
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                @if($cert->isPermanent())
                                    <span class="inline-flex items-center gap-1 font-bold text-slate-700 text-[11px]">
                                        <span><x-icon name="infinity" class="size-4 align-middle" /></span> Vitalicio
                                    </span>
                                @else
                                    {{ $cert->expiration_date?->format('d/m/Y') ?? '---' }}
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if($cert->isRevoked())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-red-100 text-red-800 border border-red-200">
                                        REVOCADO
                                    </span>
                                @elseif($cert->isExpired())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        EXPIRADO
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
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
                                <a href="{{ route('certificates.show', $cert) }}" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded inline-block" title="Detalle y QR">
                                    <x-icon name="search" class="size-4 align-middle" />
                                </a>
                                <a href="{{ route('certificates.preview', $cert) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded inline-block" title="Vista Previa PDF">
                                    <x-icon name="eye" class="size-4 align-middle" />
                                </a>
                                <a href="{{ route('certificates.download', $cert) }}" class="p-1.5 text-slate-500 hover:text-green-700 hover:bg-slate-100 rounded inline-block" title="Descargar PDF">
                                    <x-icon name="inbox" class="size-4 align-middle" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-12 text-center text-slate-400">
                                No se encontraron certificados con los criterios seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($certificates->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $certificates->links() }}
            </div>
        @endif

    </div>

<div x-data="{ visibilityForm: null, visibilityMessage: '' }" @confirm-visibility.window="visibilityForm = $event.detail.form; visibilityMessage = $event.detail.message" x-show="visibilityForm !== null" x-cloak role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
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
