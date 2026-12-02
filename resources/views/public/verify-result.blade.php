@extends('layouts.guest')

@section('content')
@php
    $isRevoked = $certificate->isRevoked();
    $isExpired = ! $isRevoked && $certificate->isExpired();
    $isPermanent = $certificate->isPermanent();
    $statusTone = $isRevoked ? 'red' : ($isExpired ? 'amber' : 'emerald');
    $statusTitle = $isRevoked
        ? 'Certificado Revocado / Anulado'
        : ($isExpired ? 'Certificado Expirado' : 'Certificado Oficial Válido');
    $statusSubtitle = $isRevoked
        ? 'Registro localizado — invalidado por resolución institucional.'
        : ($isExpired
            ? 'Registro oficial localizado — su vigencia reglamentaria ha finalizado.'
            : 'Registro oficial validado — Facultad de Tecnología, UMSA');
    $statusIcon = $isRevoked ? 'ban' : ($isExpired ? 'clock-3' : 'check-circle-2');
    $statusStyles = [
        'red' => ['header' => 'bg-red-50', 'icon' => 'bg-red-100 text-red-700', 'title' => 'text-red-900', 'subtitle' => 'text-red-800', 'badge' => 'bg-red-50 text-red-800 ring-red-200', 'dot' => 'bg-red-600'],
        'amber' => ['header' => 'bg-amber-50', 'icon' => 'bg-amber-100 text-amber-700', 'title' => 'text-amber-900', 'subtitle' => 'text-amber-800', 'badge' => 'bg-amber-50 text-amber-800 ring-amber-200', 'dot' => 'bg-amber-600'],
        'emerald' => ['header' => 'bg-emerald-50', 'icon' => 'bg-emerald-100 text-emerald-700', 'title' => 'text-emerald-900', 'subtitle' => 'text-emerald-800', 'badge' => 'bg-emerald-50 text-emerald-800 ring-emerald-200', 'dot' => 'bg-emerald-600'],
    ][$statusTone];
