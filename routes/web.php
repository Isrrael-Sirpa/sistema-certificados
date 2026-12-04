<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CertificateTemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InstitutionalAssetController;
use App\Http\Controllers\OrganizationalUnitController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\EnsureCanAccessReports;
use App\Http\Middleware\EnsureCanManageTemplates;
use App\Http\Middleware\EnsureOrganizationalUnitAccess;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

// Redirección inicial
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('verification.index');
});

// ==========================================
// Rutas Públicas de Verificación (Sin Autenticación)
// ==========================================
Route::prefix('verificar')->group(function () {
    Route::get('/', [VerificationController::class, 'index'])->name('verification.index');
    Route::post('/buscar', [VerificationController::class, 'search'])->middleware('throttle:10,1,verification-search:')->name('verification.search');
    Route::get('/{token}', [VerificationController::class, 'show'])->middleware('throttle:20,1,verification-qr:')->name('verification.show');
});

// ==========================================
// Rutas de Autenticación
// ==========================================
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1,login-ip:');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ==========================================
// Panel Administrativo y Operativo (Protegido)
// ==========================================
Route::middleware(['auth', EnsureOrganizationalUnitAccess::class])->group(function () {
    // Dashboard principal
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Gestión de Certificados
    Route::prefix('certificados')->name('certificates.')->group(function () {
        Route::post('/portal-publico/visibilidad-masiva', [CertificateController::class, 'bulkPortalVisibility'])->name('portal-visibility.bulk');
        Route::get('/', [CertificateController::class, 'index'])->name('index');
        Route::get('/crear', [CertificateController::class, 'create'])->name('create');
        Route::post('/', [CertificateController::class, 'store'])->name('store');
        Route::get('/{certificate}', [CertificateController::class, 'show'])->name('show');
        Route::get('/{certificate}/vista-previa', [CertificateController::class, 'previewPdf'])->name('preview');
        Route::get('/{certificate}/descargar', [CertificateController::class, 'downloadPdf'])->name('download');
        Route::post('/vista-previa-borrador', [CertificateController::class, 'previewDraft'])->name('preview-draft');
        Route::post('/{certificate}/anular', [CertificateController::class, 'revoke'])->name('revoke');
        Route::patch('/{certificate}/portal-publico', [CertificateController::class, 'updatePortalVisibility'])->name('portal-visibility.update');
    });

    // Gestión de Beneficiarios
    Route::get('/beneficiarios/importar', [BeneficiaryController::class, 'importForm'])->name('beneficiaries.import');
    Route::get('/beneficiarios/plantilla-ejemplo', [BeneficiaryController::class, 'downloadTemplate'])->name('beneficiaries.template.download');
    Route::post('/beneficiarios/importar/preview', [BeneficiaryController::class, 'preview'])->name('beneficiaries.import.preview');
    Route::post('/beneficiarios/importar/ejecutar', [BeneficiaryController::class, 'storeBulk'])->name('beneficiaries.import.store');
    Route::post('/beneficiarios/importar/cancelar', [BeneficiaryController::class, 'cancelPreview'])->name('beneficiaries.import.cancel');

    Route::resource('beneficiarios', BeneficiaryController::class)
        ->names('beneficiaries')
        ->parameters(['beneficiarios' => 'beneficiary']);

    // Gestión de Actividades
    Route::resource('actividades', ActivityController::class)
        ->names('activities')
        ->parameters(['actividades' => 'activity']);
    Route::get('/actividades/{activity}/resolucion/respaldo', [ActivityController::class, 'resolutionDocument'])->name('activities.resolution-document');
    Route::post('/actividades/{activity}/emision-masiva', [ActivityController::class, 'batchIssue'])->name('activities.batch-issue');
    Route::post('/actividades/{activity}/nomina/preview', [ActivityController::class, 'previewRoster'])->name('activities.roster.preview');
    Route::post('/actividades/{activity}/nomina/confirmar', [ActivityController::class, 'confirmRosterIssuance'])->name('activities.roster.confirm');
    Route::post('/actividades/{activity}/nomina/cargar', [ActivityController::class, 'enrollRoster'])->name('activities.roster.enroll');
    Route::post('/actividades/{activity}/participantes/agregar-manual', [ActivityController::class, 'addParticipantManual'])->name('activities.participants.add-manual');
    Route::patch('/actividades/{activity}/participantes/{beneficiary}', [ActivityController::class, 'updateParticipant'])->name('activities.participants.update');
    Route::patch('/actividades/{activity}/participantes/{beneficiary}/confirmacion-pago', [ActivityController::class, 'updatePaymentConfirmation'])->name('activities.participants.payment');
    Route::delete('/actividades/{activity}/participantes/{beneficiary}', [ActivityController::class, 'removeParticipant'])->name('activities.participants.remove');
    Route::get('/actividades/{activity}/available-beneficiaries', [ActivityController::class, 'availableBeneficiaries'])->name('activities.available-beneficiaries');
    Route::post('/actividades/{activity}/participantes/emitir-certificados', [ActivityController::class, 'issueToRoster'])->name('activities.participants.issue-certificates');
    Route::get('/actividades/{activity}/descargar-zip', [ActivityController::class, 'downloadZip'])->name('activities.download-zip');
    Route::post('/actividades/{activity}/portal-publico/visibilidad-masiva', [ActivityController::class, 'bulkPortalVisibility'])->name('activities.portal-visibility.bulk');
    Route::post('/actividades/{activity}/configuracion-certificado', [ActivityController::class, 'updateCertificateConfig'])->name('activities.certificate-config');
    Route::get('/actividades/{activity}/vista-previa-certificado', [ActivityController::class, 'certificatePreview'])->name('activities.certificate-preview');
    Route::get('/actividades/{activity}/vista-previa-certificado/pdf', [ActivityController::class, 'certificatePreviewPdf'])->name('activities.certificate-preview.pdf');

    // Módulo de Reportes (Acceso: Super Admin y Jefe de Carrera)
    Route::middleware([EnsureCanAccessReports::class])->group(function () {
        Route::get('/reportes', [ReportController::class, 'index'])->name('reports.index');
    });

    Route::resource('recursos-institucionales', InstitutionalAssetController::class)
        ->names('assets')
        ->parameters(['recursos-institucionales' => 'asset'])
        ->only(['index', 'store', 'destroy']);
    Route::get('/recursos-institucionales/{asset}/archivo', [InstitutionalAssetController::class, 'file'])->name('assets.file');

    // Plantillas: Administrador Central y usuarios con unidad activa; las mutaciones se limitan a su unidad.
    Route::middleware([EnsureCanManageTemplates::class])->group(function () {
        Route::resource('plantillas', CertificateTemplateController::class)
            ->names('templates')
            ->parameters(['plantillas' => 'template']);
        Route::get('/plantillas/{template}/disenador', [CertificateTemplateController::class, 'designer'])->name('templates.designer');
        Route::put('/plantillas/{template}/disenador', [CertificateTemplateController::class, 'updateDesigner'])->name('templates.designer.update');
        Route::post('/plantillas/{template}/duplicar', [CertificateTemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::post('/plantillas/{template}/toggle-estado', [CertificateTemplateController::class, 'toggleStatus'])->name('templates.toggle-status');
        Route::post('/plantillas/{template}/hacer-predeterminada', [CertificateTemplateController::class, 'setDefault'])->name('templates.set-default');
        Route::match(['get', 'post'], '/plantillas/{template}/previsualizar-pdf', [CertificateTemplateController::class, 'previewPdf'])->name('templates.preview');
        Route::post('/plantillas/{template}/previsualizar-en-vivo', [CertificateTemplateController::class, 'livePreview'])->name('templates.live-preview');
    });

    // ==========================================
    // Rutas Exclusivas para Super Administrador (Departamento de Computación)
    // ==========================================
    Route::middleware([EnsureUserIsAdmin::class])->group(function () {
        // Gestión Dinámica de Carreras y Departamentos
        Route::resource('carreras-departamentos', OrganizationalUnitController::class)
            ->names('carreras-departamentos')
            ->parameters(['carreras-departamentos' => 'carreras_departamento'])
            ->only(['index', 'store', 'update']);
        Route::patch('/carreras-departamentos/{carreras_departamento}/toggle', [OrganizationalUnitController::class, 'toggleStatus'])
            ->name('carreras-departamentos.toggle');

        // Biblioteca de Recursos Institucionales (Logos, Firmas, Sellos, Marcas de Agua)
        Route::post('/recursos-institucionales/{asset}/toggle-estado', [InstitutionalAssetController::class, 'toggleStatus'])->name('assets.toggle-status');

        // Gestión de Usuarios
        Route::resource('usuarios', UserController::class)
            ->names('users')
            ->parameters(['usuarios' => 'user']);
        Route::post('/usuarios/{user}/toggle-estado', [UserController::class, 'toggleStatus'])->name('users.toggle-status');

        // Registro de Auditoría
        Route::get('/auditoria', [AuditLogController::class, 'index'])->name('audit.index');

        // Configuración Institucional y Tipos de Certificado
        Route::get('/configuracion', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/configuracion', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/configuracion/tipos-certificado', [SettingController::class, 'storeCertificateType'])->name('settings.certificate-types.store');
        Route::put('/configuracion/tipos-certificado/{type}', [SettingController::class, 'updateCertificateType'])->name('settings.certificate-types.update');
        Route::patch('/configuracion/tipos-certificado/{type}/toggle', [SettingController::class, 'toggleCertificateType'])->name('settings.certificate-types.toggle');
    });
});
