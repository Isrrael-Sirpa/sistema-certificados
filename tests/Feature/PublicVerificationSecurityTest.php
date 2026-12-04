<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicVerificationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_search_rejects_queries_shorter_than_three_characters(): void
    {
        $this->postJson(route('verification.search'), [
            'certificate_code' => 'AB',
        ])->assertUnprocessable()->assertJsonValidationErrors('certificate_code');
    }
}
