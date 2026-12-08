@extends('layouts.app')

@section('page-title', 'Catálogo de Plantillas Institucionales')
@section('page-subtitle', 'Organiza los diseños institucionales y personaliza cada certificado en el editor visual')

@section('content')
<div class="space-y-6" x-data="{ duplicateModalOpen: false, targetTemplateId: null, targetTemplateName: '', newTemplateName: '', viewMode: localStorage.getItem('templateCatalogView') || 'cards', filterTimer: null, submitFilters() { clearTimeout(this.filterTimer); this.filterTimer = setTimeout(() => this.$refs.filters.submit(), 250); }, setView(mode) { this.viewMode = mode; localStorage.setItem('templateCatalogView', mode); } }" @keydown.escape.window="duplicateModalOpen = false">
    <section class="ft-hero relative overflow-hidden flex flex-col sm:flex-row sm:items-center justify-between gap-5 rounded-3xl p-5 sm:p-6 text-white">
        <div class="min-w-0">
            <p class="ft-eyebrow text-accent">Biblioteca de diseño</p>
            <h2 class="mt-2 text-xl font-bold text-white">Un diseño para cada logro académico.</h2>
            <p class="mt-2 max-w-2xl text-sm text-white/80">Abre una plantilla para trabajar sus textos, identidad y composición. Duplica un diseño cuando necesites una variante.</p>
        </div>
        @if(auth()->user()->canManageTemplates())
        <a href="{{ route('templates.create') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-medium text-white backdrop-blur-xs transition-all hover:bg-white/20">
            <span aria-hidden="true"><x-icon name="plus" class="size-4 align-middle text-white/80" /></span> Nueva plantilla
        </a>
        @endif
    </section>

    <section class="ft-panel bg-white p-5 border border-border" aria-label="Buscar y filtrar plantillas">
        <form x-ref="filters" method="GET" action="{{ route('templates.index') }}" class="ft-form-filter grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 items-end gap-4">
            <div>
                <label for="template-search" class="block mb-2 text-xs font-semibold text-ink">Buscar plantilla</label>
                <input id="template-search" type="search" name="search" value="{{ request('search') }}" placeholder="Nombre o descripción" @input="submitFilters()" class="w-full min-w-0 px-3 py-2 text-sm border border-border rounded-xl focus:ring-2 focus:ring-brand/15">
            </div>
            <div>
                <label for="template-category" class="block mb-2 text-xs font-semibold text-ink">Categoría</label>
                <select id="template-category" name="category" @change="submitFilters()" class="w-full px-3 py-2 text-sm border border-border rounded-xl focus:ring-2 focus:ring-brand/15">
                    <option value="">Todas las categorías</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ ucfirst($cat) }}</option>
                    @endforeach
                </select>
            </div>
            @if(auth()->user()->isAdmin())
                <div>
                    <label for="template-unit" class="block mb-2 text-xs font-semibold text-ink">Carrera / Unidad</label>
                    <select id="template-unit" name="unit_id" @change="submitFilters()" class="w-full px-3 py-2 text-sm border border-border rounded-xl focus:ring-2 focus:ring-brand/15">
                        <option value="">Todas las Unidades</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>[{{ $u->code }}] {{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <label for="template-sort" class="text-xs font-semibold text-ink">Ordenar</label>
                <select id="template-sort" name="sort" @change="submitFilters()" class="min-h-11 px-3 py-2 text-sm border border-border rounded-xl">
                    <option value="updated" @selected($sort === 'updated')>Última edición</option><option value="name_asc" @selected($sort === 'name_asc')>Nombre A-Z</option><option value="name_desc" @selected($sort === 'name_desc')>Nombre Z-A</option>
                </select>
                @if(request()->hasAny(['search', 'category', 'unit_id']))
                    <a href="{{ route('templates.index') }}" class="inline-flex min-h-11 items-center text-xs font-semibold text-muted hover:text-action">Limpiar</a>
                @endif
            </div>
        </form>
    </section>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-semibold text-brand">{{ $templates->total() }} {{ $templates->total() === 1 ? 'plantilla disponible' : 'plantillas disponibles' }}</p>
        <div class="flex items-center gap-1 rounded-xl border border-border bg-white p-1" role="group" aria-label="Presentación de plantillas">
            <button type="button" @click="setView('cards')" :aria-pressed="viewMode === 'cards'" class="rounded-lg px-3 py-1.5 text-xs font-semibold cursor-pointer transition-colors" :class="viewMode === 'cards' ? 'bg-brand text-white' : 'text-muted hover:text-brand'">Tarjetas</button>
            <button type="button" @click="setView('list')" :aria-pressed="viewMode === 'list'" class="rounded-lg px-3 py-1.5 text-xs font-semibold cursor-pointer transition-colors" :class="viewMode === 'list' ? 'bg-brand text-white' : 'text-muted'">Lista</button>
        </div>
    </div>

    <!-- VISTA TARJETAS -->
    <div x-show="viewMode === 'cards'" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
        @forelse($templates as $tpl)
            @php
                $canManageTemplate = auth()->user()->canManageTemplates() && (auth()->user()->isAdmin() || ($tpl->organizational_unit_id !== null && auth()->user()->canAccessOrganizationalUnit($tpl->organizational_unit_id)));
                $canDuplicateTemplate = $tpl->canBeDuplicatedBy(auth()->user());
                $canUseDesigner = $canManageTemplate || (auth()->user()->isOperator() && $tpl->organizational_unit_id !== null && (int) $tpl->organizational_unit_id === (int) auth()->user()->organizational_unit_id);
                $templateUrl = route($canUseDesigner ? 'templates.designer' : 'templates.preview', $tpl);
            @endphp
            <article class="group ft-panel bg-white rounded-2xl border border-slate-200/90 border-t-[3px] border-t-brand/80 overflow-hidden flex flex-col shadow-xs transition-all duration-200 hover:-translate-y-1 hover:border-accent hover:border-t-accent hover:ring-2 hover:ring-accent/30 hover:bg-gradient-to-b hover:from-accent/[0.07] hover:to-white hover:shadow-lg focus-within:border-accent focus-within:border-t-accent focus-within:ring-2 focus-within:ring-accent/30">
                <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="ft-template-preview relative flex min-h-64 items-center justify-center p-6 bg-surface-muted group-hover:bg-accent/[0.06] transition-colors duration-200 focus-visible:outline-offset-[-4px]" data-orientation="{{ $tpl->orientation }}" aria-label="{{ $canUseDesigner ? 'Abrir diseñador de' : 'Previsualizar' }} {{ $tpl->name }}">
                    @include('templates.thumbnail', ['tpl' => $tpl])
                </a>
                <div class="p-5 flex flex-1 flex-col gap-4">
                    <div class="min-w-0">
                        <h3 class="text-base font-bold text-brand break-words">
                            <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="group-hover:text-action transition-colors duration-200">{{ $tpl->name }}</a>
                        </h3>
                    </div>
                    <div class="mt-auto grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-11 items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-brand text-white text-xs font-semibold transition-all duration-200 group-hover:bg-accent group-hover:text-brand-deep">
                            {{ $canUseDesigner ? 'Abrir diseñador' : 'Ver PDF' }} <span aria-hidden="true" class="transition-transform duration-200 group-hover:translate-x-0.5">↗</span>
                        </a>
                        @if($canDuplicateTemplate)
                            <button type="button" @click="targetTemplateId = {{ $tpl->id }}; targetTemplateName = @js($tpl->name); newTemplateName = 'Copia de ' + targetTemplateName; duplicateModalOpen = true; $nextTick(() => $refs.duplicateName.focus());" class="min-h-11 px-3 py-2.5 rounded-xl border border-border bg-white hover:bg-surface-muted group-hover:border-accent/40 text-brand text-xs font-semibold transition-colors cursor-pointer">
                                Duplicar plantilla
                            </button>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="col-span-full ft-panel bg-white p-8 sm:p-12 text-center border border-border">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-soft text-brand text-2xl" aria-hidden="true">▧</div>
                <h3 class="text-lg font-bold text-brand">No encontramos plantillas</h3>
                <p class="mt-2 text-sm text-muted">Prueba con otros filtros o crea un diseño para comenzar.</p>
                <a href="{{ route('templates.create') }}" class="mt-5 inline-flex min-h-11 items-center px-5 py-3 rounded-xl bg-action hover:bg-action-hover text-white text-sm font-semibold">Crear plantilla</a>
            </div>
        @endforelse
    </div>

    <!-- VISTA LISTA COMPACTA (TABLA) -->
    <div x-show="viewMode === 'list'" x-cloak class="ft-panel bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full table-fixed text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                    <tr>
                        <th class="px-4 py-3 w-20">Vista</th>
                        <th class="px-4 py-3">Plantilla</th>
                        <th class="px-4 py-3 w-36">Alcance</th>
                        <th class="px-4 py-3 w-28">Estado</th>
                        <th class="px-4 py-3 w-64 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($templates as $tpl)
                        @php
                            $templateHasScoreFields = preg_match('/certificado\.(?:puntaje|calificacion|mencion)\s*\}\}/', json_encode($tpl->configuration ?? [])) === 1;
                            $canManageTemplate = auth()->user()->canManageTemplates() && (auth()->user()->isAdmin() || ($tpl->organizational_unit_id !== null && auth()->user()->canAccessOrganizationalUnit($tpl->organizational_unit_id)));
                            $canDuplicateTemplate = $tpl->canBeDuplicatedBy(auth()->user());
                            $canUseDesigner = $canManageTemplate || (auth()->user()->isOperator() && $tpl->organizational_unit_id !== null && (int) $tpl->organizational_unit_id === (int) auth()->user()->organizational_unit_id);
                            $templateUrl = route($canUseDesigner ? 'templates.designer' : 'templates.preview', $tpl);
                        @endphp
                        <tr class="group hover:bg-accent/[0.06] transition-colors">
                            <!-- Miniatura centrada -->
                            <td class="px-4 py-2">
                                <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="ft-template-preview flex items-center justify-center w-14 h-11 mx-auto rounded-lg overflow-hidden border border-slate-200/80 bg-surface-muted p-1" data-orientation="{{ $tpl->orientation }}">
                                    @include('templates.thumbnail', ['tpl' => $tpl])
                                </a>
                            </td>

                            <!-- Título + descripción en 1 línea -->
                            <td class="px-4 py-2.5 min-w-0">
                                <div class="flex items-center gap-2 min-w-0">
                                    <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="font-bold text-brand group-hover:text-action transition-colors truncate">
                                        {{ $tpl->name }}
                                    </a>
                                    @if($tpl->is_default)
                                        <span class="shrink-0 px-1.5 py-0.5 rounded text-[9px] font-bold bg-accent/25 text-brand-deep border border-accent/40">BASE</span>
                                    @endif
                                    @if($templateHasScoreFields)
                                        <span class="shrink-0 px-1.5 py-0.5 rounded text-[9px] font-bold bg-brand-soft text-brand">NOTA</span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                    {{ $tpl->description ?: 'Diseño institucional listo para personalizar en el editor visual.' }}
                                </p>
                            </td>

                            <!-- Alcance y versión -->
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    @if($tpl->organizationalUnit)
                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-brand-soft text-brand">
                                            {{ $tpl->organizationalUnit->code }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200/80">
                                            GLOBAL
                                        </span>
                                    @endif
                                    <span class="text-[11px] font-mono text-slate-400">v{{ $tpl->current_version }}.0</span>
                                </div>
                            </td>

                            <!-- Estado -->
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                @if($tpl->is_active)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span> ACTIVA
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                        INACTIVA
                                    </span>
                                @endif
                            </td>

                            <!-- Acciones perfectamente alineadas -->
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif
                                       class="inline-flex items-center justify-center w-24 py-1.5 rounded-lg bg-brand group-hover:bg-accent text-white group-hover:text-brand-deep text-[11px] font-semibold transition-colors">
                                        {{ $canUseDesigner ? 'Diseñador ↗' : 'Ver PDF ↗' }}
                                    </a>

                                    <div class="inline-flex items-center justify-start w-28 gap-0.5 border-l border-slate-200/80 pl-2">
                                        @if($canDuplicateTemplate)
                                            <button type="button"
                                                    @click="targetTemplateId = {{ $tpl->id }}; targetTemplateName = @js($tpl->name); newTemplateName = 'Copia de ' + targetTemplateName; duplicateModalOpen = true; $nextTick(() => $refs.duplicateName.focus());"
                                                    class="p-1.5 rounded-lg text-slate-500 hover:text-brand hover:bg-accent/20 transition-colors cursor-pointer"
                                                    title="Duplicar plantilla">
                                                <x-icon name="copy" class="size-4" />
                                            </button>
                                        @endif

                                        @if($canManageTemplate)
                                            <form method="POST" action="{{ route('templates.toggle-status', $tpl) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="p-1.5 rounded-lg text-slate-500 hover:text-brand hover:bg-accent/20 transition-colors cursor-pointer"
                                                        title="{{ $tpl->is_active ? 'Desactivar plantilla' : 'Activar plantilla' }}">
                                                    <x-icon name="{{ $tpl->is_active ? 'eye-off' : 'eye' }}" class="size-4" />
                                                </button>
                                            </form>

                                            @if(auth()->user()->isAdmin() && !$tpl->is_default)
                                                <form method="POST" action="{{ route('templates.set-default', $tpl) }}" class="inline">
                                                    @csrf
                                                    <button type="submit"
                                                            class="p-1.5 rounded-lg text-slate-500 hover:text-amber-600 hover:bg-amber-50 transition-colors cursor-pointer"
                                                            title="Hacer plantilla predeterminada">
                                                        <x-icon name="star" class="size-4" />
                                                    </button>
                                                </form>
                                            @endif

                                            @if($tpl->certificates_count == 0)
                                                <form method="POST" action="{{ route('templates.destroy', $tpl) }}" onsubmit="return confirm('¿Seguro que desea eliminar esta plantilla?');" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="p-1.5 rounded-lg text-slate-500 hover:text-action hover:bg-red-50 transition-colors cursor-pointer"
                                                            title="Eliminar plantilla">
                                                        <x-icon name="trash-2" class="size-4" />
                                                    </button>
                                                </form>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-slate-400">
                                No encontramos plantillas con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $templates->links() }}</div>

    <div x-show="duplicateModalOpen" x-cloak x-transition.opacity class="fixed inset-0 z-50 p-4 flex items-center justify-center bg-brand-deep/70 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="duplicate-title" style="display: none;" @click.self="duplicateModalOpen = false">
        <div class="ft-panel w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto bg-white border border-border p-6" @click.away="duplicateModalOpen = false">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="ft-eyebrow">Nueva variante</p>
                    <h3 id="duplicate-title" class="mt-2 text-xl font-bold text-brand">Duplicar plantilla</h3>
                </div>
                <button type="button" @click="duplicateModalOpen = false" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl text-muted hover:bg-surface-muted" aria-label="Cerrar ventana"><x-icon name="x" class="size-4 align-middle" /></button>
            </div>
            <form method="POST" target="_blank" rel="noopener noreferrer" :action="'/plantillas/' + targetTemplateId + '/duplicar'" class="mt-5 space-y-5">
                @csrf
                <p class="text-sm text-muted">Crearás una copia independiente de <strong class="text-ink" x-text="targetTemplateName"></strong>.</p>
                <div>
                    <label for="duplicate-name" class="block mb-2 text-xs font-semibold text-ink">Nombre de la nueva plantilla</label>
                    <input id="duplicate-name" x-ref="duplicateName" type="text" name="name" x-model="newTemplateName" required class="w-full px-3 py-2.5 border border-border rounded-xl focus:ring-2 focus:ring-brand/15">
                </div>
                <div class="flex flex-wrap justify-end gap-3 border-t border-border pt-4">
                    <button type="button" @click="duplicateModalOpen = false" class="min-h-11 px-4 py-2.5 text-sm font-semibold text-muted rounded-xl hover:bg-surface-muted">Cancelar</button>
                    <button type="submit" class="min-h-11 px-5 py-2.5 rounded-xl bg-action hover:bg-action-hover text-white text-sm font-semibold">Crear copia</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection