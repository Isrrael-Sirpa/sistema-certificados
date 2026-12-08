@extends('layouts.app')

@section('page-title', 'Usuarios y Roles')
@section('page-subtitle', 'Control de acceso del personal del Vicedecanato')

@section('content')
<div class="space-y-6">

    <!-- Header Actions -->
    <section class="ft-hero relative overflow-hidden flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 text-white">
        <div>
            <p class="ft-eyebrow text-accent mb-2">Administración de accesos</p>
            <h2 class="text-xl font-bold text-white">Personal Autorizado</h2>
            <p class="mt-1 text-sm text-white/80">Gestione las cuentas y privilegios de acceso</p>
        </div>

        <a href="{{ route('users.create') }}"
           class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-medium text-white backdrop-blur-xs transition-all hover:bg-white/20">
            <x-icon name="plus" class="size-4 text-white/80" />
            <span>Crear Usuario</span>
        </a>
    </section>

    <!-- Users Table -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Correo Electrónico</th>
                        <th class="px-5 py-3 whitespace-nowrap">Rol</th>
                        <th class="px-5 py-3">Carrera / Unidad</th>
                        <th class="px-5 py-3 whitespace-nowrap">Último Acceso</th>
                        <th class="px-5 py-3 whitespace-nowrap">Estado</th>
                        <th class="px-5 py-3 text-right whitespace-nowrap">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($users as $u)
                        <tr class="group hover:bg-accent/[0.08] transition-colors duration-150">
                            <td class="px-5 py-3.5 font-semibold text-slate-900 group-hover:text-brand transition-colors">
                                {{ $u->name }}
                            </td>
                            <td class="px-5 py-3.5 text-slate-600 font-mono whitespace-nowrap">
                                {{ $u->email }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold {{ $u->isAdmin() ? 'bg-amber-50/80 border border-amber-200/80 text-brand-deep' : 'bg-brand/10 text-brand' }}">
                                    {{ $u->role->display_name ?? 'Sin Rol' }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                @if($u->organizationalUnit)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        [{{ $u->organizationalUnit->code }}] {{ $u->organizationalUnit->name }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Global (Departamento de Computación / Central)</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-slate-500 whitespace-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->diffForHumans() : 'Nunca' }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($u->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        ACTIVO
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800">
                                        INACTIVO
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('users.edit', $u) }}"
                                   class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/15 rounded-lg inline-block transition-colors"
                                   title="Editar">
                                    <x-icon name="pencil" class="size-4 align-middle" />
                                </a>

                                @if($u->id !== auth()->id())
                                    <form method="POST" action="{{ route('users.toggle-status', $u) }}" class="inline-block">
                                        @csrf
                                        <button type="submit"
                                                class="p-1.5 text-slate-500 hover:text-brand hover:bg-accent/15 rounded-lg transition-colors cursor-pointer"
                                                title="{{ $u->is_active ? 'Desactivar' : 'Activar' }}">
                                            @if($u->is_active)
                                                <x-icon name="lock-keyhole" class="size-4 align-middle" />
                                            @else
                                                <x-icon name="unlock-keyhole" class="size-4 align-middle" />
                                            @endif
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-slate-400">
                                No hay usuarios registrados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $users->links() }}
            </div>
        @endif
    </div>

</div>
@endsection