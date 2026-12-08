@extends('layouts.app')

@section('page-title', 'Padrón de Beneficiarios')
@section('page-subtitle', 'Registro centralizado de participantes, docentes y profesionales certificados')

@section('content')
<div class="space-y-6">

    <!-- Banner Institucional -->
    <section class="ft-hero relative overflow-hidden flex flex-wrap items-center justify-between gap-4 rounded-3xl p-6 text-white">
        <div>
            <p class="ft-eyebrow text-accent mb-2">Base Institucional</p>
            <h2 class="text-xl font-bold text-white">Padrón General de Beneficiarios</h2>
            <p class="mt-1 text-sm text-white/80">Administra participantes, matrículas universitarias, importaciones masivas e historial de certificación</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('beneficiaries.import') }}"
               class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur-xs transition-all hover:bg-white/20">
                <x-icon name="upload" class="size-4 text-white/85" />
                <span>Importación Masiva (Excel/CSV)</span>
            </a>

            <a href="{{ route('beneficiaries.create') }}"
               class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-accent hover:bg-accent/90 px-4 py-2.5 text-xs font-bold text-brand-deep shadow-xs transition-all">
                <x-icon name="plus" class="size-4" />
                <span>Registrar Beneficiario</span>
            </a>
        </div>
    </section>

    <!-- Filtros de Búsqueda -->
    <div class="bg-white p-4 rounded-2xl shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('beneficiaries.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
            <div class="relative {{ auth()->user()->isAdmin() ? 'lg:col-span-6' : 'lg:col-span-10' }}">
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Buscar por nombres, apellidos, cédula de identidad o correo..."
                       autocomplete="off"
                       class="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                <span class="absolute left-3 top-2.5 text-slate-400 text-xs">
                    <x-icon name="search" class="size-4 align-middle" />
                </span>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="lg:col-span-4">
                    <select name="unit_id" onchange="this.form.submit()" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                        <option value="">Todas las Carreras / Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>
                                [{{ $u->code }}] {{ $u->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="lg:col-span-2 flex items-center justify-end gap-2">
                <button type="submit" class="w-full lg:w-auto px-4 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl transition-all cursor-pointer">
                    Buscar
                </button>
                @if(request()->hasAny(['search', 'unit_id']))
                    <a href="{{ route('beneficiaries.index') }}"
                       class="text-xs text-slate-400 hover:text-slate-600 px-1.5 py-2 whitespace-nowrap"
                       title="Limpiar filtros">Limpiar</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabla de Beneficiarios -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-brand uppercase tracking-wider">Listado General de Beneficiarios</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Mostrando <strong class="text-slate-800">{{ $beneficiaries->total() }}</strong> beneficiario(s) registrados
                </p>
            </div>
        </div>

        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 whitespace-nowrap">Documento</th>
                        <th class="px-5 py-3.5">Nombre Completo</th>
                        <th class="px-5 py-3.5">Título / Grado</th>
                        <th class="px-5 py-3.5">Contacto</th>
                        <th class="px-5 py-3.5">Unidad / Institución</th>
                        <th class="px-5 py-3.5 text-center whitespace-nowrap">Certificados</th>
                        <th class="px-5 py-3.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($beneficiaries as $ben)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3.5 font-mono font-semibold text-slate-800 whitespace-nowrap">
                                {{ $ben->formatted_document }}
                            </td>

                            <td class="px-5 py-3.5">
                                <a href="{{ route('beneficiaries.show', $ben) }}" class="font-bold text-brand hover:text-action hover:underline transition-colors">
                                    {{ $ben->full_name }}
                                </a>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if(filled($ben->academic_title))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200/80">
                                        {{ $ben->academic_title }}
                                    </span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-slate-600">
                                <div class="font-medium text-slate-700">{{ $ben->email ?? '-' }}</div>
                                @if($ben->phone)
                                    <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $ben->phone }}</div>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-slate-600">
                                @if(auth()->user()->isUnitScoped())
                                    @if($organizationalUnit)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-brand-soft text-brand">
                                            [{{ $organizationalUnit->code }}] {{ $organizationalUnit->name }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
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
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach($associatedUnits as $associatedUnit)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-brand-soft text-brand" title="{{ $associatedUnit->name }}">
                                                    {{ $associatedUnit->code }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="font-medium text-slate-700">{{ $ben->institution_or_department ?? 'Sin carrera base' }}</div>
                                        <div class="text-[11px] text-amber-700 mt-0.5">Carrera pendiente de identificación</div>
                                    @endif
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-center whitespace-nowrap">
                                <a href="{{ route('beneficiaries.show', $ben) }}"
                                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold transition-colors {{ $ben->certificates_count > 0 ? 'bg-brand-soft text-brand hover:bg-accent/30' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' }}">
                                    <x-icon name="award" class="size-3.5 {{ $ben->certificates_count > 0 ? 'text-accent' : 'text-slate-400' }}" />
                                    <span>{{ $ben->certificates_count }}</span>
                                </a>
                            </td>

                            <td class="px-5 py-3.5 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('beneficiaries.show', $ben) }}" class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/20 rounded-lg inline-block transition-colors" title="Ver Historial y Perfil">
                                    <x-icon name="eye" class="size-4 align-middle" />
                                </a>
                                @if(auth()->user()->isSuperAdmin())
                                    <a href="{{ route('beneficiaries.edit', $ben) }}" class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/20 rounded-lg inline-block transition-colors" title="Editar">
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