@extends('layouts.app')

@section('page-title', 'Padrón de Beneficiarios')

@section('content')
<div class="space-y-6">

    <!-- Actions & Search Bar -->
    <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-5 rounded-2xl shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('beneficiaries.index') }}" class="ft-form-filter w-full min-w-0 sm:flex-1 sm:min-w-64 max-w-lg flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-0">
                <input
            type="text"
            name="search"
            value="{{ request('search') }}"
            placeholder="Buscar por nombres, CI o correo..."
            autocomplete="off"
            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand"
        >
        <span class="absolute left-3 top-2.5 text-slate-400 text-xs">
            <x-icon name="search" class="size-4 align-middle" />
        </span>
    </div>

    @if(auth()->user()->isAdmin())
        <div class="w-48">
            <select name="unit_id" onchange="this.form.submit()" class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand">
                <option value="">Todas las unidades</option>
                @foreach($units as $u)
                    <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>
                        [{{ $u->code }}] {{ $u->name }}
                    </option>
                @endforeach
            </select>
        </div>
    @endif

    <button type="submit" class="px-3 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl transition-colors">
        Buscar
    </button>

    @if(request()->hasAny(['search', 'unit_id']))
        <a href="{{ route('beneficiaries.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-xl transition-colors">
            Limpiar
        </a>
    @endif
</form>


        <div class="flex w-full flex-col sm:w-auto sm:flex-row sm:flex-wrap sm:items-center gap-2">
            <a href="{{ route('beneficiaries.import') }}"
               class="px-4 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                <x-icon name="upload" class="w-4 h-4 text-indigo-200" />
                <span>Importación Masiva (Excel/CSV)</span>
            </a>

            <a href="{{ route('beneficiaries.create') }}"
               class="px-4 py-2 bg-action hover:bg-action-hover text-white text-xs font-semibold rounded-xl shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                <span>+ Registrar Beneficiario</span>
            </a>
        </div>
    </div>

    <!-- Beneficiaries Table -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3">Documento</th>
                        <th class="px-5 py-3">Nombre Completo</th>
                        <th class="px-5 py-3">Título / Grado</th>
                        <th class="px-5 py-3">Contacto</th>
                        <th class="px-5 py-3">Unidad / Institución</th>
                        <th class="px-5 py-3 text-center">Certificados</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($beneficiaries as $ben)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3 font-mono font-semibold text-slate-800">
                                {{ $ben->formatted_document }}
                            </td>
                            <td class="px-5 py-3">
                                <a href="{{ route('beneficiaries.show', $ben) }}" class="font-bold text-brand-hover hover:underline">
                                    {{ $ben->full_name }}
                                </a>
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                {{ $ben->academic_title ?? '-' }}
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                <div>{{ $ben->email ?? '-' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $ben->phone }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                @if(auth()->user()->isUnitScoped())
                                    @if($organizationalUnit)
                                        <span class="text-slate-600 text-xs">[{{ $organizationalUnit->code }}] {{ $organizationalUnit->name }}</span>
                                    @else
                                        <span>-</span>
                                    @endif
                                @else
                                    @php
                                        $associatedUnits = collect([$ben->primaryOrganizationalUnit])
                                            ->merge($ben->registrationNumbers->pluck('organizationalUnit'))
                                            ->filter()
                                            ->unique('id')
                                            ->values();
                                    @endphp
                                    @if($associatedUnits->isNotEmpty())
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($associatedUnits as $associatedUnit)
                                                <span class="text-slate-600 text-xs">[{{ $associatedUnit->code }}]</span>
                                            @endforeach
                                        </div>

                                    @else
                                        <span>{{ $ben->institution_or_department ?? 'Sin carrera base' }}</span>
                                        <div class="text-xs text-amber-700">Carrera pendiente de identificación</div>
                                    @endif
                                @endif
                            </td>
                            <td class="px-5 py-3 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold bg-brand/10 text-brand border border-brand/20">
                                    {{ $ben->certificates_count }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('beneficiaries.show', $ben) }}" class="p-1.5 text-slate-500 hover:text-blue-700 hover:bg-slate-100 rounded inline-block" title="Ver Historial y Perfil">
                                    <x-icon name="eye" class="size-4 align-middle" />
                                </a>
                                @if(auth()->user()->isSuperAdmin())
                                <a href="{{ route('beneficiaries.edit', $ben) }}" class="p-1.5 text-slate-500 hover:text-amber-700 hover:bg-slate-100 rounded inline-block" title="Editar">
                                    <x-icon name="pencil" class="size-4 align-middle" />
                                </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-slate-400">
                                No se encontraron beneficiarios registrados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($beneficiaries->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $beneficiaries->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
