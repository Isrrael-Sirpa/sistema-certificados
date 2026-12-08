@extends('layouts.guest')

@section('content')
@php
    $isRevoked = $certificate->isRevoked();
    $isExpired = ! $isRevoked && $certificate->isExpired();
    $isPermanent = $certificate->isPermanent();
    $statusTone = $isRevoked ? 'red' : ($isExpired ? 'amber' : 'emerald');
    
    $statusLabel = $isRevoked
        ? 'Certificado Revocado'
        : ($isExpired ? 'Certificado Expirado' : 'Vigente');

    $validityText = $isRevoked
        ? ($certificate->revoked_at ? 'Anulado el ' . \Carbon\Carbon::parse($certificate->revoked_at)->translatedFormat('d/m/Y') : 'Anulado por resolución')
        : ($isExpired
            ? 'Expiró el ' . \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y')
            : ($isPermanent ? 'Vigencia permanente' : 'Vigente hasta ' . \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y')));

    $statusStyles = [
        'red'     => ['badge' => 'bg-red-50 text-red-800 ring-red-200', 'dot' => 'bg-red-600'],
        'amber'   => ['badge' => 'bg-amber-50 text-amber-800 ring-amber-200', 'dot' => 'bg-amber-600'],
        'emerald' => ['badge' => 'bg-emerald-50 text-emerald-800 ring-emerald-200', 'dot' => 'bg-emerald-600'],
    ][$statusTone];
@endphp

<div class="max-w-2xl mx-auto">
    <article class="relative overflow-hidden rounded-xl border border-slate-200/90 bg-white shadow-xl">
        
        {{-- Marca de agua dedicada (ya incluye transparencia nativa) --}}
         <img src="{{ asset('assets/institutional/marca_agua_ft.svg') }}" 
            alt=""  aria-hidden="true"class="pointer-events-none absolute inset-0 m-auto h-60 w-auto object-contain opacity-90 select-none">
        {{-- 1. Cabecera: Escudo + Estado único --}}
        <header class="relative z-10 flex items-center justify-between gap-4 border-b border-slate-100 px-6 py-4 sm:px-8">
            <div class="flex items-center gap-3.5">
                <img src="{{ asset('assets/institutional/logo_ft_umsa.svg') }}" alt="Escudo Facultad de Tecnología - UMSA" class="h-11 w-auto object-contain">
                <span class="font-mono text-xs font-bold tracking-wider text-slate-600 tabular-nums">
                    {{ $certificate->certificate_code }}
                </span>
            </div>

            <div class="text-right">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide ring-1 ring-inset {{ $statusStyles['badge'] }}">
                    <span class="size-1.5 rounded-full {{ $statusStyles['dot'] }}"></span>
                    {{ $statusLabel }}
                </span>
                @if(($settings['portal_verify_show_validity_badge'] ?? '1') == '1' || $isRevoked || $isExpired)
                    <p class="mt-1 text-[11px] font-medium text-slate-400 tabular-nums">{{ $validityText }}</p>
                @endif
            </div>
        </header>

        {{-- 2. Cuerpo Central: Orden clásico de otorgamiento --}}
        <div class="relative z-10 px-6 py-8 text-center sm:px-10">
            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-slate-400">
                {{ ($settings['portal_verify_show_type_badge'] ?? '1') == '1' ? $certificate->certificateType->name : 'Certificado' }}
            </p>

            <h1 class="mt-3 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">
                {{ $certificate->beneficiary->full_title_name }}
            </h1>

            <div class="mx-auto my-5 h-px w-16 bg-slate-200"></div>

            <p class="mx-auto max-w-lg text-xs leading-relaxed text-slate-600 sm:text-sm">
                @php
                    $certificateBodyElement = collect($certificate->snapshot_data['design_schema']['elements'] ?? [])
                        ->first(fn (array $element): bool =>
                            ($element['layout_role'] ?? null) === 'body'
                            || ($element['id'] ?? null) === 'el_body_text'
                            || ($element['type'] ?? null) === 'body_text'
                            || ($element['name'] ?? null) === 'Descripción de la actividad'
                            || (
                                str_contains((string) ($element['content'] ?? ''), '{{actividad.nombre}}')
                                && str_contains((string) ($element['content'] ?? ''), '{{certificado.tipo}}')
                            )
                        );
                    $certificateBodyText = $certificateBodyElement['resolved_content']
                        ?? $certificateBodyElement['content']
                        ?? $certificate->snapshot_data['resolved_body_text']
                        ?? null;
                @endphp
                @if(filled($certificateBodyText))
                    {!! nl2br(e($certificateBodyText)) !!}
                @else
                    Por su participación en <strong class="font-semibold text-slate-900">“{{ $certificate->activity->name }}”</strong>,
                    realizado el <span class="text-slate-800">{{ $certificate->activity->formatted_date_range }}</span>@if($certificate->activity->academic_hours > 0) (<span class="font-medium text-slate-800 tabular-nums">{{ $certificate->activity->academic_hours }} horas académicas</span>)@endif.
                @endif
            </p>

            {{-- Calificación (solo si existe y está habilitada) --}}
            @if($certificate->hasScore() && ($settings['portal_verify_show_score_badge'] ?? '1') == '1')
                @php
                    $snapshot = $certificate->snapshot_data ?? [];
                    $minPassing = array_key_exists('min_passing_score', $snapshot)
                        ? $snapshot['min_passing_score']
                        : ($certificate->certificateType?->min_passing_score ?? \App\Models\CertificateType::MIN_PASSING_SCORE);
                    $isInsufficient = $minPassing !== null && $certificate->score !== null && (float) $certificate->score < $minPassing;
                @endphp
                <p class="mt-3 text-xs font-medium {{ $isInsufficient ? 'text-amber-700' : 'text-emerald-700' }}">
                    Calificación: <strong>{{ $certificate->formatted_score }}</strong>
                    @if(filled($certificate->certificateType?->score_scale))
                        <span class="text-slate-400">({{ $certificate->certificateType->score_scale }})</span>
                    @endif
                    · {{ $isInsufficient ? "Mínima requerida: {$minPassing} pts" : 'Aprobado' }}
                </p>
            @endif
        </div>

        {{-- 3. Metadatos finales en 2 columnas limpias (Emisión y Autoridad) --}}
        <dl class="relative z-10 grid grid-cols-1 divide-y divide-slate-100 border-t border-slate-100 bg-slate-50/50 text-center sm:grid-cols-2 sm:divide-x sm:divide-y-0">
            <div class="px-6 py-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Fecha de Emisión</dt>
                <dd class="mt-0.5 text-xs font-semibold text-slate-800 tabular-nums">
                    {{ \Carbon\Carbon::parse($certificate->issue_date)->translatedFormat('d/m/Y') }}
                </dd>
            </div>
            <div class="px-6 py-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Autoridad Emisora</dt>
                <dd class="mt-0.5 text-xs font-semibold text-slate-800">
                    {{ $certificate->activity->responsible_authority ?? $settings['authority_name'] ?? 'Ing. Aniceto Velarde Forest' }}
                </dd>
            </div>
        </dl>

        {{-- 4. Pie de consulta --}}
        <footer class="relative z-10 flex items-center justify-between border-t border-slate-100 px-6 py-3 text-[11px] text-slate-400 sm:px-8">
            <span class="tabular-nums">Verificado: {{ now()->format('d/m/Y H:i') }}</span>
            <a href="{{ route('verification.index') }}" class="inline-flex items-center gap-1 font-semibold text-slate-700 hover:text-slate-950">
                <x-icon name="arrow-left" class="size-3.5" /> Consultar otro
            </a>
        </footer>
    </article>
</div>
@endsection