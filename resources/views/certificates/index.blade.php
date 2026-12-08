@extends('layouts.app')

@section('page-title', 'Gestión de Certificados')
@section('page-subtitle', 'Consulta, filtrado, emisión y control de vigencia institucional')

@section('content')
<div class="space-y-6">

    <!-- Banner Institucional -->
    <section class="ft-hero relative overflow-hidden flex flex-wrap items-center justify-between gap-4 rounded-3xl p-6 text-white">
        <div>
            <p class="ft-eyebrow text-accent mb-2">Control Documental</p>
            <h2 class="text-xl font-bold text-white">Registro General de Certificados</h2>
            <p class="mt-1 text-sm text-white/80">Consulta autenticidad, controla la vigencia y gestiona la visibilidad en el portal público</p>
        </div>

        @if(auth()->user()->canAccessReports())
            <a href="{{ route('reports.index') }}"
               class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-medium text-white backdrop-blur-xs transition-all hover:bg-white/20">
                <x-icon name="chart-no-axes-column-increasing" class="size-4 text-accent" />
                <span>Reportes y Estadísticas</span>
            </a>
        @endif
    </section>

    <!-- Filtros en una sola línea -->
    <div class="bg-white p-4 rounded-2xl shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('certificates.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
            <div class="relative lg:col-span-4">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Buscar por código, beneficiario o CI..."
                       class="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                <span class="absolute left-3 top-2.5 text-slate-400 text-xs">
                    <x-icon name="search" class="size-4 align-middle" />
                </span>
            </div>

            <div class="lg:col-span-2">
                <select name="status" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                    <option value="">Todos los Estados</option>
                    <option value="VIGENTE" {{ request('status') === 'VIGENTE' ? 'selected' : '' }}>Vigentes (Válidos)</option>
                    <option value="EXPIRADO" {{ request('status') === 'EXPIRADO' ? 'selected' : '' }}>Expirados</option>
                    <option value="REVOCADO" {{ request('status') === 'REVOCADO' ? 'selected' : '' }}>Revocados / Anulados</option>
                </select>
            </div>

            <div class="{{ auth()->user()->isAdmin() ? 'lg:col-span-2' : 'lg:col-span-5' }}">
                <select name="activity_id" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                    <option value="">Todas las Actividades</option>
                    @foreach($activities as $act)
                        <option value="{{ $act->id }}" {{ request('activity_id') == $act->id ? 'selected' : '' }}>{{ Str::limit($act->name, 38) }}</option>
                    @endforeach
                </select>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="lg:col-span-3">
                    <select name="unit_id" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                        <option value="">Todas las Carreras / Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>[{{ $u->code }}] {{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="lg:col-span-1 flex items-center justify-end gap-2">
                <button type="submit" class="w-full lg:w-auto px-4 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl transition-all cursor-pointer">
                    Filtrar
                </button>
                @if(request()->hasAny(['search', 'status', 'activity_id', 'certificate_type_id', 'unit_id']))
                    <a href="{{ route('certificates.index') }}"
                       class="text-xs text-slate-400 hover:text-slate-600 px-1.5 py-2 whitespace-nowrap"
                       title="Limpiar filtros">Limpiar</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabla General de Certificados -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-brand uppercase tracking-wider">Listado General de Certificados</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Mostrando <strong class="text-slate-800">{{ $certificates->total() }}</strong> certificado(s) registrados
                </p>
            </div>

            <!-- Acciones masivas de visibilidad agrupadas -->
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-semibold text-slate-400 mr-1 hidden sm:inline">Visibilidad en lote:</span>
                <form method="POST" action="{{ route('certificates.portal-visibility.bulk') }}">
                    @csrf
                    <input type="hidden" name="is_public" value="1">
                    @foreach(request()->only(['search', 'status', 'activity_id', 'certificate_type_id', 'unit_id']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button type="button"
                            @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $hiddenCount }} certificado(s) de los resultados filtrados como visibles?' })"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50/80 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold rounded-xl border border-emerald-200/80 transition-colors cursor-pointer">
                        <x-icon name="eye" class="size-3.5" />
                        <span>Hacer visibles ({{ $hiddenCount }})</span>
                    </button>
                </form>

                <form method="POST" action="{{ route('certificates.portal-visibility.bulk') }}">
                    @csrf
                    <input type="hidden" name="is_public" value="0">
                    @foreach(request()->only(['search', 'status', 'activity_id', 'certificate_type_id', 'unit_id']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button type="button"
                            @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Marcar {{ $visibleCount }} certificado(s) de los resultados filtrados como ocultos?' })"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100/80 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl border border-slate-200 transition-colors cursor-pointer">
                        <x-icon name="eye-off" class="size-3.5" />
                        <span>Ocultar todos ({{ $visibleCount }})</span>
                    </button>
                </form>
            </div>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 whitespace-nowrap">Código</th>
                        <th class="px-5 py-3.5">Beneficiario / CI</th>
                        <th class="px-5 py-3.5">Actividad y Tipo</th>
                        <th class="px-5 py-3.5 whitespace-nowrap">Emisión / Vigencia</th>
                        <th class="px-5 py-3.5">Estado</th>
                        <th class="px-5 py-3.5">Portal Público</th>
                        <th class="px-5 py-3.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($certificates as $cert)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3.5 font-mono font-bold text-brand whitespace-nowrap">
                                <a href="{{ route('certificates.show', $cert) }}" class="hover:text-action hover:underline transition-colors">
                                    {{ $cert->certificate_code }}
                                </a>
                            </td>

                            <td class="px-5 py-3.5">
                                <a href="{{ route('beneficiaries.show', $cert->beneficiary) }}" class="font-semibold text-slate-900 hover:text-brand block leading-snug">
                                    {{ $cert->beneficiary->full_name }}
                                </a>
                                <span class="text-[11px] font-mono text-slate-500">{{ $cert->beneficiary->formatted_document }}</span>
                            </td>

                            <td class="px-5 py-3.5 max-w-xs">
                                <div class="font-medium text-slate-800 truncate" title="{{ $cert->activity->name }}">
                                    {{ $cert->activity->name }}
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-brand-soft text-brand">
                                        {{ $cert->certificateType->name }}
                                    </span>
                                    @if($cert->organizationalUnit)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-slate-100 text-slate-600 border border-slate-200/80" title="{{ $cert->organizationalUnit->name }}">
                                            {{ $cert->organizationalUnit->code }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="font-medium text-slate-700">{{ $cert->issue_date->format('d/m/Y') }}</div>
                                <div class="mt-0.5 text-[11px] text-slate-500">
                                    @if($cert->isPermanent())
                                        <span class="inline-flex items-center gap-1 font-semibold text-slate-600">
                                            <x-icon name="infinity" class="size-3.5" /> Vitalicio
                                        </span>
                                    @else
                                        Vence: {{ $cert->expiration_date?->format('d/m/Y') ?? '---' }}
                                    @endif
                                </div>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($cert->isRevoked())
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-50 text-red-700 border border-red-200">
                                        <span class="size-1.5 rounded-full bg-red-500"></span>
                                        REVOCADO
                                    </span>
                                @elseif($cert->isExpired())
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                        <span class="size-1.5 rounded-full bg-amber-500"></span>
                                        EXPIRADO
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                        VIGENTE
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    @if($cert->is_public)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="size-1.5 rounded-full bg-emerald-500"></span>Visible
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-slate-50 text-slate-600 border border-slate-200">
                                            <span class="size-1.5 rounded-full bg-slate-400"></span>Oculto
                                        </span>
                                    @endif

                                    <form method="POST" action="{{ route('certificates.portal-visibility.update', $cert) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_public" value="{{ $cert->is_public ? '0' : '1' }}">
                                        <button type="button"
                                                @click="$dispatch('confirm-visibility', { form: $el.closest('form'), message: '¿Confirmar que desea marcar este certificado como {{ $cert->is_public ? 'oculto' : 'visible' }} en el portal público?' })"
                                                class="text-[11px] font-semibold text-brand hover:text-action hover:underline cursor-pointer">
                                            {{ $cert->is_public ? 'Ocultar' : 'Mostrar' }}
                                        </button>
                                    </form>
                                </div>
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
                            <td colspan="7" class="px-5 py-12 text-center text-slate-400">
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

    <!-- Modal de confirmación de visibilidad -->
    <div x-data="{ visibilityForm: null, visibilityMessage: '' }"
         @confirm-visibility.window="visibilityForm = $event.detail.form; visibilityMessage = $event.detail.message"
         x-show="visibilityForm !== null"
         x-cloak
         role="dialog"
         aria-modal="true"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200">
            <h4 class="text-base font-bold text-brand mb-2">Visibilidad en Portal Público</h4>
            <p class="text-sm text-slate-600" x-text="visibilityMessage"></p>
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" @click="visibilityForm = null" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancelar</button>
                <button type="button" @click="visibilityForm.submit(); visibilityForm = null" class="rounded-xl bg-brand hover:bg-brand-deep px-4 py-2 text-xs font-semibold text-white">Confirmar</button>
            </div>
        </div>
    </div>

</div>
@endsection