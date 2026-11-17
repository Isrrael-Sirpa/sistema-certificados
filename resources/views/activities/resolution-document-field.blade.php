<div x-data="{
    selectedName: '',
    removeDocument: false,
    assignFile(event) {
        const file = event.target.files?.[0];
        this.selectedName = file ? file.name : '';
        if (file) { this.removeDocument = false; }
    },
    dropFile(event) {
        const file = event.dataTransfer?.files?.[0];
        if (!file) { return; }
        this.$refs.resolutionInput.files = event.dataTransfer.files;
        this.selectedName = file.name;
        this.removeDocument = false;
    },
    clearReplacement() {
        this.$refs.resolutionInput.value = '';
        this.selectedName = '';
    }
}" class="mt-3">
    <label for="resolution_document" class="block text-xs font-semibold text-slate-700">Documento oficial de respaldo (PDF, máximo 10 MB)</label>
    <input type="file" name="resolution_document" id="resolution_document" x-ref="resolutionInput" accept="application/pdf,.pdf" @change="assignFile($event)" class="sr-only">

    <div @dragover.prevent="$el.classList.add('border-brand', 'bg-brand/5')"
         @dragleave.prevent="$el.classList.remove('border-brand', 'bg-brand/5')"
         @drop.prevent="dropFile($event); $el.classList.remove('border-brand', 'bg-brand/5')"
         class="mt-2 rounded-xl border border-dashed border-slate-300 bg-white p-3 transition-colors">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 text-xs">
                <p class="font-semibold text-slate-700" x-text="selectedName || (removeDocument ? 'El documento se eliminará al guardar.' : @js($documentName ?: 'Arrastra aquí el PDF de la resolución'))"></p>
                <p class="mt-1 text-[10px] text-slate-500" x-show="!selectedName && !removeDocument">PDF · máximo 10 MB</p>
                @error('resolution_document')<p class="ft-field-error">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="$refs.resolutionInput.click(); removeDocument = false" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-brand hover:bg-slate-50" x-text="{{ $documentUrl ? "(selectedName ? 'Reemplazar PDF' : 'Reemplazar documento')" : "(selectedName ? 'Cambiar PDF' : 'Elegir PDF')" }}"></button>
                @if($documentUrl)
                    <a href="{{ $documentUrl }}?inline=1" target="_blank" rel="noopener" data-resolution-view-link class="rounded-lg bg-brand px-3 py-2 text-xs font-semibold text-white hover:bg-brand-deep">Ver resolución</a>
                    <a href="{{ $documentUrl }}" x-show="!removeDocument" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-brand hover:bg-slate-50">Descargar PDF</a>
                    <button type="button" @click="removeDocument = !removeDocument; if (removeDocument) { clearReplacement(); }" class="rounded-lg px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50" x-show="!selectedName || removeDocument" x-text="removeDocument ? 'Cancelar eliminación' : 'Eliminar documento'"></button>
                @endif
                <button type="button" @click="clearReplacement()" x-show="selectedName" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancelar reemplazo</button>
            </div>
        </div>
    </div>
    @if($documentUrl)
        <input type="hidden" name="remove_resolution_document" :value="removeDocument ? '1' : '0'">
        <p class="mt-1 text-[10px] text-slate-500">Documento guardado: {{ $documentName }}. El reemplazo o eliminación se aplica al guardar la actividad.</p>
    @else
        <p class="mt-1 text-[10px] text-slate-500">Opcional. Puedes dejar el número y el documento vacíos si no existe resolución.</p>
    @endif
</div>
