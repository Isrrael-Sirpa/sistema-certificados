<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\Role;
use App\Models\User;
use App\Services\BeneficiaryImportService;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityAuditLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Activity $activity;

    protected CertificateType $certificateType;

    protected CertificateTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))->firstOrFail();
        $this->activity = Activity::firstOrFail();
        $this->certificateType = CertificateType::where('code', 'asistencia')->firstOrFail();
        $this->activity->update(['target_audience_mode' => Activity::AUDIENCE_ALL_FACULTY]);
        $this->template = CertificateTemplate::firstOrFail();
    }

    public function test_reimporting_an_unchanged_roster_does_not_create_an_enrollment_audit_log(): void
    {
        $beneficiary = $this->createBeneficiary('920001');
        $this->activity->participants()->attach($beneficiary->id, [
            'role' => 'Participante',
            'status' => 'inscrito',
            'career_eligible' => true,
        ]);

        $result = app(BeneficiaryImportService::class)->enrollParticipantsFromRows([
            ['data' => [
                'document_number' => $beneficiary->document_number,
                'first_name' => $beneficiary->first_name,
                'last_name' => $beneficiary->last_name,
            ]],
        ], $this->activity, $this->user);

        $this->assertSame(1, $result['already_enrolled_count']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'activity_participants_enrolled']);
    }

    public function test_roster_import_records_one_summary_with_change_and_error_counts(): void
    {
        $this->actingAs($this->user);
        $this->createBeneficiary('920002');

        $result = app(BeneficiaryImportService::class)->enrollParticipantsFromRows([
            ['data' => ['document_number' => '920002', 'first_name' => 'Ana', 'last_name' => 'Prueba']],
            ['data' => ['document_number' => '920003', 'first_name' => 'Fila', 'last_name' => '']],
        ], $this->activity, $this->user);

        $auditLog = AuditLog::where('action', 'activity_participants_enrolled')->sole();

        $this->assertSame(1, $result['enrolled_count']);
        $this->assertSame(1, $result['error_count']);
        $this->assertSame($this->user->id, $auditLog->user_id);
        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_ROSTER_IMPORT, $auditLog->new_values['source']);
        $this->assertSame(1, $auditLog->new_values['enrolled_count']);
        $this->assertSame(1, $auditLog->new_values['error_count']);
        $this->assertSame(2, $auditLog->new_values['total_processed']);
    }

    public function test_updating_an_existing_participant_is_audited_once_when_values_change(): void
    {
        $this->actingAs($this->user);
        $scoredType = CertificateType::create([
            'name' => 'Evaluación',
            'code' => 'EVAL',
            'has_score' => true,
            'min_passing_score' => 51,
            'validity_mode' => 'permanent',
            'is_active' => true,
        ]);
        $this->activity->update(['certificate_type_id' => $scoredType->id, 'min_passing_score' => 51]);
        $beneficiary = $this->createBeneficiary('920004');
        $this->activity->participants()->attach($beneficiary->id, [
            'role' => 'Participante',
            'status' => 'inscrito',
            'career_eligible' => true,
            'score' => 80,
            'score_label' => 'Aprobado',
        ]);

        app(BeneficiaryImportService::class)->enrollParticipantsFromRows([
            ['data' => [
                'document_number' => $beneficiary->document_number,
                'first_name' => $beneficiary->first_name,
                'last_name' => $beneficiary->last_name,
                'score' => 90,
                'score_label' => 'Distinción',
            ]],
        ], $this->activity, $this->user);

        $auditLog = AuditLog::where('action', 'activity_participants_enrolled')->sole();

        $this->assertDatabaseHas('activity_participants', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
            'score' => 90,
            'score_label' => 'Distinción',
        ]);
        $this->assertSame(1, $auditLog->new_values['updated_count']);
        $this->assertSame(0, $auditLog->new_values['enrolled_count']);
    }

    public function test_paid_roster_issuance_aggregates_enrollment_logs_and_keeps_one_bulk_summary(): void
    {
        $this->actingAs($this->user);
        $this->activity->update(['requires_payment' => true]);
        $rows = [
            ['status' => 'existing_student', 'data' => ['document_number' => '920005', 'first_name' => 'Ana', 'last_name' => 'Prueba']],
            ['status' => 'existing_student', 'data' => ['document_number' => '920006', 'first_name' => 'Luis', 'last_name' => 'Prueba']],
        ];
        $this->createBeneficiary('920005');
        $this->createBeneficiary('920006');

        $result = app(BeneficiaryImportService::class)->executeActivityBulkIssuance(
            $rows,
            $this->activity,
            $this->certificateType->id,
            $this->template->id,
            now()->toDateString(),
            $this->user,
            app(CertificateService::class)
        );

        $enrollmentLog = AuditLog::where('action', 'activity_participants_enrolled')->sole();
        $bulkLog = AuditLog::where('action', 'activity_bulk_certified')->sole();

        $this->assertSame(0, $result['issued_count']);
        $this->assertSame(2, $enrollmentLog->new_values['enrolled_count']);
        $this->assertSame(0, $enrollmentLog->new_values['new_students_count']);
        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE, $enrollmentLog->new_values['source']);
        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE, $bulkLog->new_values['source']);
        $this->assertSame(0, $bulkLog->new_values['issued_count']);
        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_roster_import_keeps_a_bulk_summary_without_individual_certificate_logs(): void
    {
        $this->actingAs($this->user);
        $rows = [
            ['status' => 'existing_student', 'data' => ['document_number' => '920007', 'first_name' => 'Ana', 'last_name' => 'Prueba']],
            ['status' => 'existing_student', 'data' => ['document_number' => '920008', 'first_name' => 'Luis', 'last_name' => 'Prueba']],
        ];
        $this->createBeneficiary('920007');
        $this->createBeneficiary('920008');

        app(BeneficiaryImportService::class)->executeActivityBulkIssuance(
            $rows,
            $this->activity,
            $this->certificateType->id,
            $this->template->id,
            now()->toDateString(),
            $this->user,
            app(CertificateService::class)
        );

        $bulkLog = AuditLog::where('action', 'activity_bulk_certified')->sole();

        $this->assertSame(0, AuditLog::where('action', 'certificate_issued')->count());
        $this->assertSame(2, $bulkLog->new_values['issued_count']);
        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_ROSTER_IMPORT_ISSUANCE, $bulkLog->new_values['source']);
    }

    public function test_selected_participant_issuance_records_its_origin_and_bulk_summary(): void
    {
        $beneficiary = $this->createParticipant('920009');

        $this->actingAs($this->user)
            ->post(route('activities.batch-issue', $this->activity), [
                'beneficiary_ids' => [$beneficiary->id],
                'certificate_type_id' => $this->certificateType->id,
                'certificate_template_id' => $this->template->id,
                'issue_date' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $bulkLog = AuditLog::where('action', 'activity_bulk_certified')->sole();

        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_SELECTED_PARTICIPANTS, $bulkLog->new_values['source']);
        $this->assertSame(1, $bulkLog->new_values['issued_count']);
        $this->assertSame(0, AuditLog::where('action', 'certificate_issued')->count());
    }

    public function test_selected_participant_operation_keeps_a_summary_when_every_certificate_is_a_duplicate(): void
    {
        $beneficiary = $this->createParticipant('920011');
        $this->actingAs($this->user);

        $payload = [
            'beneficiary_ids' => [$beneficiary->id],
            'certificate_type_id' => $this->certificateType->id,
            'certificate_template_id' => $this->template->id,
            'issue_date' => now()->toDateString(),
        ];

        $this->post(route('activities.batch-issue', $this->activity), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->post(route('activities.batch-issue', $this->activity), $payload)
            ->assertRedirect()
            ->assertSessionHas('warning');

        $bulkLogs = AuditLog::where('action', 'activity_bulk_certified')->orderBy('id')->get();

        $this->assertCount(2, $bulkLogs);
        $this->assertSame(1, $bulkLogs[0]->new_values['issued_count']);
        $this->assertSame(0, $bulkLogs[1]->new_values['issued_count']);
        $this->assertSame(1, $bulkLogs[1]->new_values['duplicate_count']);
        $this->assertSame(0, AuditLog::where('action', 'certificate_issued')->count());
    }

    public function test_activity_roster_issuance_records_its_origin_and_bulk_summary(): void
    {
        $beneficiary = $this->createParticipant('920010');

        $this->actingAs($this->user)
            ->post(route('activities.participants.issue-certificates', $this->activity), [
                'certificate_type_id' => $this->certificateType->id,
                'certificate_template_id' => $this->template->id,
                'issue_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('activities.show', $this->activity))
            ->assertSessionHas('success');

        $bulkLog = AuditLog::where('action', 'activity_bulk_certified')->sole();

        $this->assertSame(BeneficiaryImportService::AUDIT_SOURCE_ACTIVITY_ROSTER, $bulkLog->new_values['source']);
        $this->assertSame(1, $bulkLog->new_values['issued_count']);
        $this->assertDatabaseHas('certificates', [
            'activity_id' => $this->activity->id,
            'beneficiary_id' => $beneficiary->id,
        ]);
        $this->assertSame(0, AuditLog::where('action', 'certificate_issued')->count());
    }

    public function test_individual_certificate_issuance_records_a_certificate_audit_log(): void
    {
        $beneficiary = $this->createParticipant('920012');
        $this->actingAs($this->user);

        $certificate = app(CertificateService::class)->issueCertificate([
            'beneficiary_id' => $beneficiary->id,
            'activity_id' => $this->activity->id,
            'certificate_type_id' => $this->certificateType->id,
            'certificate_template_id' => $this->template->id,
            'issue_date' => now()->toDateString(),
        ], $this->user);

        $auditLog = AuditLog::where('action', 'certificate_issued')->sole();

        $this->assertSame($certificate->id, $auditLog->entity_id);
        $this->assertSame($this->user->id, $auditLog->user_id);
    }

    private function createParticipant(string $documentNumber): Beneficiary
    {
        $beneficiary = $this->createBeneficiary($documentNumber);
        $this->activity->participants()->attach($beneficiary->id, [
            'role' => 'Participante',
            'status' => 'inscrito',
            'career_eligible' => true,
        ]);

        return $beneficiary;
    }

    private function createBeneficiary(string $documentNumber): Beneficiary
    {
        return Beneficiary::create([
            'document_type' => 'CI',
            'document_number' => $documentNumber,
            'first_name' => 'Participante',
            'last_name' => 'De Prueba',
            'academic_title' => 'Univ.',
            'institution_or_department' => 'Facultad de Tecnología - UMSA',
        ]);
    }
}
