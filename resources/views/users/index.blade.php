@extends('layouts.app')

@section('page-title', 'Usuarios y Roles')
@section('page-subtitle', 'Control de acceso del personal del Vicedecanato')

@section('content')
<div class="space-y-6">

    <!-- Header Actions -->
    <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-5 rounded-2xl shadow-xs border border-slate-200/80">
        <div>
            <h3 class="text-sm font-bold text-brand">Personal Autorizado</h3>
            <p class="text-xs text-slate-500">Gestione las cuentas y privilegios de acceso</p>
        </div>

        <a href="{{ route('users.create') }}"
           class="px-4 py-2 bg-action hover:bg-action-hover text-white text-xs font-semibold rounded-xl shadow-xs transition-all flex items-center gap-1.5">
            <span>+ Crear Usuario</span>
        </a>
    </div>

    <!-- Users Table -->
    <div class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div x-data="tableOverflowHint()" class="overflow-x-auto" :style="hasPendingScroll ? 'box-shadow: inset -12px 0 12px -10px rgba(15,23,42,.32)' : ''">
            <p x-cloak x-show="hasOverflow" class="sticky left-0 z-10 mb-1 w-fit rounded-r bg-white/95 px-3 py-1 text-[11px] text-slate-500 shadow-sm">↔ Deslizar tabla</p>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Correo Electrónico</th>
                        <th class="px-5 py-3">Rol</th>
                        <th class="px-5 py-3">Carrera / Unidad</th>
                        <th class="px-5 py-3">Último Acceso</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($users as $u)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-5 py-3 font-semibold text-slate-900">
                                {{ $u->name }}
                            </td>
                            <td class="px-5 py-3 text-slate-600 font-mono">
                                {{ $u->email }}
                            </td>
                            <td class="px-5 py-3">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold {{ $u->isAdmin() ? 'bg-slate-100/80 border border-slate-200 text-slate-700' : 'bg-brand/10 text-brand' }}">
                                    {{ $u->role->display_name ?? 'Sin Rol' }}
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                @if($u->organizationalUnit)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        [{{ $u->organizationalUnit->code }}] {{ $u->organizationalUnit->name }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Global (Departamento de Computación / Central)</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-slate-500">
                                {{ $u->last_login_at ? $u->last_login_at->diffForHumans() : 'Nunca' }}
                            </td>
                            <td class="px-5 py-3">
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
                            <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('users.edit', $u) }}" class="p-1.5 text-slate-500 hover:text-brand-hover hover:bg-slate-100 rounded inline-block" title="Editar">
                                    <x-icon name="pencil" class="size-4 align-middle" />
                                </a>

                                @if($u->id !== auth()->id())
                                    <form method="POST" action="{{ route('users.toggle-status', $u) }}" class="inline-block">
                                        @csrf
                                        <button type="submit" class="p-1.5 {{ $u->is_active ? 'text-red-500 hover:bg-red-50' : 'text-emerald-600 hover:bg-emerald-50' }} rounded" title="{{ $u->is_active ? 'Desactivar' : 'Activar' }}">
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
