<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_pruning_removes_only_audit_logs_older_than_180_days(): void
    {
        $this->freezeTime();

        $oldLog = AuditLog::create([
            'action' => 'activity_created',
            'description' => 'Registro anterior al periodo de retención',
        ]);
        $oldLog->forceFill(['created_at' => now()->subDays(181)])->saveQuietly();
        $boundaryLog = AuditLog::create([
            'action' => 'activity_updated',
            'description' => 'Registro en el límite del periodo de retención',
        ]);
        $boundaryLog->forceFill(['created_at' => now()->subDays(180)])->saveQuietly();
        $recentLog = AuditLog::create([
            'action' => 'activity_deleted',
            'description' => 'Registro reciente',
        ]);
        $recentLog->forceFill(['created_at' => now()->subDays(179)])->saveQuietly();

        $this->artisan('model:prune', ['--model' => [AuditLog::class]])->assertExitCode(0);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundaryLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recentLog->id]);
    }
}
