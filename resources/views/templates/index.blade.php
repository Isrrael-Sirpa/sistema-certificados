@extends('layouts.app')

@section('page-title', 'Catálogo de Plantillas Institucionales')
@section('page-subtitle', 'Organiza los diseños institucionales y personaliza cada certificado en el editor visual')

@section('content')
<div class="space-y-6" x-data="{ duplicateModalOpen: false, targetTemplateId: null, targetTemplateName: '', newTemplateName: '', viewMode: localStorage.getItem('templateCatalogView') || 'cards', filterTimer: null, submitFilters() { clearTimeout(this.filterTimer); this.filterTimer = setTimeout(() => this.$refs.filters.submit(), 250); }, setView(mode) { this.viewMode = mode; localStorage.setItem('templateCatalogView', mode); } }" @keydown.escape.window="duplicateModalOpen = false">
    <section class="ft-panel bg-white p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-5 border border-border">
        <div class="min-w-0">
            <p class="ft-eyebrow">Biblioteca de diseño</p>
            <h2 class="mt-2 text-xl font-bold text-brand">Un diseño para cada logro académico.</h2>
            <p class="mt-2 max-w-2xl text-sm text-muted">Abre una plantilla para trabajar sus textos, identidad y composición. Duplica un diseño cuando necesites una variante.</p>
        </div>
        @if(auth()->user()->canManageTemplates())
        <a href="{{ route('templates.create') }}" class="inline-flex shrink-0 items-center justify-center gap-2 min-h-11 px-5 py-3 bg-action hover:bg-action-hover text-white text-sm font-semibold rounded-xl transition-colors">
            <span aria-hidden="true"><x-icon name="plus" class="size-4 align-middle" /></span> Nueva plantilla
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
        <div class="flex items-center gap-1 rounded-xl border border-border p-1" role="group" aria-label="Presentación de plantillas"><button type="button" @click="setView('cards')" :aria-pressed="viewMode === 'cards'" class="rounded-lg px-3 py-2 text-xs font-semibold" :class="viewMode === 'cards' ? 'bg-brand text-white' : 'text-muted'">Tarjetas</button><button type="button" @click="setView('list')" :aria-pressed="viewMode === 'list'" class="rounded-lg px-3 py-2 text-xs font-semibold" :class="viewMode === 'list' ? 'bg-brand text-white' : 'text-muted'">Lista</button></div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6" :class="viewMode === 'list' && '!grid-cols-1 !gap-3'">
        @forelse($templates as $tpl)
            @php
                $templateHasScoreFields = preg_match('/certificado\.(?:puntaje|calificacion|mencion)\s*\}\}/', json_encode($tpl->configuration ?? [])) === 1;
                $canManageTemplate = auth()->user()->canManageTemplates() && (auth()->user()->isAdmin() || ($tpl->organizational_unit_id !== null && auth()->user()->canAccessOrganizationalUnit($tpl->organizational_unit_id)));
                $canDuplicateTemplate = $tpl->canBeDuplicatedBy(auth()->user());
                $canUseDesigner = $canManageTemplate || (auth()->user()->isOperator() && $tpl->organizational_unit_id !== null && (int) $tpl->organizational_unit_id === (int) auth()->user()->organizational_unit_id);
                $templateUrl = route($canUseDesigner ? 'templates.designer' : 'templates.preview', $tpl);
            @endphp
            <article class="ft-panel bg-white border border-border overflow-hidden flex flex-col group" :class="viewMode === 'list' && '!flex-row !items-stretch'">
                <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="ft-template-preview relative flex min-h-64 items-center justify-center p-6 bg-surface-muted focus-visible:outline-offset-[-4px]" :class="viewMode === 'list' && '!min-h-0 !w-28 sm:!w-40 !shrink-0 !p-3'" data-orientation="{{ $tpl->orientation }}" aria-label="{{ $canUseDesigner ? 'Abrir diseñador de' : 'Previsualizar' }} {{ $tpl->name }}">
                    @include('templates.thumbnail', ['tpl' => $tpl])
                </a>
                <div class="p-5 flex flex-1 flex-col gap-4" :class="viewMode === 'list' && '!p-3 sm:!px-5 sm:!py-4 !gap-2'">
                    <div class="hidden md:flex flex-wrap items-center gap-2 text-[10px] font-bold" x-show="viewMode === 'list'">
                        @if($tpl->is_default)
                            <span class="px-2.5 py-1 rounded-md bg-slate-100/80 border border-slate-200 text-slate-700">PREDETERMINADA</span>
                        @endif
                        @if($tpl->organizationalUnit)
                            <span class="px-2.5 py-1 rounded-md bg-slate-100/80 border border-slate-200 text-slate-700">[{{ $tpl->organizationalUnit->code }}]</span>
                        @else
                            <span class="px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 border border-slate-200">GLOBAL FACULTAD</span>
                        @endif
                        <span class="px-2.5 py-1 rounded-md {{ $tpl->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $tpl->is_active ? 'ACTIVA' : 'INACTIVA' }}</span>
                        @if($templateHasScoreFields)
                            <span class="px-2.5 py-1 rounded-md bg-brand-soft text-brand">CON CALIFICACIÓN</span>
                        @endif
                        <span class="ml-auto text-muted font-mono">v{{ $tpl->current_version }}.0</span>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-base font-bold text-brand break-words"><a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="hover:text-action">{{ $tpl->name }}</a></h3>
                        <p class="mt-2 text-xs leading-relaxed text-muted line-clamp-2" x-show="viewMode === 'list'">{{ $tpl->description ?: 'Diseño institucional listo para personalizar en el editor visual.' }}</p>
                        @if(str_contains($tpl->slug, 'industrial'))
                            <p x-show="viewMode === 'list'" class="mt-2 text-[11px] font-medium text-brand">Mecánica · Eléctrica · Civil</p>
                        @elseif(str_contains($tpl->slug, 'telecom'))
                            <p x-show="viewMode === 'list'" class="mt-2 text-[11px] font-medium text-brand">Telecomunicaciones · Electrónica</p>
                        @elseif(str_contains($tpl->slug, 'iiat'))
                            <p x-show="viewMode === 'list'" class="mt-2 text-[11px] font-medium text-brand">Instituto de Investigaciones (IIAT)</p>
                        @elseif(str_contains($tpl->slug, 'postgrado'))
                            <p x-show="viewMode === 'list'" class="mt-2 text-[11px] font-medium text-brand">Unidad de Postgrado</p>
                        @elseif(str_contains($tpl->slug, 'cpu'))
                            <p x-show="viewMode === 'list'" class="mt-2 text-[11px] font-medium text-brand">Admisión C.P.U. Facultativo</p>
                        @endif
                    </div>
                    <div class="hidden flex-wrap items-center gap-x-4 gap-y-2 text-[11px] text-muted" x-show="viewMode === 'list'">
                        <span>{{ ucfirst($tpl->category) }}</span>
                        <span>{{ $paperFormats[$tpl->configuration['page']['paper_format'] ?? 'a4']['name'] ?? 'A4' }} {{ $tpl->orientation === 'portrait' ? 'vertical' : 'horizontal' }} · {{ $tpl->configuration['page']['width_mm'] ?? ($tpl->orientation === 'portrait' ? 210 : 297) }} × {{ $tpl->configuration['page']['height_mm'] ?? ($tpl->orientation === 'portrait' ? 297 : 210) }} mm</span>
                        <span>{{ $tpl->certificates_count }} emitidos</span>
                    </div>
                    <div class="mt-auto grid grid-cols-1 sm:grid-cols-2 gap-2" :class="viewMode === 'list' && 'sm:flex sm:flex-wrap sm:justify-end'">
                        <a href="{{ $templateUrl }}" @if($canUseDesigner) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-11 items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-brand hover:bg-brand-deep text-white text-xs font-semibold transition-colors">{{ $canUseDesigner ? 'Abrir diseñador' : 'Ver PDF' }} <span aria-hidden="true">↗</span></a>
                        @if($canDuplicateTemplate)
                            <button type="button" @click="targetTemplateId = {{ $tpl->id }}; targetTemplateName = @js($tpl->name); newTemplateName = 'Copia de ' + targetTemplateName; duplicateModalOpen = true; $nextTick(() => $refs.duplicateName.focus());" class="min-h-11 px-3 py-2.5 rounded-xl border border-border hover:bg-surface-muted text-brand text-xs font-semibold transition-colors">Duplicar plantilla</button>
                        @endif
                    </div>
                    @if($canManageTemplate)
                    <details class="border-t border-border pt-3" x-show="viewMode === 'list'">
                        <summary class="flex min-h-11 items-center justify-between gap-2 text-xs font-semibold text-muted cursor-pointer">Administrar plantilla <span aria-hidden="true"><x-icon name="plus" class="size-4 align-middle" /></span></summary>
                        <div class="flex flex-wrap items-center gap-2 pt-2">
                            <form method="POST" action="{{ route('templates.toggle-status', $tpl) }}">
                                @csrf
                                <button type="submit" class="min-h-11 px-3 py-2 text-xs font-medium text-ink rounded-lg hover:bg-surface-muted">{{ $tpl->is_active ? 'Desactivar' : 'Activar' }}</button>
                            </form>
                            @if(auth()->user()->isAdmin() && !$tpl->is_default)
                                <form method="POST" action="{{ route('templates.set-default', $tpl) }}">
                                    @csrf
                                    <button type="submit" class="min-h-11 px-3 py-2 text-xs font-semibold text-brand rounded-lg hover:bg-brand-soft">Hacer predeterminada</button>
                                </form>
                            @endif
                            @if($tpl->certificates_count == 0)
                                <form method="POST" action="{{ route('templates.destroy', $tpl) }}" onsubmit="return confirm('¿Seguro que desea eliminar esta plantilla?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-11 px-3 py-2 text-xs font-medium text-action rounded-lg hover:bg-action-soft">Eliminar</button>
                                </form>
                            @else
                                <span class="px-3 py-2 text-[11px] text-muted" title="No se puede eliminar porque tiene certificados emitidos">En uso · eliminación no disponible</span>
                            @endif
                        </div>
                    </details>
                    @else
                        <p class="text-xs text-muted" x-show="viewMode === 'list'">Plantilla institucional. Duplícala para personalizarla en tu carrera.</p>
                    @endif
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
