@extends('layouts.app')

@section('page-title', 'Biblioteca de Recursos Institucionales')
@section('page-subtitle', 'Gestión de logos, firmas digitalizadas, sellos oficiales y marcas de agua para certificados')

@section('content')
<div class="space-y-6" x-data="{ uploadModalOpen: false, selectedType: '{{ $type ?? 'all' }}', currentType: 'logo' }">

    <!-- Header Stats & Actions -->
    <section class="ft-hero relative overflow-hidden flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-3xl p-6 text-white">
        <div>
            <p class="ft-eyebrow text-accent mb-2">Recursos oficiales</p>
            <h2 class="text-xl font-bold text-white flex items-center gap-2">
                <span><x-icon name="landmark" class="size-4 align-middle" /></span> Biblioteca de Identidad Universitaria
            </h2>
            <p class="text-sm text-white/80 mt-1">Recursos oficiales disponibles para su incorporación en plantillas y actividades</p>
        </div>

        <div class="flex items-center gap-3">
            <button @click="uploadModalOpen = true"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-medium text-white backdrop-blur-xs transition-all hover:bg-white/20">
                <x-icon name="plus" class="w-4 h-4 text-white/80" />
                <span>Nuevo Recurso Oficial</span>
            </button>
        </div>
    </section>

    <!-- Filter Pills -->
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('assets.index') }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all {{ empty($type) ? 'bg-brand text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
            Todos ({{ $counts['total'] }})
        </a>
        <a href="{{ route('assets.index', ['type' => 'logo']) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $type === 'logo' ? 'bg-brand text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
            <x-icon name="shield-check" class="size-4 align-middle" /> Logos y Escudos ({{ $counts['logo'] }})
        </a>
        <a href="{{ route('assets.index', ['type' => 'signature']) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $type === 'signature' ? 'bg-brand text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
            <x-icon name="pencil-line" class="size-4 align-middle" /> Firmas Digitalizadas ({{ $counts['signature'] }})
        </a>
        <a href="{{ route('assets.index', ['type' => 'stamp']) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $type === 'stamp' ? 'bg-brand text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
            <x-icon name="circle" class="size-4 align-middle" /> Sellos Oficiales ({{ $counts['stamp'] }})
        </a>
        <a href="{{ route('assets.index', ['type' => 'watermark']) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $type === 'watermark' ? 'bg-brand text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' }}">
            <x-icon name="droplet" class="size-4 align-middle" /> Marcas de Agua ({{ $counts['watermark'] }})
        </a>
    </div>

    <!-- Assets Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5">
        @forelse($assets as $asset)
            <div class="group ft-panel bg-white rounded-2xl border border-slate-200/80 border-t-[3px] {{ $asset->is_active ? 'border-t-brand/80' : 'border-t-slate-300 opacity-70' }} shadow-2xs transition-all duration-200 overflow-hidden flex flex-col justify-between hover:-translate-y-1 hover:border-accent hover:border-t-accent hover:ring-2 hover:ring-accent/30 hover:shadow-lg hover:opacity-100">
                <!-- Preview Canvas limpio -->
                <div class="h-44 bg-slate-50/60 group-hover:bg-accent/[0.05] transition-colors duration-200 p-5 flex items-center justify-center relative">
                    <!-- Indicadores discretos en esquinas -->
                    @if($asset->is_mandatory)
                        <span class="absolute top-3 left-3 text-amber-500" title="Recurso institucional obligatorio">
                            <x-icon name="star" class="size-4 fill-amber-400/30" />
                        </span>
                    @endif

                    <span class="absolute top-3 right-3 px-1.5 py-0.5 rounded text-[9px] font-bold tracking-wide {{ $asset->organizationalUnit ? 'bg-brand-soft text-brand font-mono' : 'bg-white/90 text-slate-400 border border-slate-200/60' }}">
                        {{ $asset->organizationalUnit ? $asset->organizationalUnit->code : 'GLOBAL' }}
                    </span>

                    @if(str_starts_with((string) $asset->mime_type, 'image/') || in_array(strtolower(pathinfo($asset->file_path, PATHINFO_EXTENSION)), ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp'], true))
                        <img src="{{ $asset->url }}" alt="{{ $asset->name }}" class="max-h-28 max-w-full object-contain drop-shadow-2xs transition-transform group-hover:scale-105 duration-300 {{ !$asset->is_active ? 'grayscale-[40%]' : '' }}">
                    @else
                        <a href="{{ $asset->url }}" target="_blank" rel="noopener" class="flex h-full w-full flex-col items-center justify-center gap-1.5 text-brand" aria-label="Consultar {{ $asset->name }}">
                            <span class="rounded-xl bg-white px-3.5 py-1.5 text-base font-black shadow-2xs">{{ strtoupper(pathinfo($asset->file_path, PATHINFO_EXTENSION)) ?: 'FILE' }}</span>
                            <span class="text-[10px] font-semibold">Abrir documento</span>
                        </a>
                    @endif
                </div>

                <!-- Info & Hover Actions -->
                <div class="p-4 pt-3 flex-1 flex flex-col justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full shrink-0 {{ $asset->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}" title="{{ $asset->is_active ? 'Activo' : 'Inactivo' }}"></span>
                            <h4 class="text-sm font-bold text-brand group-hover:text-action transition-colors duration-200 truncate" title="{{ $asset->name }}">
                                {{ $asset->name }}
                            </h4>
                        </div>

                        @if($asset->type === 'signature' && !empty($asset->metadata['authority_name']))
                            <p class="text-xs text-slate-500 mt-0.5 truncate pl-3">
                                {{ $asset->metadata['authority_name'] }}
                            </p>
                        @elseif($asset->type === 'logo' && !empty($asset->metadata['institution']))
                            <p class="text-xs text-slate-500 mt-0.5 truncate pl-3">
                                {{ $asset->metadata['institution'] }}
                            </p>
                        @else
                            <p class="text-[11px] text-slate-400 mt-0.5 pl-3 capitalize">
                                @if($asset->type === 'logo') Logo institucional
                                @elseif($asset->type === 'signature') Firma digitalizada
                                @elseif($asset->type === 'stamp') Sello oficial
                                @elseif($asset->type === 'watermark') Marca de agua
                                @else Recurso gráfico
                                @endif
                            </p>
                        @endif
                    </div>

                    <!-- Acciones reveladas al pasar el cursor -->
                    <div class="flex items-center justify-between pt-2 mt-1 border-t border-slate-100/80 opacity-80 sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100 transition-opacity duration-200">
                        @if(auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('assets.toggle-status', $asset) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 hover:text-brand transition-colors cursor-pointer">
                                    <x-icon name="{{ $asset->is_active ? 'eye-off' : 'eye' }}" class="size-3.5" />
                                    <span>{{ $asset->is_active ? 'Desactivar' : 'Activar' }}</span>
                                </button>
                            </form>
                        @endif

                        @if($asset->canBeDeletedBy(auth()->user()))
                            <form method="POST" action="{{ route('assets.destroy', $asset) }}" onsubmit="return confirm('¿Seguro que desea eliminar este recurso institucional?');" class="ml-auto">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-400 hover:text-action transition-colors cursor-pointer">
                                    <x-icon name="trash-2" class="size-3.5" />
                                    <span>Eliminar</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full ft-panel bg-white rounded-2xl p-12 text-center border border-slate-200">
                <div class="w-16 h-16 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center mx-auto text-2xl mb-3">
                    <x-icon name="folder" class="size-4 align-middle" />
                </div>
                <h3 class="text-sm font-bold text-slate-800">No se encontraron recursos registrados</h3>
                <p class="text-xs text-slate-500 mt-1">Comience subiendo logos, firmas o sellos para sus certificados universitarios.</p>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="mt-4">
        {{ $assets->links() }}
    </div>

    <!-- Upload Modal -->
    <div x-show="uploadModalOpen" role="dialog" aria-modal="true" aria-labelledby="asset-upload-title"
         @keydown.escape.window="uploadModalOpen = false"
         x-data="{
             previewUrl: null,
             fileName: '',
             isDragging: false,
             handleFile(event) {
                 const file = event.target.files[0];
                 this.loadPreview(file);
             },
             handleDrop(event) {
                 this.isDragging = false;
                 const file = event.dataTransfer.files[0];
                 if (file) {
                     this.$refs.fileInput.files = event.dataTransfer.files;
                     this.loadPreview(file);
                 }
             },
             loadPreview(file) {
                 if (!file) { this.previewUrl = null; this.fileName = ''; return; }
                 this.fileName = file.name;
                 if (file.type.startsWith('image/')) {
                     this.previewUrl = URL.createObjectURL(file);
                 } else {
                     this.previewUrl = null;
                 }
             }
         }"
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center bg-brand-deep/65 backdrop-blur-xs p-4"
         x-transition.opacity
         style="display: none;">

        <div class="ft-panel w-full max-w-lg bg-white rounded-3xl border border-slate-200 border-t-[4px] border-t-brand shadow-2xl p-6 space-y-5"
             @click.away="uploadModalOpen = false">

            <!-- Header -->
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <p class="ft-eyebrow text-accent">Biblioteca Institucional</p>
                    <h3 id="asset-upload-title" class="text-lg font-bold text-brand mt-0.5">Subir recurso oficial</h3>
                </div>
                <button type="button" @click="uploadModalOpen = false"
                        class="inline-flex size-9 items-center justify-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-brand transition-colors cursor-pointer"
                        aria-label="Cerrar">
                    <x-icon name="x" class="size-4" />
                </button>
            </div>

            <form method="POST" action="{{ route('assets.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="asset-upload-type" class="block text-xs font-semibold text-ink mb-1.5">
                            Tipo de Recurso <span class="text-action">*</span>
                        </label>
                        <select id="asset-upload-type" name="type" x-model="currentType" required
                                class="w-full py-2.5 px-3 text-xs font-medium border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                            <option value="logo">Logo / Escudo</option>
                            <option value="signature">Firma Digitalizada</option>
                            <option value="stamp">Sello Oficial</option>
                            <option value="watermark">Marca de Agua</option>
                            <option value="background">Fondo / Patrón</option>
                            <option value="decorative">Marco / Decorativo</option>
                        </select>
                    </div>

                    <div>
                        <label for="asset-upload-name" class="block text-xs font-semibold text-ink mb-1.5">
                            Nombre Descriptivo <span class="text-action">*</span>
                        </label>
                        <input id="asset-upload-name" type="text" name="name" required placeholder="Ej. Escudo FT"
                               class="w-full py-2.5 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                    </div>
                </div>

                <!-- Institución opcional para Logos -->
                <div x-show="currentType === 'logo'" x-transition>
                    <label class="block text-xs font-semibold text-ink mb-1.5">Entidad o Unidad (Opcional)</label>
                    <input type="text" name="institution" placeholder="Ej. Facultad de Tecnología - UMSA"
                           class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-brand/20 focus:border-brand">
                </div>

                <!-- Datos específicos de Firma -->
                <div x-show="currentType === 'signature'" x-transition class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-3">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-brand">Datos de la Autoridad Firmante</p>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nombre Completo y Grado</label>
                        <input type="text" name="authority_name" placeholder="Ej. Ing. Aniceto Velarde Forest"
                               class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl bg-white">
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cargo</label>
                            <input type="text" name="authority_title" placeholder="Ej. Vicedecano"
                                   class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl bg-white">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Unidad / Facultad</label>
                            <input type="text" name="institution" placeholder="Ej. Facultad de Tecnología"
                                   class="w-full py-2 px-3 text-xs border border-slate-300 rounded-xl bg-white">
                        </div>
                    </div>
                </div>

                <!-- Dropzone con Vista Previa -->
                <div>
                    <label class="block text-xs font-semibold text-ink mb-1.5">
                        Archivo Gráfico <span class="text-action">*</span>
                    </label>
                    <label for="asset-upload-file"
                           @dragover.prevent="isDragging = true"
                           @dragleave.prevent="isDragging = false"
                           @drop.prevent="handleDrop($event)"
                           :class="isDragging ? 'border-accent bg-accent/10' : 'border-brand/25 bg-brand-soft/30 hover:bg-brand-soft/50 hover:border-brand/50'"
                           class="relative flex flex-col items-center justify-center rounded-2xl border-2 border-dashed p-5 text-center transition-all cursor-pointer">

                        <input id="asset-upload-file" x-ref="fileInput" type="file" name="file"
                               accept=".png,.jpg,.jpeg,.svg,.webp,.gif,.bmp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.rtf"
                               required @change="handleFile($event)" class="sr-only">

                        <template x-if="previewUrl">
                            <div class="space-y-2">
                                <img :src="previewUrl" alt="Vista previa" class="max-h-28 mx-auto object-contain rounded-lg bg-white/80 p-2 shadow-2xs">
                                <p class="text-xs font-semibold text-brand truncate max-w-xs" x-text="fileName"></p>
                                <span class="inline-block text-[11px] font-medium text-action underline">Cambiar archivo</span>
                            </div>
                        </template>

                        <template x-if="!previewUrl">
                            <div class="space-y-1.5">
                                <div class="mx-auto flex size-10 items-center justify-center rounded-xl bg-white text-brand shadow-2xs">
                                    <x-icon name="upload" class="size-5" />
                                </div>
                                <p class="text-xs font-semibold text-brand" x-text="fileName || 'Haz clic para elegir o arrastra tu imagen aquí'"></p>
                                <p class="text-[11px] text-slate-500">
                                    Recomendado: <strong class="text-slate-700">PNG transparente o SVG</strong> · También JPG, WebP o PDF (máx. 5 MB)
                                </p>
                            </div>
                        </template>
                    </label>
                </div>

                @if(auth()->user()->isAdmin())
                    <label for="is_mandatory" class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-200/70 cursor-pointer">
                        <input type="checkbox" name="is_mandatory" value="1" id="is_mandatory"
                               class="size-4 text-brand border-slate-300 rounded focus:ring-brand">
                        <span class="text-xs text-slate-700 font-medium">
                            Marcar como <strong class="text-brand">identidad obligatoria</strong> de la institución
                        </span>
                    </label>
                @endif

                <!-- Footer Actions -->
                <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                    <button type="button" @click="uploadModalOpen = false"
                            class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-5 py-2.5 rounded-xl bg-action hover:bg-action-hover text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                        Guardar Recurso
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
