@extends('layouts.app')

@section('page-title', 'Auditoría del Sistema')
@section('page-subtitle', 'Trazabilidad y registro cronológico de operaciones administrativas')

@section('content')
<div class="space-y-6">

    <!-- Filters -->
    <div class="ft-panel bg-white rounded-2xl p-5 shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('audit.index') }}" class="ft-form-filter grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label for="audit-action" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Acción</label>
                <select id="audit-action" name="action" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg">
                    <option value="">Todas las Acciones</option>
                    @foreach($actions as $action)
                        <option value="{{ $action['value'] }}" {{ request('action') === $action['value'] ? 'selected' : '' }}>{{ $action['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="audit-user" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Usuario</label>
                <select id="audit-user" name="user_id" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg">
                    <option value="">Todos los Usuarios</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="audit-date" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Fecha</label>
                <input id="audit-date" type="date" name="date" value="{{ request('date') }}" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg">
            </div>

            <div>
                <label for="audit-search" class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Buscar</label>
                <input id="audit-search" type="search" name="search" value="{{ $search }}" placeholder="Descripción, CERT-... o usuario" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-lg">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-4 bg-brand text-white text-xs font-semibold rounded-lg hover:bg-brand-deep">
                    Filtrar
                </button>
                @if($hasActiveFilters)
                    <a href="{{ route('audit.index') }}" class="py-2 px-3 border border-slate-300 text-slate-700 text-xs font-semibold rounded-lg hover:bg-slate-50">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Audit Table -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''" tabindex="0" role="region" aria-label="Tabla de auditoría">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3">Fecha y Hora</th>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Acción</th>
                        <th class="px-5 py-3">Descripción</th>
                        <th class="px-5 py-3">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($logs as $log)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-5 py-3 font-mono text-slate-500">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-3 font-semibold text-slate-900">{{ $log->user->name ?? 'Sistema' }}</td>
                            <td class="px-5 py-3">
                                @php($presentation = \App\Models\AuditLog::actionPresentation($log->action))
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $presentation['badge_class'] }}">
                                    {{ $presentation['label'] }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-slate-700 max-w-xl whitespace-normal break-words">{{ $log->description ?? '-' }}</td>
                            <td class="px-5 py-3 font-mono text-slate-400">{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-slate-400">
                                No se encontraron registros de auditoría.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-col gap-3 border-t border-slate-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-slate-500">
                Mostrando {{ $logs->firstItem() ?? 0 }} a {{ $logs->lastItem() ?? 0 }} de {{ $logs->total() }} registros
            </p>
            @if($logs->hasPages())
                {{ $logs->links() }}
            @endif
        </div>
    </div>

</div>
@endsection
