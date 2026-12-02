@extends('layouts.app')

@section('page-title', 'Vista previa del certificado')
@section('page-subtitle', 'Renderizado de prueba con los datos actuales de la actividad')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Vista previa del certificado</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $activity->name }} · Plantilla: {{ $template->name }}</p>
                @if($usesSampleBeneficiary)
                    <p class="mt-1 text-xs font-semibold text-amber-700">No hay estudiantes inscritos: se muestran datos de prueba identificados como tales.</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('activities.show', $activity) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Volver a la actividad</a>
                @if(auth()->user()?->canManageTemplates())
                    <a href="{{ route('templates.designer', ['template' => $template, 'activity_id' => $activity->id]) }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-deep">Editar plantilla</a>
                @endif
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 shadow-sm">
            <iframe title="Vista previa PDF del certificado" class="h-[75vh] w-full" src="{{ route('activities.certificate-preview.pdf', ['activity' => $activity, 'template_id' => $template->id]) }}"></iframe>
        </div>
    </div>
@endsection
