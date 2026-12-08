@extends('layouts.app')

@section('page-title', 'Reportes y Estadísticas')
@section('page-subtitle', 'Consolidado de emisiones, estados de vigencia y exportación')

@section('content')
@php
    $safeTotal = max((int) $total, 1);
    $pctVigentes = $total > 0 ? round(($totalVigentes / $safeTotal) * 100) : 0;
    $pctExpirados = $total > 0 ? round(($totalExpirados / $safeTotal) * 100) : 0;
    $pctRevocados = $total > 0 ? round(($totalRevocados / $safeTotal) * 100) : 0;
@endphp

<div class="space-y-6">

    <!-- Institutional Hero Banner -->
    <div class="ft-hero rounded-2xl p-6 sm:p-7 text-white shadow-sm border border-brand/20 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="space-y-1.5">
            <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-widest text-accent">
                <x-icon name="bar-chart-3" class="size-3.5" />
                <span>Consolidado Institucional</span>
            </div>
            <h2 class="text-2xl sm:text-[26px] font-bold tracking-tight text-white">
                Reportes y Estadísticas
            </h2>
            <p class="text-xs sm:text-sm text-white/75 flex flex-wrap items-center gap-2">
                <span>Periodo consultado:</span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-white/10 text-white font-mono text-xs border border-white/15">
                    {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} &rarr; {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}
                </span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 print:hidden">
            <button type="button" onclick="exportReportTableCSV()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/20 text-xs font-semibold transition-colors cursor-pointer">
                <x-icon name="download" class="size-4 text-accent" />
                <span>Exportar CSV</span>
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-accent hover:bg-amber-400 text-brand-deep text-xs font-bold shadow-xs transition-colors cursor-pointer">
                <x-icon name="printer" class="size-4" />
                <span>Imprimir / PDF</span>
            </button>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80 print:hidden">
        <form method="GET" action="{{ route('reports.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5 items-end">

            <div class="lg:col-span-2">
                <label for="report-start-date" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Desde</label>
                <input id="report-start-date" type="date" name="start_date" value="{{ $startDate }}"
                       class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
            </div>

            <div class="lg:col-span-2">
                <label for="report-end-date" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Hasta</label>
                <input id="report-end-date" type="date" name="end_date" value="{{ $endDate }}"
                       class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
            </div>

            <div class="{{ auth()->user()->isAdmin() ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                <label for="report-activity" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Actividad</label>
                <select id="report-activity" name="activity_id"
                        class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                    <option value="">Todas las actividades</option>
                    @foreach($activities as $act)
                        <option value="{{ $act->id }}" {{ $activityId == $act->id ? 'selected' : '' }}>{{ Str::limit($act->name, 34) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="{{ auth()->user()->isAdmin() ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                <label for="report-certificate-type" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Tipo</label>
                <select id="report-certificate-type" name="certificate_type_id"
                        class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                    <option value="">Todos los tipos</option>
                    @foreach($types as $tp)
                        <option value="{{ $tp->id }}" {{ $typeId == $tp->id ? 'selected' : '' }}>{{ $tp->name }}</option>
                    @endforeach
                </select>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="lg:col-span-2">
                    <label for="report-unit" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Carrera / Unidad</label>
                    <select id="report-unit" name="unit_id"
                            class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                        <option value="">Todas las Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ ($unitId ?? '') == $u->id ? 'selected' : '' }}>[{{ $u->code }}] {{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="lg:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 py-2 px-3.5 bg-action hover:bg-action-hover text-white text-xs font-semibold rounded-xl shadow-2xs transition-colors cursor-pointer">
                    <x-icon name="filter" class="size-3.5" />
                    <span>Generar</span>
                </button>
                <a href="{{ route('reports.index') }}" title="Restablecer filtros"
                   class="inline-flex items-center justify-center p-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 transition-colors">
                    <x-icon name="rotate-ccw" class="size-4" />
                </a>
            </div>

        </form>
    </div>

    <!-- Summary Metrics -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <!-- Total -->
        <div class="ft-panel bg-white p-5 rounded-2xl border border-slate-200/90 border-t-[3px] border-t-brand shadow-2xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Total en Periodo</span>
                <span class="text-3xl font-extrabold text-brand tracking-tight mt-1 block">{{ number_format($total) }}</span>
                <span class="text-[11px] text-slate-500 mt-1 block">Certificados emitidos</span>
            </div>
            <div class="size-11 rounded-2xl bg-brand-soft text-brand flex items-center justify-center shrink-0">
                <x-icon name="award" class="size-5" />
            </div>
        </div>

        <!-- Vigentes -->
        <div class="ft-panel bg-white p-5 rounded-2xl border border-slate-200/90 border-t-[3px] border-t-emerald-500 shadow-2xs flex items-center justify-between">
            <div>
                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    <span class="size-2 rounded-full bg-emerald-500"></span>Vigentes
                </span>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ number_format($totalVigentes) }}</span>
                    <span class="text-xs font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded-md">{{ $pctVigentes }}%</span>
                </div>
                <span class="text-[11px] text-slate-500 mt-1 block">Validez activa verificable</span>
            </div>
            <div class="size-11 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <x-icon name="check-circle-2" class="size-5" />
            </div>
        </div>

        <!-- Expirados -->
        <div class="ft-panel bg-white p-5 rounded-2xl border border-slate-200/90 border-t-[3px] border-t-amber-500 shadow-2xs flex items-center justify-between">
            <div>
                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    <span class="size-2 rounded-full bg-amber-500"></span>Expirados
                </span>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ number_format($totalExpirados) }}</span>
                    <span class="text-xs font-bold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded-md">{{ $pctExpirados }}%</span>
                </div>
                <span class="text-[11px] text-slate-500 mt-1 block">Plazo de vigencia concluido</span>
            </div>
            <div class="size-11 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <x-icon name="clock" class="size-5" />
            </div>
        </div>

        <!-- Revocados -->
        <div class="ft-panel bg-white p-5 rounded-2xl border border-slate-200/90 border-t-[3px] border-t-action shadow-2xs flex items-center justify-between">
            <div>
                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    <span class="size-2 rounded-full bg-red-500"></span>Revocados
                </span>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ number_format($totalRevocados) }}</span>
                    <span class="text-xs font-bold text-red-700 bg-red-50 px-1.5 py-0.5 rounded-md">{{ $pctRevocados }}%</span>
                </div>
                <span class="text-[11px] text-slate-500 mt-1 block">Anulados administrativamente</span>
            </div>
            <div class="size-11 rounded-2xl bg-red-50 text-action flex items-center justify-center shrink-0">
                <x-icon name="shield-alert" class="size-5" />
            </div>
        </div>
    </div>

    <!-- Proportional Distribution Bar -->
    @if($total > 0)
        <div class="ft-panel bg-white px-5 py-3.5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                <span class="font-bold uppercase tracking-wider text-slate-500">Distribución de Estado en el Periodo</span>
                <div class="flex items-center gap-4 text-slate-600 font-medium">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-emerald-500"></span>Vigentes ({{ $pctVigentes }}%)</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-amber-500"></span>Expirados ({{ $pctExpirados }}%)</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-red-500"></span>Revocados ({{ $pctRevocados }}%)</span>
                </div>
            </div>
            <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden flex">
                @if($pctVigentes > 0)
                    <div style="width: {{ $pctVigentes }}%" class="bg-emerald-500 h-full transition-all duration-300" title="Vigentes: {{ $totalVigentes }}"></div>
                @endif
                @if($pctExpirados > 0)
                    <div style="width: {{ $pctExpirados }}%" class="bg-amber-400 h-full transition-all duration-300" title="Expirados: {{ $totalExpirados }}"></div>
                @endif
                @if($pctRevocados > 0)
                    <div style="width: {{ $pctRevocados }}%" class="bg-red-500 h-full transition-all duration-300" title="Revocados: {{ $totalRevocados }}"></div>
                @endif
            </div>
        </div>
    @endif

    <!-- Report Table -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div class="flex items-center gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-brand">Detalle de Registros</h2>
                <span class="px-2 py-0.5 rounded-full bg-brand-soft text-brand text-[11px] font-bold">
                    {{ $certificates->count() }} {{ $certificates->count() === 1 ? 'registro' : 'registros' }}
                </span>
            </div>
            <span class="text-[11px] text-slate-400 hidden sm:inline">Generado el {{ now()->format('d/m/Y H:i') }}</span>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''" tabindex="0" role="region" aria-label="Tabla de certificados del reporte">
            <table id="report-data-table" class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] font-bold tracking-wider border-b border-slate-200/70">
                    <tr>
                        <th class="px-4 py-3 whitespace-nowrap">Código</th>
                        <th class="px-4 py-3">Beneficiario</th>
                        <th class="px-4 py-3 whitespace-nowrap">Documento / CI</th>
                        <th class="px-4 py-3">Actividad Académica</th>
                        <th class="px-4 py-3 whitespace-nowrap">Tipo</th>
                        <th class="px-4 py-3 whitespace-nowrap">Emisión</th>
                        <th class="px-4 py-3 whitespace-nowrap">Vencimiento</th>
                        <th class="px-4 py-3 whitespace-nowrap">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($certificates as $cert)
                        <tr class="hover:bg-accent/[0.07] transition-colors">
                            <td class="px-4 py-3 font-mono font-bold text-brand whitespace-nowrap">
                                {{ $cert->certificate_code }}
                            </td>
                            <td class="px-4 py-3 font-semibold text-slate-900">
                                {{ $cert->beneficiary->full_name }}
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-600 whitespace-nowrap">
                                {{ $cert->beneficiary->formatted_document }}
                            </td>
                            <td class="px-4 py-3 text-slate-700 max-w-xs truncate" title="{{ $cert->activity->name }}">
                                {{ $cert->activity->name }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                {{ $cert->certificateType->name }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                {{ $cert->issue_date->format('d/m/Y') }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                @if($cert->isPermanent())
                                    <span class="inline-flex items-center gap-1 text-slate-500">
                                        <x-icon name="infinity" class="size-3.5" /> Permanente
                                    </span>
                                @else
                                    {{ $cert->expiration_date?->format('d/m/Y') ?? '---' }}
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($cert->isRevoked())
                                    <span class="inline-flex items-center gap-1 rounded-full bg-red-50 border border-red-200 px-2.5 py-0.5 text-[10px] font-bold text-red-700">
                                        <span class="size-1.5 rounded-full bg-red-500"></span>REVOCADO
                                    </span>
                                @elseif($cert->isExpired())
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[10px] font-bold text-amber-700">
                                        <span class="size-1.5 rounded-full bg-amber-500"></span>EXPIRADO
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>VIGENTE
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center">
                                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2.5">
                                    <x-icon name="file-search" class="size-5" />
                                </div>
                                <p class="text-xs font-bold text-slate-700">Sin registros en este rango</p>
                                <p class="text-[11px] text-slate-400 mt-0.5">Ajuste las fechas o los filtros superiores para generar el consolidado.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    function exportReportTableCSV() {
        const table = document.getElementById('report-data-table');
        if (!table) return;

        const rows = Array.from(table.querySelectorAll('tr'));
        const csvLines = rows.map(row => {
            const cols = Array.from(row.querySelectorAll('th, td'));
            return cols.map(col => {
                const text = col.innerText.replace(/\s+/g, ' ').trim().replace(/"/g, '""');
                return `"${text}"`;
            }).join(';');
        });

        const csvContent = '\uFEFF' + csvLines.join('\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `reporte-certificados-{{ $startDate }}-a-{{ $endDate }}.csv`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }
</script>
@endsection