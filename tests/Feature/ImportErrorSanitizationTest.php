<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CertificateType;
use App\Models\Role;
use App\Models\User;
use App\Services\BeneficiaryImportService;
use App\Services\TemplateEngineService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PDOException;
use Tests\TestCase;
use Throwable;

class ImportErrorSanitizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_field_validation_errors_are_rendered_in_spanish(): void
    {
        [$admin] = $this->createAdminAndActivity();

        $this->actingAs($admin)
            ->post(route('activities.store'), [])
            ->assertSessionHasErrors(['name' => 'El campo nombre es obligatorio.']);
    }

    public function test_application_and_database_timezones_use_la_paz_offsets(): void
    {
        $this->assertSame('America/La_Paz', config('app.timezone'));
        $this->assertSame('-04:00', config('database.connections.mysql.timezone'));
        $this->assertSame('-04:00', config('database.connections.mariadb.timezone'));
        $this->assertSame('America/La_Paz', date_default_timezone_get());
    }

    public function test_template_engine_formats_long_dates_in_spanish_regardless_of_carbon_locale(): void
    {
        $originalLocale = Carbon::getLocale();
        Carbon::setLocale('en');

        try {
            $text = app(TemplateEngineService::class)->interpolate(
                '{{certificado.fecha_emision_larga}}',
                ['certificate' => ['issue_date' => '2026-03-07']],
            );

            $this->assertSame('a los 7 días del mes de marzo del año 2026', $text);
        } finally {
            Carbon::setLocale($originalLocale);
        }
    }

    public function test_activity_roster_preview_returns_safe_json_and_logs_internal_exception(): void
    {
        [$admin, $activity] = $this->createAdminAndActivity();
        $exception = $this->makeDatabaseException();
        $safeMessage = 'No se pudo analizar la nómina. Verifique el archivo e inténtelo nuevamente.';
        Log::spy();
        $this->mock(BeneficiaryImportService::class)
            ->shouldReceive('parseAndPreviewForActivity')
            ->once()
            ->andThrow($exception);

        $response = $this->actingAs($admin)->postJson(route('activities.roster.preview', $activity), [
            'file' => UploadedFile::fake()->createWithContent('nomina.csv', "CI\n123456"),
        ]);

        $response->assertUnprocessable()->assertJsonPath('error', $safeMessage);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertExceptionWasLogged('No se pudo analizar la nómina de la actividad.', $exception);
    }

    public function test_activity_roster_confirmation_returns_safe_json_and_logs_internal_exception(): void
    {
        [$admin, $activity] = $this->createAdminAndActivity();
        $exception = $this->makeDatabaseException();
        $safeMessage = 'No se pudo procesar la emisión de certificados. Inténtelo nuevamente.';
        Log::spy();
        $importService = $this->mock(BeneficiaryImportService::class);
        $importService->shouldReceive('normalizeDocumentNumber')
            ->twice()
            ->with('123456')
            ->andReturn('123456');
        $importService->shouldReceive('executeActivityBulkIssuance')
            ->once()
            ->andThrow($exception);

        $response = $this->actingAs($admin)
            ->withSession(["activity_roster_preview_{$activity->id}" => ['rows' => [['status' => 'existing_student', 'data' => ['document_number' => '123456']]]]])
            ->postJson(route('activities.roster.confirm', $activity), ['issue_date' => '2026-11-26']);

        $response->assertUnprocessable()->assertJsonPath('error', $safeMessage);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertExceptionWasLogged('No se pudo procesar la emisión masiva de certificados.', $exception);
    }

    public function test_activity_roster_enrollment_returns_safe_message_and_logs_internal_exception(): void
    {
        [$admin, $activity] = $this->createAdminAndActivity();
        $exception = $this->makeDatabaseException();
        $safeMessage = 'No se pudo guardar la nómina. Verifique el archivo e inténtelo nuevamente.';
        $preview = ['rows' => [['status' => 'existing_student', 'data' => []]]];
        Log::spy();
        $importService = $this->mock(BeneficiaryImportService::class);
        $importService->shouldReceive('parseAndPreviewForActivity')->once()->andReturn($preview);
        $importService->shouldReceive('enrollParticipantsFromRows')->once()->andThrow($exception);

        $response = $this->actingAs($admin)
            ->from(route('activities.show', $activity))
            ->post(route('activities.roster.enroll', $activity), [
                'file' => UploadedFile::fake()->createWithContent('nomina.csv', "CI,NOMBRES\n123456,Ana"),
            ]);

        $response->assertRedirect(route('activities.show', $activity));
        $response->assertSessionHas('error', $safeMessage);
        $this->assertStringNotContainsString('SQLSTATE', session('error'));
        $this->assertExceptionWasLogged('No se pudo guardar la nómina de la actividad.', $exception);
    }

    public function test_beneficiary_preview_returns_safe_message_and_logs_internal_exception(): void
    {
        [$admin] = $this->createAdminAndActivity();
        $exception = $this->makeDatabaseException();
        $safeMessage = 'No se pudo analizar el archivo. Verifique el formato y contenido e inténtelo nuevamente.';
        Log::spy();
        $this->mock(BeneficiaryImportService::class)
            ->shouldReceive('parseAndPreview')
            ->once()
            ->andThrow($exception);

        $response = $this->actingAs($admin)
            ->from(route('beneficiaries.import'))
            ->post(route('beneficiaries.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('beneficiarios.csv', "CI,NOMBRES\n123456,Ana"),
            ]);

        $response->assertRedirect(route('beneficiaries.import'));
        $response->assertSessionHas('error', $safeMessage);
        $this->assertStringNotContainsString('SQLSTATE', session('error'));
        $this->assertExceptionWasLogged('No se pudo analizar el archivo de importación de beneficiarios.', $exception);
    }

    public function test_beneficiary_import_confirmation_returns_safe_message_and_logs_internal_exception(): void
    {
        [$admin] = $this->createAdminAndActivity();
        $exception = $this->makeDatabaseException();
        $safeMessage = 'No se pudieron guardar los registros importados. Inténtelo nuevamente.';
        Log::spy();
        $this->mock(BeneficiaryImportService::class)
            ->shouldReceive('executeImport')
            ->once()
            ->andThrow($exception);
        $preview = [
            'rows' => [['category' => 'new', 'data' => ['document_number' => '123456']]],
            'summary' => [
                'new_count' => 1,
                'complemented_count' => 0,
                'already_registered_count' => 0,
                'observed_count' => 0,
                'ready' => 1,
            ],
        ];

        $response = $this->actingAs($admin)
            ->withSession(['beneficiary_bulk_import_data' => $preview])
            ->from(route('beneficiaries.import'))
            ->post(route('beneficiaries.import.store'));

        $response->assertRedirect(route('beneficiaries.import'));
        $response->assertSessionHas('error', $safeMessage);
        $this->assertStringNotContainsString('SQLSTATE', session('error'));
        $this->assertExceptionWasLogged('No se pudieron guardar los registros de la importación de beneficiarios.', $exception);
    }

    /** @return array{0: User, 1: Activity} */
    private function createAdminAndActivity(): array
    {
        $this->seed();
        $admin = User::query()
            ->whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))
            ->firstOrFail();
        $certificateType = CertificateType::query()->where('code', 'asistencia')->firstOrFail();
        $activity = Activity::create([
            'name' => 'Actividad para pruebas de idioma',
            'activity_type' => 'Taller',
            'certificate_type_id' => $certificateType->id,
            'start_date' => '2026-11-26',
            'end_date' => '2026-11-26',
            'academic_hours' => 1,
            'status' => 'activa',
        ]);

        return [$admin, $activity];
    }

    private function makeDatabaseException(): QueryException
    {
        return new QueryException(
            'mysql',
            'insert into beneficiaries (document_number) values (?)',
            ['123456'],
            new PDOException('SQLSTATE[HY000]: detalle técnico confidencial'),
        );
    }

    private function assertExceptionWasLogged(string $expectedMessage, Throwable $exception): void
    {
        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === $expectedMessage
                && ($context['exception'] ?? null) === $exception);
    }
}
