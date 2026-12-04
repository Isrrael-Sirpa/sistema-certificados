<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\CertificateVerification;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /**
     * Muestra el formulario público para introducir manualmente el código del certificado o escanear con cámara.
     */
    public function index()
    {
        $settings = $this->getMergedSettings();

        return view('public.verify-search', compact('settings'));
    }

    /**
     * Procesa la búsqueda manual por código.
     */
    public function search(Request $request)
    {
        $request->validate([
            'certificate_code' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $search = trim($request->input('certificate_code'));
        $certificate = Certificate::publiclyVisible()->where('certificate_code', strtoupper($search))->first();

        if ($certificate) {
            return redirect()->route('verification.show', [
                'token' => $certificate->verification_token,
                'signature' => $certificate->verificationSignature(),
                'method' => 'manual_code',
            ]);
        }

        $terms = preg_split('/\s+/', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY);
        $searchResults = Certificate::publiclyVisible()->forListing()->with('beneficiary')
            ->whereHas('beneficiary', function (Builder $query) use ($terms): void {
                foreach ($terms as $term) {
                    $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

                    $query->where(function (Builder $subQuery) use ($like): void {
                        $subQuery->whereRaw("LOWER(first_name) LIKE ? ESCAPE '!'", [$like])
                            ->orWhereRaw("LOWER(last_name) LIKE ? ESCAPE '!'", [$like]);
                    });
                }
            })
            ->orderBy('id')
            ->limit(30)
            ->get();

        if ($searchResults->isEmpty()) {
            return back()->withInput()
                ->with('error', "No se encontraron certificados para '{$search}'. Verifique los datos ingresados.");
        }

        if ($searchResults->count() === 1) {
            return redirect()->route('verification.show', [
                'token' => $searchResults->first()->verification_token,
                'signature' => $searchResults->first()->verificationSignature(),
                'method' => 'manual_search',
            ]);
        }

        $settings = $this->getMergedSettings();

        return view('public.verify-search', compact('settings', 'searchResults'));
    }

    /**
     * Muestra la página pública de verificación institucional con el estado en tiempo real.
     */
    public function show(Request $request, string $token)
    {
        $signature = $request->query('signature');
        $expectedSignature = hash_hmac('sha256', $token, (string) config('app.key'));

        if (! is_string($signature) || ! hash_equals($expectedSignature, $signature)) {
            return response()->view('public.verify-not-found', [
                'token' => $token,
                'settings' => $this->getMergedSettings(),
            ], 404);
        }

        $certificate = Certificate::with(['beneficiary', 'activity', 'certificateType', 'certificateTemplate'])
            ->where('verification_token', $token)
            ->first();

        $settings = $this->getMergedSettings();

        if (! $certificate || ! $certificate->is_public) {
            return response()->view('public.verify-not-found', [
                'token' => $token,
                'settings' => $settings,
            ], 404);
        }

        $method = $request->query('method', 'qr_scan');
        if (! in_array($method, ['qr_scan', 'manual_code', 'manual_search'], true)) {
            $method = 'qr_scan';
        }

        // Registrar consulta pública en el log de verificaciones
        CertificateVerification::create([
            'certificate_id' => $certificate->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'verification_method' => $method,
            'verified_at' => now(),
        ]);

        return view('public.verify-result', compact('certificate', 'settings'));
    }

    /**
     * Retorna las configuraciones institucionales combinadas con valores seguros por defecto.
     */
    protected function getMergedSettings(): array
    {
        $raw = Setting::all()->pluck('value', 'key')->toArray();

        $defaults = [
            'portal_verify_title' => 'Verificación Oficial de Certificados',
            'portal_verify_subtitle' => 'Verifique la autenticidad y validez de los certificados académicos emitidos por la Facultad de Tecnología - UMSA.',
            'portal_verify_tagline' => 'Universidad Mayor de San Andrés - Facultad de Tecnología',
            'portal_verify_code_placeholder' => 'EJ: CERT-2026-000001',
            'portal_verify_show_umsa_logo' => '1',
            'portal_verify_show_ft_logo' => '1',
            'portal_verify_show_qr_card' => '1',
            'portal_verify_qr_card_title' => 'Escaneo QR Instantáneo',
            'portal_verify_qr_card_desc' => 'Escanee con la cámara de su dispositivo móvil o computadora para validación directa e inmediata sin teclear.',
            'portal_verify_show_validity_card' => '1',
            'portal_verify_validity_card_title' => 'Vigencia Institucional',
            'portal_verify_validity_card_desc' => 'Certificados con vigencia permanente o validez reglamentaria según el tipo de mérito académico acreditado.',
            'portal_verify_show_score_badge' => '1',
            'portal_verify_show_type_badge' => '1',
            'portal_verify_show_validity_badge' => '1',
            'portal_verify_show_types_card' => '1',
            'portal_verify_types_card_title' => 'Tipos de Certificación Institucional',
            'portal_verify_types_card_desc' => 'Acreditaciones oficiales emitidas por la Facultad: Aprobación con evaluación, Asistencia, Disertante y Reconocimientos Vitalicios.',
            'portal_verify_footer_note' => 'Documento oficial debidamente validado y registrado en la base de datos institucional del Vicedecanato de la Facultad de Tecnología - UMSA.',
            'institution_name' => 'UNIVERSIDAD MAYOR DE SAN ANDRÉS',
            'faculty_name' => 'FACULTAD DE TECNOLOGÍA',
            'department_name' => 'VICEDECANATO',
            'faculty_motto' => 'Ciencia, cálculo y jerarquía Adelante Tecnología',
            'institution_address' => 'Av. Arce No. 2295',
            'institution_city' => 'La Paz - Bolivia',
        ];

        return array_merge($defaults, $raw);
    }
}
