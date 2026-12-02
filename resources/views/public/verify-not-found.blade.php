@extends('layouts.guest')

@section('content')
<div class="max-w-3xl mx-auto">
    <article class="ft-panel overflow-hidden rounded-md border border-slate-200 bg-white shadow-lg">
        <header class="flex items-center gap-3 border-b border-red-100 bg-red-50 px-5 py-4 sm:px-6">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-red-100 text-red-700">
                <x-icon name="ban" class="size-5" />
            </span>
            <div class="min-w-0">
                <h1 class="text-sm font-extrabold uppercase tracking-wide text-red-900 sm:text-base">Certificado No Encontrado</h1>
                <p class="mt-0.5 text-xs text-red-800">No se pudo validar el identificador consultado en el registro oficial — Facultad de Tecnología, UMSA.</p>
            </div>
        </header>

        <div class="space-y-4 px-5 py-4 sm:px-6">
            <section class="border-b border-slate-100 pb-3" aria-label="Código consultado">
                <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Código o identificador consultado</span>
                <code class="mt-0.5 block break-all font-mono text-sm font-semibold text-slate-900">{{ $token }}</code>
            </section>

            <section class="space-y-1 text-xs leading-relaxed text-slate-600" aria-label="Motivos posibles">
                <p>El enlace escaneado fue alterado o está incompleto.</p>
                <p>El documento no fue emitido a través del sistema oficial del Vicedecanato.</p>
            </section>

            <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <p class="text-[10px] text-slate-500">Consulta realizada en el servidor el {{ now()->translatedFormat('d/m/Y H:i:s') }}</p>
                <a href="{{ route('verification.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand hover:underline">
                    <x-icon name="arrow-left" class="size-3.5" /> Consultar otro certificado
                </a>
            </footer>
        </div>
    </article>
</div>
@endsection