@endphp
<div class="max-w-3xl mx-auto">
    <article class="ft-panel overflow-hidden rounded-md border border-slate-200 bg-white shadow-lg">
        <header class="flex items-center gap-3 border-b border-slate-100 px-5 py-4 sm:px-6 {{ $statusStyles['header'] }}">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-md {{ $statusStyles['icon'] }}">
                <x-icon :name="$statusIcon" class="size-5" />
            </span>
            <div class="min-w-0">
                <h1 class="text-sm font-extrabold uppercase tracking-wide sm:text-base {{ $statusStyles['title'] }}">{{ $statusTitle }}</h1>
                <p class="mt-0.5 text-xs {{ $statusStyles['subtitle'] }}">{{ $statusSubtitle }}</p>
            </div>
        </header>

        <div class="space-y-4 px-5 py-4 sm:px-6">
            <section class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4" aria-label="Identificación y estado">
                <div>
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Código único registrado</span>
                    <span class="font-mono text-base font-bold tracking-wide text-slate-900">{{ $certificate->certificate_code }}</span>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-[11px] font-bold ring-1 ring-inset {{ $statusStyles['badge'] }}">
                    <span class="size-1.5 rounded-full {{ $statusStyles['dot'] }}"></span>
                    @if($isRevoked)
                        REVOCADO
                    @elseif($isExpired)
                        EXPIRADO · {{ \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y') }}
                    @elseif($isPermanent)
                        VIGENTE · PERMANENTE
                    @else
                        VIGENTE HASTA {{ \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y') }}
                    @endif
                </span>
            </section>

            @if($certificate->hasScore() && ($settings['portal_verify_show_score_badge'] ?? '1') == '1')
                @php
                    $snapshot = $certificate->snapshot_data ?? [];
                    $minPassing = array_key_exists('min_passing_score', $snapshot)
                        ? $snapshot['min_passing_score']
                        : ($certificate->certificateType?->min_passing_score ?? \App\Models\CertificateType::MIN_PASSING_SCORE);
                    $isInsufficient = $minPassing !== null && $certificate->score !== null && (float) $certificate->score < $minPassing;
                @endphp
                <section class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 text-xs" aria-label="Calificación académica">
                    <div class="flex items-baseline gap-2">
                        <span class="font-semibold text-slate-500">Calificación académica</span>
                        <span class="font-bold {{ $isInsufficient ? 'text-amber-800' : 'text-emerald-800' }}">{{ $certificate->formatted_score }}</span>
                        @if($certificate->score !== null && filled($certificate->certificateType?->score_scale))
                            <span class="text-slate-500">({{ $certificate->certificateType->score_scale }})</span>
                        @endif
                    </div>
                    @if($isInsufficient)
                        <span class="font-semibold text-amber-800">Nota menor a la mínima ({{ $minPassing }} pts)</span>
                    @elseif($minPassing !== null)
                        <span class="font-semibold text-emerald-700">Evaluación Oficial Aprobada</span>
                    @endif
                </section>
            @endif

            <section class="grid gap-4 sm:grid-cols-2" aria-label="Titular y actividad académica">
                <div class="min-w-0">
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Beneficiario / Titular</span>
                    <p class="mt-1 text-base font-bold leading-snug text-slate-900">{{ $certificate->beneficiary->full_title_name }}</p>
                </div>
                <div class="min-w-0">
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Actividad Académica</span>
                    <p class="mt-1 text-sm font-semibold leading-snug text-slate-800">{{ $certificate->activity->name }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $certificate->activity->formatted_date_range }}
                        @if($certificate->activity->academic_hours > 0)
                            <span>· {{ $certificate->activity->academic_hours }} horas académicas</span>
                        @endif
                    </p>
                </div>
            </section>

            <section class="grid grid-cols-1 divide-y divide-slate-100 border-y border-slate-100 sm:grid-cols-3 sm:divide-x sm:divide-y-0" aria-label="Metadatos del certificado">
                @if(($settings['portal_verify_show_type_badge'] ?? '1') == '1')
                    <div class="py-2.5 sm:pr-3">
                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Modalidad</span>
                        <span class="mt-0.5 block text-xs font-semibold text-slate-800">{{ $certificate->certificateType->name }}</span>
                    </div>
                @endif
                <div class="py-2.5 sm:px-3">
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Fecha de emisión</span>
                    <span class="mt-0.5 block text-xs font-semibold text-slate-800">{{ \Carbon\Carbon::parse($certificate->issue_date)->translatedFormat('d/m/Y') }}</span>
                </div>
                <div class="py-2.5 sm:pl-3">
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Autoridad emisora</span>
                    <span class="mt-0.5 block text-xs font-semibold text-slate-800">{{ $certificate->activity->responsible_authority ?? $settings['authority_name'] ?? 'Ing. Aniceto Velarde Forest (Vicedecano)' }}</span>
                </div>
                @if($isRevoked && $certificate->revocation_reason)
                    <div class="py-2.5 text-xs text-red-800 sm:col-span-3">
                        <span class="font-semibold">Motivo de revocación:</span> {{ $certificate->revocation_reason }}
                        @if($certificate->revoked_at)
                            <span class="text-red-700">· {{ \Carbon\Carbon::parse($certificate->revoked_at)->translatedFormat('d/m/Y') }}</span>
                        @endif
                    </div>
                @elseif($isExpired)
                    <div class="py-2.5 text-xs text-amber-800 sm:col-span-3">
                        <span class="font-semibold">Vencimiento:</span> {{ \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y') }}
                        <span class="text-amber-700">· El documento fue auténtico y terminó su periodo reglamentario de vigencia.</span>
                    </div>
                @elseif(! $isPermanent && ($settings['portal_verify_show_validity_badge'] ?? '1') == '1')
                    <div class="py-2.5 text-xs text-emerald-800 sm:col-span-3">
                        <span class="font-semibold">Vigencia hasta:</span> {{ \Carbon\Carbon::parse($certificate->expiration_date)->translatedFormat('d/m/Y') }}
                    </div>
                @elseif($isPermanent && ($settings['portal_verify_show_validity_badge'] ?? '1') == '1')
                    <div class="py-2.5 text-xs text-emerald-800 sm:col-span-3">
                        <span class="font-semibold">Vigencia institucional:</span> Permanente · no expira.
                    </div>
                @endif
            </section>

            <footer class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <p class="text-[10px] text-slate-500">Consulta verificada en el servidor el {{ now()->translatedFormat('d/m/Y H:i:s') }}</p>
                <a href="{{ route('verification.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand hover:underline">
                    <x-icon name="arrow-left" class="size-3.5" /> Consultar otro certificado
                </a>
            </footer>
        </div>
    </article>
</div>
@endsection
