@extends('layouts.app')

@section('page-title', 'Actividades Académicas')
@section('page-subtitle', 'Catálogo de cursos, talleres, congresos y eventos institucionales')

@section('content')
<div class="space-y-6">

    <!-- Banner Institucional -->
    <section class="ft-hero relative overflow-hidden flex flex-wrap items-center justify-between gap-4 rounded-3xl p-6 text-white">
        <div>
            <p class="ft-eyebrow text-accent mb-2">Gestión Académica</p>
            <h2 class="text-xl font-bold text-white">Catálogo de Actividades Académicas</h2>
            <p class="mt-1 text-sm text-white/80">Organiza cursos, talleres, seminarios y congresos con respaldo oficial de certificación</p>
        </div>

        <a href="{{ route('activities.create') }}"
           class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-medium text-white backdrop-blur-xs transition-all hover:bg-white/20">
            <x-icon name="plus" class="w-4 h-4 text-white/80" />
            <span>Nueva Actividad</span>
        </a>
    </section>

    <!-- Filtros de Búsqueda -->
    <div class="bg-white p-4 rounded-2xl shadow-xs border border-slate-200/80">
        <form method="GET" action="{{ route('activities.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
            <div class="relative lg:col-span-4">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Buscar por nombre o lugar..."
                       aria-label="Buscar por nombre o lugar..."
                       class="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                <span class="absolute left-3 top-2.5 text-slate-400 text-xs">
                    <x-icon name="search" class="size-4 align-middle" />
                </span>
            </div>

            <div class="lg:col-span-2">
                <select name="activity_type" aria-label="Tipo de actividad" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                    <option value="">Todos los Tipos</option>
                    <option value="Curso" {{ request('activity_type') === 'Curso' ? 'selected' : '' }}>Curso</option>
                    <option value="Taller" {{ request('activity_type') === 'Taller' ? 'selected' : '' }}>Taller</option>
                    <option value="Seminario" {{ request('activity_type') === 'Seminario' ? 'selected' : '' }}>Seminario</option>
                    <option value="Congreso" {{ request('activity_type') === 'Congreso' ? 'selected' : '' }}>Congreso</option>
                    <option value="Capacitación" {{ request('activity_type') === 'Capacitación' ? 'selected' : '' }}>Capacitación</option>
                </select>
            </div>

            <div class="lg:col-span-2">
                <select name="status" aria-label="Estado" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                    <option value="">Todos los Estados</option>
                    <option value="activa" {{ request('status') === 'activa' ? 'selected' : '' }}>Activas</option>
                    <option value="finalizada" {{ request('status') === 'finalizada' ? 'selected' : '' }}>Finalizadas</option>
                    <option value="cancelada" {{ request('status') === 'cancelada' ? 'selected' : '' }}>Canceladas</option>
                </select>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="lg:col-span-3">
                    <select name="unit_id" aria-label="Carrera / Unidad" class="w-full py-2 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-brand/20">
                        <option value="">Todas las Carreras / Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>
                                [{{ $u->code }}] {{ $u->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="{{ auth()->user()->isAdmin() ? 'lg:col-span-1' : 'lg:col-span-4' }} flex items-center justify-end gap-2">
                <button type="submit" class="w-full lg:w-auto px-4 py-2 bg-brand hover:bg-brand-deep text-white text-xs font-semibold rounded-xl transition-all cursor-pointer">
                    Filtrar
                </button>
                @if(request()->hasAny(['search', 'activity_type', 'status', 'unit_id']))
                    <a href="{{ route('activities.index') }}" class="text-xs text-slate-400 hover:text-slate-600 px-1.5 py-2" title="Limpiar filtros">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Grid de Actividades -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($activities as $act)
            <article class="group relative ft-panel bg-white rounded-2xl border border-slate-200/90 border-t-[3px] border-t-brand/80 p-6 shadow-xs transition-all duration-200 flex flex-col justify-between hover:-translate-y-1 hover:border-accent hover:border-t-accent hover:ring-2 hover:ring-accent/30 hover:bg-gradient-to-b hover:from-accent/[0.07] hover:to-white hover:shadow-lg focus-within:border-accent focus-within:border-t-accent focus-within:ring-2 focus-within:ring-accent/30">
                <div>
                    <!-- Cabecera: Tipo • Unidad + Estado -->
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider min-w-0 truncate">
                            <span class="text-action">{{ $act->activity_type }}</span>
                            @if($act->organizationalUnit)
                                <span class="text-slate-300">•</span>
                                <span class="text-slate-500 font-mono truncate">{{ $act->organizationalUnit->code }}</span>
                            @endif
                        </div>

                        @if($act->status === 'activa')
                            <span class="shrink-0 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                ACTIVA
                            </span>
                        @elseif($act->status === 'finalizada')
                            <span class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                FINALIZADA
                            </span>
                        @else
                            <span class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-50 text-red-700 border border-red-200">
                                CANCELADA
                            </span>
                        @endif
                    </div>

                    <!-- Zona Título + Descripción con altura mínima uniforme -->
                    <div class="min-h-[4.75rem]">
                        <h4 class="text-[17px] font-bold text-brand leading-snug line-clamp-2">
                            <a href="{{ route('activities.show', $act) }}" class="after:absolute after:inset-0 group-hover:text-action focus:outline-none transition-colors duration-200">
                                {{ $act->name }}
                            </a>
                        </h4>

                        @if(filled($act->description))
                            <p class="text-xs text-slate-500 mt-1.5 line-clamp-2 leading-relaxed">
                                {{ $act->description }}
                            </p>
                        @endif
                    </div>

                    <!-- Bloque encapsulado de Metadatos -->
                    <div class="mt-4 rounded-xl bg-slate-50/90 border border-slate-100 p-3.5 space-y-2 text-xs text-slate-600 group-hover:bg-white/90 group-hover:border-accent/25 transition-colors duration-200">
                        <div class="flex items-center gap-2.5">
                            <x-icon name="calendar-days" class="size-4 text-brand/60 shrink-0" />
                            <span class="truncate">{{ $act->formatted_date_range }}</span>
                        </div>

                        <div class="flex items-center gap-2.5">
                            <x-icon name="clock-3" class="size-4 text-brand/60 shrink-0" />
                            <span><strong class="font-semibold text-slate-800">{{ $act->academic_hours }}</strong> horas académicas</span>
                        </div>

                        @if($act->location)
                            <div class="flex items-center gap-2.5 min-w-0">
                                <x-icon name="map-pin" class="size-4 text-brand/60 shrink-0" />
                                <span class="truncate">{{ $act->location }}</span>
                            </div>
                        @endif

                        @if($act->resolution_number)
                            <div class="flex items-center gap-2.5 min-w-0 text-slate-500">
                                <x-icon name="scroll-text" class="size-4 text-brand/60 shrink-0" />
                                <span class="truncate font-mono text-[11px]">Res. {{ $act->resolution_number }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Pie con Pill de Certificados y CTA que enciende en Dorado -->
                <div class="mt-5 pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 text-xs text-slate-600">
                        <x-icon name="award" class="size-4 text-accent shrink-0" />
                        <span><strong class="font-bold text-brand">{{ $act->certificates_count }}</strong> certificados</span>
                    </span>

                    <span class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-brand shadow-2xs transition-all duration-200 group-hover:border-accent group-hover:bg-accent group-hover:text-brand-deep">
                        <span>Ver Detalle</span>
                        <span aria-hidden="true" class="transition-transform duration-200 group-hover:translate-x-0.5">&rarr;</span>
                    </span>
                </div>
            </article>
        @empty
            <div class="col-span-full ft-panel bg-white rounded-2xl p-12 text-center text-slate-400 border border-slate-200/80">
                No se encontraron actividades registradas.
            </div>
        @endforelse
    </div>

    @if($activities->hasPages())
        <div class="p-4 ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80">
            {{ $activities->links() }}
        </div>
    @endif

</div>
@endsection