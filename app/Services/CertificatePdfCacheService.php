<?php

namespace App\Services;

use App\Models\Certificate;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CertificatePdfCacheService
{
    public function withCertificateLock(Certificate $certificate, Closure $callback): mixed
    {
        return Cache::lock($this->lockKey($certificate), 60)->block(15, $callback);
    }

    public function path(Certificate $certificate): string
    {
        $date = $certificate->issue_date ?? $certificate->created_at;
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $certificate->certificate_code);

        if ($date === null || $code === '') {
            throw new RuntimeException('No se puede determinar una ruta segura para el PDF del certificado.');
        }

        $year = Carbon::parse($date)->format('Y');

        return "certificates/{$year}/{$code}.pdf";
    }

    public function invalidate(Certificate $certificate): void
    {
        Storage::disk('local')->delete($this->path($certificate));
    }

    private function lockKey(Certificate $certificate): string
    {
        return "certificate-pdf:{$certificate->getKey()}";
    }
}
