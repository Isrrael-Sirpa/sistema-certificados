<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PublicVerificationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_search_rejects_queries_shorter_than_three_characters(): void
    {
        $this->postJson(route('verification.search'), [
            'certificate_code' => 'AB',
            'holder_document' => '1234567',
        ])->assertUnprocessable()->assertJsonValidationErrors('certificate_code');
    }

    public function test_public_search_requires_the_holder_document(): void
    {
        $this->postJson(route('verification.search'), [
            'certificate_code' => 'CERT-2026-000001',
        ])->assertUnprocessable()->assertJsonValidationErrors('holder_document');
    }

    public function test_public_search_limits_attempts_per_certificate_code_across_ips(): void
    {
        $certificateCode = 'CERT-2026-999999';
        RateLimiter::clear('verify-code:'.$certificateCode);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->post(route('verification.search'), [
                    'certificate_code' => $certificateCode,
                    'holder_document' => '1234567',
                ]);

            $response->assertRedirect()
                ->assertSessionHas('error', 'No se encontró un certificado válido con los datos proporcionados.');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])
            ->post(route('verification.search'), [
                'certificate_code' => $certificateCode,
                'holder_document' => '1234567',
            ])->assertTooManyRequests();
    }

    public function test_public_search_limits_requests_to_five_per_minute_by_ip(): void
    {
        $ipAddress = '192.0.2.50';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
                ->post(route('verification.search'), [
                    'certificate_code' => sprintf('CERT-2026-%06d', 910000 + $attempt),
                    'holder_document' => '1234567',
                ])->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
            ->post(route('verification.search'), [
                'certificate_code' => 'CERT-2026-910006',
                'holder_document' => '1234567',
            ])->assertTooManyRequests();
    }

    public function test_public_search_limits_requests_to_forty_per_hour_by_ip(): void
    {
        $ipAddress = '192.0.2.40';

        for ($attempt = 1; $attempt <= 40; $attempt++) {
            if ($attempt > 1 && ($attempt - 1) % 5 === 0) {
                $this->travel(61)->seconds();
            }

            $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
                ->post(route('verification.search'), [
                    'certificate_code' => sprintf('CERT-2026-%06d', 920000 + $attempt),
                    'holder_document' => '1234567',
                ])->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
            ->post(route('verification.search'), [
                'certificate_code' => 'CERT-2026-920041',
                'holder_document' => '1234567',
            ])->assertTooManyRequests();
    }
}
