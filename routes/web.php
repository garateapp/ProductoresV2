<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\Api\TermoController;
use App\Http\Controllers\CommercialDiscardController;
use App\Http\Controllers\ContractProducerFlowController;
use App\Http\Controllers\CuadraturaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FieldManagementController;
use App\Http\Controllers\FieldVisitController;
use App\Http\Controllers\MassCommunicationController;
use App\Http\Controllers\NotificationLogController;
use App\Http\Controllers\ProcesoReportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProspectoProductorController;
use App\Http\Controllers\QueryRunnerController;
use App\Http\Controllers\ReporteriaController;
use App\Http\Controllers\SystemLogController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValidacionesController;
use App\Models\Service;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::view('/privacy', 'privacy')->name('privacy');
Route::get('/termo', [TermoController::class, 'index'])->middleware('api.key');
Route::get('control-calidad/exportable-percentages', [App\Http\Controllers\ControlCalidadController::class, 'exportablePercentages'])->name('control-calidad.exportable-percentages');
Route::get('/dashboard', function () {
    $user = auth()->user();
    if (! $user) {
        return redirect()->route('login');
    }
    // Admin: puede ver todos los dashboards → envíalo al índice de servicios
    if (method_exists($user, 'hasRole') && ($user->hasRole('Admin') || $user->hasRole('Administrador'))) {
        return redirect()->route('admin.dashboard');
    }
    // Dueño de servicio: su dashboard como página principal
    $service = Service::where('owner_id', $user->id)->first();
    if ($service) {
        return redirect()->route('services.dashboard', $service);
    }

    // Por defecto dashboard genérico
    return app(DashboardController::class)(request());
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('admin.dashboard');
Route::get('/admin/query-runner', [QueryRunnerController::class, 'index'])->middleware(['auth', 'verified'])->name('admin.query-runner.index');
Route::post('/admin/query-runner/run', [QueryRunnerController::class, 'run'])->middleware(['auth', 'verified'])->name('admin.query-runner.run');

Route::get('/planning/movil', [App\Http\Controllers\Planning\MobilePlanningController::class, 'index'])->name('planning.mobile.index');
Route::get('/planning/desktop', [App\Http\Controllers\Planning\DesktopPlanningController::class, 'index'])->name('planning.desktop.index');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('users', UserController::class)->names('users');
    Route::get('users/{user}/assign-roles', [UserController::class, 'assignRoles'])->name('users.assignRoles');
    Route::post('users/{user}/sync-roles', [UserController::class, 'syncRoles'])->name('users.syncRoles');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::post('pass/{user}', [UserController::class, 'password_rec'])->name('recuperar.contrasena');
    Route::get('createlogo/{user}', [UserController::class, 'logo_create'])->name('create.logo');
    Route::post('updatelogo/{user}', [UserController::class, 'logo_update'])->name('update.logo');
    Route::post('deletelogo/{user}', [UserController::class, 'logo_delete'])->name('delete.logo');

    Route::resource('roles', App\Http\Controllers\RoleController::class)->names('roles');
    Route::get('roles/{role}/assign-permissions', [App\Http\Controllers\RoleController::class, 'assignPermissions'])->name('roles.assignPermissions');
    Route::post('roles/{role}/sync-permissions', [App\Http\Controllers\RoleController::class, 'syncPermissions'])->name('roles.syncPermissions');
    Route::resource('permissions', App\Http\Controllers\PermissionController::class)->names('permissions');
    Route::resource('photo-types', App\Http\Controllers\PhotoTypeController::class)->names('photo-types');
    Route::get('photo-types-all', [App\Http\Controllers\PhotoTypeController::class, 'all'])->name('photo-types.all');
    Route::resource('valores', App\Http\Controllers\ValorController::class)
        ->parameters(['valores' => 'valor'])
        ->names('valores');
    Route::resource('producers', App\Http\Controllers\ProducerController::class)->names('producers');
    Route::post('producers/sync-active', [App\Http\Controllers\ProducerController::class, 'syncActive'])->name('producers.sync-active');
    Route::get('producers/{producer}/dashboard', [App\Http\Controllers\ProducerController::class, 'dashboard'])->name('producers.dashboard');
    Route::post('producers/{producer}/welcome-email', [App\Http\Controllers\ProducerController::class, 'sendWelcomeEmail'])->name('producers.welcome-email');

    Route::resource('telefonos', App\Http\Controllers\TelefonoController::class)->only(['store', 'update', 'destroy'])->names('telefonos');

    Route::get('admin/mass-communications', [MassCommunicationController::class, 'create'])->name('mass-communications.create');
    Route::post('admin/mass-communications', [MassCommunicationController::class, 'store'])->name('mass-communications.store');

    Route::resource('recepciones', App\Http\Controllers\RecepcionController::class)->only(['index'])->names('recepciones');
    Route::post('recepciones/sync', [App\Http\Controllers\RecepcionController::class, 'recepction_sync'])->name('recepciones.sync');
    Route::post('recepciones/{recepcion}/send-whatsapp-test', [App\Http\Controllers\RecepcionController::class, 'sendWhatsappTest'])->name('recepciones.send-whatsapp-test');

    Route::resource('procesos', App\Http\Controllers\ProcesoController::class)->only(['index'])->names('procesos');
    Route::get('procesos/{proceso}/report', [ProcesoReportController::class, 'show'])->name('procesos.report');
    Route::post('procesos/informes/upload', [App\Http\Controllers\ProcesoController::class, 'uploadInformes'])->name('procesos.informes.upload');
    Route::post('procesos/{proceso}/resend-report', [App\Http\Controllers\ProcesoController::class, 'resendReport'])->name('procesos.resend-report');
    Route::post('procesos/{proceso}/sync-exportadora', [App\Http\Controllers\ProcesoController::class, 'syncExportadora'])->name('procesos.sync-exportadora');
    Route::post('procesos/sync-exportadora', [App\Http\Controllers\ProcesoController::class, 'syncExportadoraAll'])->name('procesos.sync-exportadora-all');
    Route::post('procesos/sync', [App\Http\Controllers\ProcesoController::class, 'procesos_sync'])->name('procesos.sync');
    Route::post('procesos/sync-lpp', [App\Http\Controllers\ProcesoController::class, 'sync_lpp'])->name('procesos.sync-lpp');

    Route::prefix('cuadratura')->name('cuadratura.')->group(function () {
        Route::get('/', [CuadraturaController::class, 'index'])->name('index');
        Route::post('/send-for-approval', [CuadraturaController::class, 'sendForApproval'])->name('send-for-approval');
        Route::post('/procesos/{proceso}/finalize', [CuadraturaController::class, 'finalize'])->name('finalize');
        Route::get('/procesos/{proceso}/preview', [CuadraturaController::class, 'preview'])->name('preview');
        Route::get('/procesos/{proceso}', [CuadraturaController::class, 'review'])->name('review');
        Route::post('/procesos/{proceso}/approve', [CuadraturaController::class, 'approve'])->name('approve');
        Route::post('/procesos/{proceso}/reject', [CuadraturaController::class, 'reject'])->name('reject');
    });

    Route::resource('control-calidad', App\Http\Controllers\ControlCalidadController::class)->only(['index'])->names('control-calidad');
    Route::get('control-calidad/get-valores', [App\Http\Controllers\ControlCalidadController::class, 'getValores'])->name('control-calidad.get-valores');
    Route::post('control-calidad/store-calidad', [App\Http\Controllers\ControlCalidadController::class, 'storeCalidad'])->name('control-calidad.store-calidad');
    Route::post('control-calidad/store-detalle', [App\Http\Controllers\ControlCalidadController::class, 'storeDetalle'])->name('control-calidad.store-detalle');
    Route::delete('control-calidad/detalles/{detalle}', [App\Http\Controllers\ControlCalidadController::class, 'destroyDetalle'])->name('control-calidad.destroy-detalle');
    Route::post('control-calidad/sync-notas-calidad', [App\Http\Controllers\ControlCalidadController::class, 'syncNotasCalidad'])->name('control-calidad.sync-notas');

    Route::get('control-calidad/descarte-comercial', [CommercialDiscardController::class, 'index'])->name('commercial-discards.index');
    Route::get('control-calidad/descarte-comercial/crear', [CommercialDiscardController::class, 'create'])->name('commercial-discards.create');
    Route::post('control-calidad/descarte-comercial', [CommercialDiscardController::class, 'store'])->name('commercial-discards.store');
    Route::get('control-calidad/descarte-comercial/{commercialDiscard}/pdf', [CommercialDiscardController::class, 'pdf'])->name('commercial-discards.pdf');
    Route::get('control-calidad/descarte-comercial/process/{n_proceso}', [CommercialDiscardController::class, 'lookupProcess'])->name('commercial-discards.lookup-process');
    Route::get('control-calidad/{recepcion}/detalles', [App\Http\Controllers\ControlCalidadController::class, 'getDetalles'])->name('control-calidad.get-detalles');
    Route::get('control-calidad/{recepcion}/calidad', [App\Http\Controllers\ControlCalidadController::class, 'getCalidad'])->name('control-calidad.get-calidad');
    Route::get('control-calidad/{recepcion}/validate-kilos', [App\Http\Controllers\ControlCalidadController::class, 'validateKilos'])->name('control-calidad.validate-kilos');
    Route::post('control-calidad/{recepcion}/cargar-firmpro', [App\Http\Controllers\ControlCalidadController::class, 'cargarFirmpro'])->name('control-calidad.cargar-firmpro');
    Route::get('control-calidad/{recepcion}/report', [App\Http\Controllers\ControlCalidadController::class, 'generateReport'])->name('control-calidad.generate-report');
    // React preview page with shadcn switch
    Route::get('control-calidad/{recepcion}/report/preview', [App\Http\Controllers\ControlCalidadController::class, 'previewPage'])->name('control-calidad.preview-report');
    // HTML-only report for iframe rendering inside preview page
    Route::get('control-calidad/{recepcion}/report/preview/html', [App\Http\Controllers\ControlCalidadController::class, 'previewReport'])->name('control-calidad.preview-report-html');
    Route::post('control-calidad/{recepcion}/report/send-preview', [App\Http\Controllers\ControlCalidadController::class, 'sendPreviewEmail'])->name('control-calidad.send-preview');
    Route::post('control-calidad/{recepcion}/report/send-preview-whatsapp', [App\Http\Controllers\ControlCalidadController::class, 'sendPreviewWhatsapp'])->name('control-calidad.send-preview-whatsapp');
    Route::post('control-calidad/{recepcion}/report/approve', [App\Http\Controllers\ControlCalidadController::class, 'approveReport'])->name('control-calidad.approve-report');
    Route::post('control-calidad/{recepcion}/report/resend', [App\Http\Controllers\ControlCalidadController::class, 'resendReport'])->name('control-calidad.resend-report');
    Route::get('admin/notification-logs', [NotificationLogController::class, 'index'])->name('notification-logs.index');
    Route::get('admin/notification-logs/export', [NotificationLogController::class, 'export'])->name('notification-logs.export');
    Route::get('admin/system-logs', [SystemLogController::class, 'index'])->name('system-logs.index');
    Route::get('admin/prospectos-productores', [ProspectoProductorController::class, 'index'])->name('prospectos-productores.index');
    Route::get('admin/prospectos-productores/create', [ProspectoProductorController::class, 'create'])->name('prospectos-productores.create');
    Route::get('admin/prospectos-productores/lookup-rut/{rut}', [ProspectoProductorController::class, 'lookupByRut'])->name('prospectos-productores.lookup-rut');
    Route::post('admin/prospectos-productores', [ProspectoProductorController::class, 'store'])->name('prospectos-productores.store');
    Route::get('admin/prospectos-productores/{prospecto}/edit', [ProspectoProductorController::class, 'edit'])->name('prospectos-productores.edit');
    Route::put('admin/prospectos-productores/{prospecto}', [ProspectoProductorController::class, 'update'])->name('prospectos-productores.update');
    Route::post('admin/prospectos-productores/{prospecto}/validate', [ProspectoProductorController::class, 'validateProspecto'])->name('prospectos-productores.validate');
    Route::post('admin/prospectos-productores/{prospecto}/create-producer', [ProspectoProductorController::class, 'createProducer'])->name('prospectos-productores.create-producer');
    Route::get('field-visits', [FieldVisitController::class, 'index'])->name('field-visits.index');
    Route::post('field-visits', [FieldVisitController::class, 'store'])->name('field-visits.store');

    // Field Management Module (Contratistas, cuadrillas, trabajadores, credenciales, campos)
    Route::prefix('field-management')->name('field-management.')->group(function () {
        Route::get('/', [FieldManagementController::class, 'index'])->name('index');
        Route::get('/sync', [FieldManagementController::class, 'apiSync'])->name('sync');

        Route::post('/contractors', [FieldManagementController::class, 'storeContractor'])->name('contractors.store');
        Route::put('/contractors/{contractor}', [FieldManagementController::class, 'updateContractor'])->name('contractors.update');
        Route::delete('/contractors/{contractor}', [FieldManagementController::class, 'destroyContractor'])->name('contractors.destroy');

        Route::post('/crews', [FieldManagementController::class, 'storeCrew'])->name('crews.store');
        Route::put('/crews/{crew}', [FieldManagementController::class, 'updateCrew'])->name('crews.update');
        Route::delete('/crews/{crew}', [FieldManagementController::class, 'destroyCrew'])->name('crews.destroy');

        Route::post('/workers', [FieldManagementController::class, 'storeWorker'])->name('workers.store');
        Route::put('/workers/{worker}', [FieldManagementController::class, 'updateWorker'])->name('workers.update');
        Route::delete('/workers/{worker}', [FieldManagementController::class, 'destroyWorker'])->name('workers.destroy');

        Route::post('/credentials', [FieldManagementController::class, 'storeCredential'])->name('credentials.store');
        Route::put('/credentials/{credential}', [FieldManagementController::class, 'updateCredential'])->name('credentials.update');
        Route::delete('/credentials/{credential}', [FieldManagementController::class, 'destroyCredential'])->name('credentials.destroy');
        Route::post('/credentials/assign', [FieldManagementController::class, 'assignCredential'])->name('credentials.assign');

        Route::post('/fields', [FieldManagementController::class, 'storeField'])->name('fields.store');
        Route::put('/fields/{field}', [FieldManagementController::class, 'updateField'])->name('fields.update');
        Route::delete('/fields/{field}', [FieldManagementController::class, 'destroyField'])->name('fields.destroy');

        Route::post('/blocks', [FieldManagementController::class, 'storeBlock'])->name('blocks.store');
        Route::put('/blocks/{block}', [FieldManagementController::class, 'updateBlock'])->name('blocks.update');
        Route::delete('/blocks/{block}', [FieldManagementController::class, 'destroyBlock'])->name('blocks.destroy');

        Route::post('/fruit-configs', [FieldManagementController::class, 'storeFruitConfig'])->name('fruit-configs.store');
        Route::put('/fruit-configs/{fruitConfig}', [FieldManagementController::class, 'updateFruitConfig'])->name('fruit-configs.update');
        Route::delete('/fruit-configs/{fruitConfig}', [FieldManagementController::class, 'destroyFruitConfig'])->name('fruit-configs.destroy');
    });

    // Processed Fruit Quality Control Routes
    Route::get('processed-fruit-quality', [App\Http\Controllers\ProcessedFruitQualityController::class, 'index'])->name('processed-fruit-quality.index');
    Route::post('processed-fruit-quality/quality', [App\Http\Controllers\ProcessedFruitQualityController::class, 'storeQuality'])->name('processed-fruit-quality.storeQuality');
    Route::put('processed-fruit-quality/quality/{quality}', [App\Http\Controllers\ProcessedFruitQualityController::class, 'updateQuality'])->name('processed-fruit-quality.updateQuality');
    Route::post('processed-fruit-quality/detail', [App\Http\Controllers\ProcessedFruitQualityController::class, 'storeDetail'])->name('processed-fruit-quality.storeDetail');
    Route::patch('processed-fruit-quality/{quality}/tolerance', [App\Http\Controllers\ProcessedFruitQualityController::class, 'updateToleranceLabel'])->name('processed-fruit-quality.updateTolerance');
    Route::patch('processed-fruit-quality/{quality}/status', [App\Http\Controllers\ProcessedFruitQualityController::class, 'updateStatus'])->name('processed-fruit-quality.updateStatus');
    Route::get('processed-fruit-quality/{proceso}/quality', [App\Http\Controllers\ProcessedFruitQualityController::class, 'getQuality'])->name('processed-fruit-quality.getQuality');
    Route::get('processed-fruit-quality/{proceso}/details', [App\Http\Controllers\ProcessedFruitQualityController::class, 'getDetails'])->name('processed-fruit-quality.getDetails');
    Route::get('processed-fruit-quality/export', [App\Http\Controllers\ProcessedFruitQualityController::class, 'export'])->name('processed-fruit-quality.export');
    Route::get('processed-fruit-quality/{proceso}/report', [App\Http\Controllers\ProcessedFruitQualityController::class, 'generateReport'])->name('processed-fruit-quality.generate-report');
    Route::get('processed-fruit-quality/{proceso}/report/preview', [App\Http\Controllers\ProcessedFruitQualityController::class, 'previewReport'])->name('processed-fruit-quality.preview-report');
    Route::get('processed-fruit-quality/{proceso}/report/consolidated', [App\Http\Controllers\ProcessedFruitQualityController::class, 'consolidatedReport'])->name('processed-fruit-quality.consolidated-report');

    Route::post('producers/{producer}/agronomists', [App\Http\Controllers\ProducerAgronomistController::class, 'store'])->name('producers.agronomists.store');
    Route::delete('producers/{producer}/agronomists', [App\Http\Controllers\ProducerAgronomistController::class, 'destroy'])->name('producers.agronomists.destroy');
    Route::get('agronomists', [App\Http\Controllers\ProducerAgronomistController::class, 'index'])->name('agronomists.index');

    Route::resource('calidad', App\Http\Controllers\CalidadController::class);
    Route::post('calidad/{calidad}/detalles', [App\Http\Controllers\DetalleController::class, 'store'])->name('calidad.detalles.store');

    // Photo Upload Routes
    Route::post('calidad/{calidad}/photos', [App\Http\Controllers\QualityControlPhotoController::class, 'store'])->name('quality-control-photos.store');
    Route::delete('quality-control-photos/{photo}', [App\Http\Controllers\QualityControlPhotoController::class, 'destroy'])->name('quality-control-photos.destroy');

    // Service Module Routes
    Route::resource('services', App\Http\Controllers\ServiceController::class)->names('services');
    Route::get('services/{service}/dashboard', [App\Http\Controllers\ServiceController::class, 'dashboard'])->name('services.dashboard');
    Route::post('services/{service}/attach-user', [App\Http\Controllers\ServiceController::class, 'attachUser'])->name('services.attachUser');
    Route::delete('services/{service}/detach-user/{user}', [App\Http\Controllers\ServiceController::class, 'detachUser'])->name('services.detachUser');
    Route::get('services/{service}/producers', [App\Http\Controllers\ServiceController::class, 'getServiceProducers'])->name('services.getServiceProducers');

    // Documentation Module Routes Sin dobles rutas
    Route::resource('continents', App\Http\Controllers\ContinentController::class)->names('continents');
    Route::resource('countries', App\Http\Controllers\CountryController::class)->names('countries');
    Route::resource('authorization-types', App\Http\Controllers\AuthorizationTypeController::class)->names('authorization-types');
    Route::resource('certifying-houses', App\Http\Controllers\CertifyingHouseController::class)->names('certifying-houses');
    Route::resource('certificate-types', App\Http\Controllers\CertificateTypeController::class)->names('certificate-types');
    Route::resource('producer-certifications', App\Http\Controllers\ProducerCertificationController::class)->except(['update', 'show'])->names('producer-certifications');
    Route::post('producer-certifications/{certification}', [App\Http\Controllers\ProducerCertificationController::class, 'update'])->name('producer-certifications.update');
    Route::get('producer-certifications/{producer}/show', [App\Http\Controllers\ProducerCertificationController::class, 'show'])->name('producer-certifications.show');
    Route::get('producer-certifications/{document}/download', [App\Http\Controllers\ProducerCertificationController::class, 'downloadOtherDocument'])->name('producer-certifications.downloadOtherDocument');
    Route::get('especies/{especie}/variedades', [App\Http\Controllers\MarketController::class, 'getVariedadesByEspecie'])->name('especies.variedades');
    Route::get('especies/{especie}/markets', [App\Http\Controllers\MarketController::class, 'getMarketsByEspecie'])->name('especies.markets'); // New route
    Route::resource('markets', App\Http\Controllers\MarketController::class)->names('markets');

    // SAG Module Routes
    Route::get('sag', [App\Http\Controllers\SagController::class, 'index'])->name('sag.index');
    Route::get('sag/export', [App\Http\Controllers\SagController::class, 'export'])->name('sag.export');
    Route::get('sag/sdp-assignments', [App\Http\Controllers\SagSdpAssignmentController::class, 'index'])->name('sag.sdp-assignments.index');
    Route::get('sag/sdp-assignments/sdp', [App\Http\Controllers\SagSdpAssignmentController::class, 'fetchSdp'])->name('sag.sdp-assignments.sdp');
    Route::get('sag/sdp-assignments/{rut}/data', [App\Http\Controllers\SagSdpAssignmentController::class, 'data'])->name('sag.sdp-assignments.data');
    Route::post('sag/sdp-assignments/{rut}', [App\Http\Controllers\SagSdpAssignmentController::class, 'store'])->name('sag.sdp-assignments.store');
    Route::get('sag/sdp-assignments/{rut}', [App\Http\Controllers\SagSdpAssignmentController::class, 'show'])->name('sag.sdp-assignments.show');
    Route::get('sag/{rut}', [App\Http\Controllers\SagController::class, 'show'])->name('sag.show');
    Route::post('sag/update-country-status', [App\Http\Controllers\SagController::class, 'updateCountryAuthorizationStatus'])->name('sag.updateCountryStatus'); // New route
    Route::post('sag/certifications/upload', [App\Http\Controllers\SagController::class, 'uploadCertification'])->name('sag.certifications.upload'); // New route
    Route::get('sag/certifications/{certification}/download', [App\Http\Controllers\SagController::class, 'downloadCertification'])->name('sag.certifications.download'); // New route
    Route::delete('sag/certifications/{certification}', [App\Http\Controllers\SagController::class, 'destroyCertification'])->name('sag.certifications.destroy');
    Route::post('sag/certifications/{certification}/active', [App\Http\Controllers\SagController::class, 'setCertificationActive'])->name('sag.certifications.setActive');

    // SDP Sites (Sitios de Plantación) Maintainer
    Route::resource('sdp-sites', App\Http\Controllers\SdpSiteController::class)->names('sdp-sites');

    Route::get('/mrl-samples', [App\Http\Controllers\MrlSampleController::class, 'index'])->name('mrl-samples.index');
    Route::get('/mrl-samples/create', [App\Http\Controllers\MrlSampleController::class, 'create'])->name('mrl-samples.create');
    Route::post('/mrl-samples', [App\Http\Controllers\MrlSampleController::class, 'store'])->name('mrl-samples.store');

    Route::get('/api/variedades-by-especie/{especieId}', [App\Http\Controllers\MrlSampleController::class, 'getVariedadesByEspecie'])->name('api.variedades-by-especie');
    Route::get('/api/csgs-by-rut/{rut}', [App\Http\Controllers\MrlSampleController::class, 'getCsgsByRut'])->name('api.csgs-by-rut');

    Route::resource('contracts', App\Http\Controllers\ContractController::class)
        ->except(['show'])
        ->names('contracts');
    Route::get('/contract/export', [App\Http\Controllers\ContractController::class, 'export'])->name('contracts.export');
    Route::get('contracts/producer-flow', [ContractProducerFlowController::class, 'index'])->name('contracts.producer-flow');
    Route::post('contracts/producer-flow/check-rut', [ContractProducerFlowController::class, 'checkRut'])->name('contracts.producer-flow.check-rut');
    Route::post('contracts/producer-flow/activate', [ContractProducerFlowController::class, 'activate'])->name('contracts.producer-flow.activate');
    Route::get('contracts/producer-flow/sag', [ContractProducerFlowController::class, 'fetchSag'])->name('contracts.producer-flow.sag');
    Route::get('contracts/producer-flow/sdp', [ContractProducerFlowController::class, 'fetchSdp'])->name('contracts.producer-flow.sdp');
    Route::post('contracts/producer-flow/sdp/sync', [ContractProducerFlowController::class, 'syncSdp'])->name('contracts.producer-flow.sdp.sync');
    Route::post('contracts/producer-flow/sag/store', [ContractProducerFlowController::class, 'storeSag'])->name('contracts.producer-flow.sag.store');
    Route::post('contracts/producer-flow/sqlsrv/check', [ContractProducerFlowController::class, 'sqlsrvCheck'])->name('contracts.producer-flow.sqlsrv.check');
    Route::post('contracts/producer-flow/sqlsrv/create', [ContractProducerFlowController::class, 'sqlsrvCreate'])->name('contracts.producer-flow.sqlsrv.create');
    Route::get('validaciones/recepciones-sin-contrato', [ValidacionesController::class, 'recepcionesSinContrato'])->name('validaciones.recepciones-sin-contrato');

    Route::get('reporteria/calidad', [ReporteriaController::class, 'index'])->name('reporteria.calidad');
    Route::get('reporteria/export-consolidated', [ReporteriaController::class, 'exportConsolidated'])->name('reporteria.export.consolidated');

    Route::get('login-activity', [App\Http\Controllers\LoginActivityController::class, 'index'])->name('login-activity.index');
    Route::get('notifications', [App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [App\Http\Controllers\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('notifications/read-all', [App\Http\Controllers\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Weekly Harvest Estimates
    Route::resource('weekly-harvest-estimates', App\Http\Controllers\WeeklyHarvestEstimateController::class)->names('weekly-harvest-estimates');
    Route::post('weekly-harvest-estimates/import', [App\Http\Controllers\WeeklyHarvestEstimateController::class, 'import'])->name('weekly-harvest-estimates.import');
    Route::get('/api/producers/{producer}/agronomists', [App\Http\Controllers\WeeklyHarvestEstimateController::class, 'getProducerAgronomists'])->name('api.producer-agronomists');

    // Estimations (versioned)
    Route::prefix('estimations')->name('estimations.')->group(function () {
        Route::get('/', [App\Http\Controllers\EstimationVersionController::class, 'index'])->name('index');
        Route::get('maintainers', [App\Http\Controllers\EstimationMaintainerController::class, 'index'])->name('maintainers');
        Route::post('upload', [App\Http\Controllers\EstimationVersionController::class, 'upload'])->name('upload');
        Route::get('template', [App\Http\Controllers\EstimationVersionController::class, 'downloadTemplate'])->name('template');
        Route::get('{estimation_version}/download', [App\Http\Controllers\EstimationVersionController::class, 'downloadVersion'])->name('download');
        Route::post('{estimation_version}/clone', [App\Http\Controllers\EstimationVersionController::class, 'clone'])->name('clone');
        Route::patch('{estimation_version}/rows/{estimation_row}', [App\Http\Controllers\EstimationRowController::class, 'update'])->name('rows.update');

        Route::get('seasons', [App\Http\Controllers\EstimationSeasonController::class, 'index'])->name('seasons.index');
        Route::post('seasons', [App\Http\Controllers\EstimationSeasonController::class, 'store'])->name('seasons.store');
        Route::patch('seasons/{estimation_season}', [App\Http\Controllers\EstimationSeasonController::class, 'update'])->name('seasons.update');
        Route::delete('seasons/{estimation_season}', [App\Http\Controllers\EstimationSeasonController::class, 'destroy'])->name('seasons.destroy');

        Route::post('seasons/{estimation_season}/weeks', [App\Http\Controllers\EstimationWeekController::class, 'store'])->name('weeks.store');
        Route::patch('weeks/{estimation_week}', [App\Http\Controllers\EstimationWeekController::class, 'update'])->name('weeks.update');
        Route::delete('weeks/{estimation_week}', [App\Http\Controllers\EstimationWeekController::class, 'destroy'])->name('weeks.destroy');

        Route::get('types', [App\Http\Controllers\EstimationTypeController::class, 'index'])->name('types.index');
        Route::post('types', [App\Http\Controllers\EstimationTypeController::class, 'store'])->name('types.store');
        Route::patch('types/{estimation_type}', [App\Http\Controllers\EstimationTypeController::class, 'update'])->name('types.update');
        Route::delete('types/{estimation_type}', [App\Http\Controllers\EstimationTypeController::class, 'destroy'])->name('types.destroy');

        Route::get('statuses', [App\Http\Controllers\EstimationStatusController::class, 'index'])->name('statuses.index');
        Route::post('statuses', [App\Http\Controllers\EstimationStatusController::class, 'store'])->name('statuses.store');
        Route::patch('statuses/{estimation_status}', [App\Http\Controllers\EstimationStatusController::class, 'update'])->name('statuses.update');
        Route::delete('statuses/{estimation_status}', [App\Http\Controllers\EstimationStatusController::class, 'destroy'])->name('statuses.destroy');

        Route::prefix('bisemanal')->name('biweekly.')->group(function () {
            Route::get('/', [App\Http\Controllers\EstimationBiweeklyVersionController::class, 'index'])->name('index');
            Route::post('upload', [App\Http\Controllers\EstimationBiweeklyVersionController::class, 'upload'])->name('upload');
            Route::patch('{estimation_biweekly_version}/rows/{estimation_biweekly_row}', [App\Http\Controllers\EstimationBiweeklyRowController::class, 'update'])->name('rows.update');
            Route::get('{estimation_biweekly_version}/download', [App\Http\Controllers\EstimationBiweeklyVersionController::class, 'downloadVersion'])->name('download');
            Route::get('{estimation_biweekly_version}', [App\Http\Controllers\EstimationBiweeklyVersionController::class, 'show'])->name('show');
        });

        Route::get('{estimation_version}', [App\Http\Controllers\EstimationVersionController::class, 'show'])->name('show');
    });

    // Planificación de Proceso (Packing)
    Route::prefix('planning')->name('planning.')->group(function () {
        Route::get('fruit-flow', [App\Http\Controllers\Planning\FruitFlowController::class, 'index'])->name('fruit-flow.index');
        Route::get('fruit-inventory', [App\Http\Controllers\Planning\FruitInventoryController::class, 'index'])->name('fruit-inventory.index');
        Route::get('service-estimations', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'index'])->name('service-estimations.index');
        Route::post('service-estimations', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'store'])->name('service-estimations.store');
        Route::patch('service-estimations/{estimation_biweekly_version}/rows/{estimation_biweekly_row}', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'updateRow'])->name('service-estimations.rows.update');
        Route::delete('service-estimations/{estimation_biweekly_version}/rows/{estimation_biweekly_row}', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'destroyRow'])->name('service-estimations.rows.destroy');
        Route::delete('service-estimations/{estimation_biweekly_version}', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'destroy'])->name('service-estimations.destroy');
        Route::get('service-estimations/{estimation_biweekly_version}', [App\Http\Controllers\Planning\ServiceEstimationController::class, 'show'])->name('service-estimations.show');

        // Plan semanal (multi-día)
        Route::get('batches', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'index'])->name('batches.index');
        Route::get('batches/create', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'create'])->name('batches.create');
        Route::get('batches/estimation-species', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'estimationSpecies'])->name('batches.estimation-species');
        Route::post('batches', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'store'])->name('batches.store');
        Route::get('batches/{batch}', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'show'])->name('batches.show');
        Route::post('batches/{batch}/generate', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'generate'])->name('batches.generate');
        Route::post('batches/{batch}/confirm', [App\Http\Controllers\Planning\PackingProcessBatchController::class, 'confirm'])->name('batches.confirm');

        Route::get('processes', [App\Http\Controllers\Planning\PackingProcessController::class, 'index'])->name('processes.index');
        Route::get('processes/create', [App\Http\Controllers\Planning\PackingProcessController::class, 'create'])->name('processes.create');
        Route::get('processes/next-numproceso', [App\Http\Controllers\Planning\PackingProcessController::class, 'nextNumproceso'])->name('processes.next-numproceso');
        Route::post('processes', [App\Http\Controllers\Planning\PackingProcessController::class, 'store'])->name('processes.store');
        Route::get('processes/{process}', [App\Http\Controllers\Planning\PackingProcessController::class, 'show'])->name('processes.show');

        Route::post('processes/{process}/generate', [App\Http\Controllers\Planning\PackingProcessController::class, 'generate'])->name('processes.generate');
        Route::patch('processes/{process}/lots', [App\Http\Controllers\Planning\PackingProcessController::class, 'updateLots'])->name('processes.lots.update');
        Route::patch('processes/line-order', [App\Http\Controllers\Planning\PackingProcessController::class, 'updateLineOrder'])->name('processes.line-order.update');
        Route::delete('processes/{process}', [App\Http\Controllers\Planning\PackingProcessController::class, 'destroy'])->name('processes.destroy');
        Route::post('processes/{process}/confirm', [App\Http\Controllers\Planning\PackingProcessController::class, 'confirm'])->name('processes.confirm');
        Route::get('processes/{process}/instruction', [App\Http\Controllers\Planning\PackingProcessController::class, 'instruction'])->name('processes.instruction');
        Route::get('processes/{process}/instruction/edit', [App\Http\Controllers\Planning\PackingProcessController::class, 'instructionEdit'])->name('processes.instruction.edit');
        Route::post('processes/{process}/instruction/edit', [App\Http\Controllers\Planning\PackingProcessController::class, 'instructionUpdate'])->name('processes.instruction.update');
        Route::post('processes/{process}/instruction/baseline', [App\Http\Controllers\Planning\PackingProcessController::class, 'instructionBaseline'])->name('processes.instruction.baseline');
        Route::post('processes/{process}/instruction/publish', [App\Http\Controllers\Planning\PackingProcessController::class, 'instructionPublish'])->name('processes.instruction.publish');
        Route::get('processes/{process}/instruction/editor', [App\Http\Controllers\Planning\PackingProcessController::class, 'instructionEditorBlade'])->name('processes.instruction.editor');
        Route::get('sag-labels', [App\Http\Controllers\Planning\SagLabelController::class, 'index'])->name('sag-labels.index');
        Route::post('sag-labels/{process}/send', [App\Http\Controllers\Planning\SagLabelController::class, 'send'])->name('sag-labels.send');

        // Vista operacional por línea (todos los procesos del día/turno en una línea).
        Route::get('lines/{packingLine}/day', [App\Http\Controllers\Planning\LineDayController::class, 'show'])->name('lines.day');

        // Monitoreo operacional (cámaras/líneas): anterior · actual · siguiente + bins descontados.
        Route::get('cameras', [App\Http\Controllers\Planning\PackingLineMonitorController::class, 'index'])->name('cameras.index');
        Route::post('cameras/bind-sqlsrv', [App\Http\Controllers\Planning\PackingLineMonitorController::class, 'bindSqlsrvProcess'])->name('cameras.bind-sqlsrv');
        Route::get('cameras/live', [App\Http\Controllers\Planning\PackingLineMonitorController::class, 'live'])->name('cameras.live');

        Route::get('packaging/search', [App\Http\Controllers\Planning\PackagingController::class, 'search'])->name('packaging.search');
        Route::get('packaging/suggestions', [App\Http\Controllers\Planning\PackagingSuggestionsController::class, 'forReception'])->name('packaging.suggestions');

        // Curvas de calidad (helpers UI)
        Route::post('quality/size-distribution', [App\Http\Controllers\Planning\QualityCurveController::class, 'sizeDistribution'])
            ->name('quality.size-distribution');

        // Settings (CRUD básico)
        Route::get('settings/lines', [App\Http\Controllers\Planning\Settings\PackingLineController::class, 'index'])->name('settings.lines.index');
        Route::post('settings/lines', [App\Http\Controllers\Planning\Settings\PackingLineController::class, 'store'])->name('settings.lines.store');
        Route::patch('settings/lines/{packingLine}', [App\Http\Controllers\Planning\Settings\PackingLineController::class, 'update'])->name('settings.lines.update');

        Route::get('settings/shifts', [App\Http\Controllers\Planning\Settings\ShiftController::class, 'index'])->name('settings.shifts.index');
        Route::post('settings/shifts', [App\Http\Controllers\Planning\Settings\ShiftController::class, 'store'])->name('settings.shifts.store');
        Route::patch('settings/shifts/{shift}', [App\Http\Controllers\Planning\Settings\ShiftController::class, 'update'])->name('settings.shifts.update');

        Route::get('settings/capacities', [App\Http\Controllers\Planning\Settings\LineCapacityController::class, 'index'])->name('settings.capacities.index');
        Route::post('settings/capacities', [App\Http\Controllers\Planning\Settings\LineCapacityController::class, 'store'])->name('settings.capacities.store');
        Route::patch('settings/capacities/{lineCapacity}', [App\Http\Controllers\Planning\Settings\LineCapacityController::class, 'update'])->name('settings.capacities.update');

        // Configuración · Matriz Embalajes (carozos) - mantenible en la app
        Route::get('settings/packaging-matrix', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'index'])->name('settings.packaging-matrix.index');
        Route::post('settings/packaging-matrix', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'store'])->name('settings.packaging-matrix.store');
        Route::patch('settings/packaging-matrix/{rule}', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'update'])->name('settings.packaging-matrix.update');
        Route::delete('settings/packaging-matrix/{rule}', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'destroy'])->name('settings.packaging-matrix.destroy');
        Route::post('settings/packaging-matrix/import-csv', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'importCsv'])->name('settings.packaging-matrix.import');
        Route::post('settings/packaging-matrix/import-upload', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'importUpload'])->name('settings.packaging-matrix.import-upload');
        Route::get('settings/packaging-matrix/export-csv', [App\Http\Controllers\Planning\Settings\PackagingMatrixController::class, 'exportCsv'])->name('settings.packaging-matrix.export');
    });

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', [App\Http\Controllers\Inventory\DashboardController::class, 'index'])->name('dashboard');
        Route::get('stocks', [App\Http\Controllers\Inventory\StockController::class, 'index'])->name('stocks.index');
        Route::get('stocks/export', [App\Http\Controllers\Inventory\StockController::class, 'export'])->name('stocks.export');

        Route::get('materials', [App\Http\Controllers\Inventory\MaterialController::class, 'index'])->name('materials.index');
        Route::post('materials', [App\Http\Controllers\Inventory\MaterialController::class, 'store'])->name('materials.store');
        Route::patch('materials/{material}', [App\Http\Controllers\Inventory\MaterialController::class, 'update'])->name('materials.update');
        Route::post('materials/sync-sap', [App\Http\Controllers\Inventory\MaterialController::class, 'syncSap'])->name('materials.sync-sap');
        Route::post('materials/sync-central-stock', [App\Http\Controllers\Inventory\MaterialController::class, 'syncCentralStock'])->name('materials.sync-central-stock');
        Route::get('materials/template', [App\Http\Controllers\Inventory\MaterialController::class, 'downloadTemplate'])->name('materials.template');
        Route::post('materials/import-csv', [App\Http\Controllers\Inventory\MaterialController::class, 'importCsv'])->name('materials.import-csv');

        Route::get('locations', [App\Http\Controllers\Inventory\LocationController::class, 'index'])->name('locations.index');
        Route::post('locations', [App\Http\Controllers\Inventory\LocationController::class, 'store'])->name('locations.store');
        Route::patch('locations/{location}', [App\Http\Controllers\Inventory\LocationController::class, 'update'])->name('locations.update');

        Route::get('packagings', [App\Http\Controllers\Inventory\PackagingController::class, 'index'])->name('packagings.index');
        Route::patch('packagings/{packaging}', [App\Http\Controllers\Inventory\PackagingController::class, 'update'])->name('packagings.update');
        Route::post('packagings/sync-sqlsrv', [App\Http\Controllers\Inventory\PackagingController::class, 'sync'])->name('packagings.sync-sqlsrv');

        Route::get('labels', [App\Http\Controllers\Inventory\LabelController::class, 'index'])->name('labels.index');
        Route::post('labels', [App\Http\Controllers\Inventory\LabelController::class, 'store'])->name('labels.store');
        Route::patch('labels/{label}', [App\Http\Controllers\Inventory\LabelController::class, 'update'])->name('labels.update');
        Route::delete('labels/{label}', [App\Http\Controllers\Inventory\LabelController::class, 'destroy'])->name('labels.destroy');

        Route::get('movements', [App\Http\Controllers\Inventory\MovementController::class, 'index'])->name('movements.index');
        Route::get('movements/stock-reference', [App\Http\Controllers\Inventory\MovementController::class, 'stockReference'])->name('movements.stock-reference');
        Route::post('movements', [App\Http\Controllers\Inventory\MovementController::class, 'store'])->name('movements.store');
        Route::post('movements/{movement}/apply', [App\Http\Controllers\Inventory\MovementController::class, 'apply'])->name('movements.apply');
        Route::post('movements/{movement}/confirm', [App\Http\Controllers\Inventory\MovementController::class, 'confirm'])->name('movements.confirm');
        Route::post('movements/{movement}/reject', [App\Http\Controllers\Inventory\MovementController::class, 'reject'])->name('movements.reject');

        Route::get('logistic-units', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'index'])->name('logistic-units.index');
        Route::post('logistic-units', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'store'])->name('logistic-units.store');
        Route::get('logistic-units/by-code/{code}', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'showByCode'])->name('logistic-units.by-code');
        Route::get('logistic-units/available-for-sheet', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'availableForSheet'])->name('logistic-units.available-for-sheet');
        Route::get('logistic-units/print-lot/{lotCode}', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'printLot'])->name('logistic-units.print-lot');
        Route::get('logistic-units/{logisticUnit}', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'show'])->name('logistic-units.show');
        Route::post('logistic-units/{logisticUnit}/relocate', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'relocate'])->name('logistic-units.relocate');
        Route::post('logistic-units/{logisticUnit}/split', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'split'])->name('logistic-units.split');
        Route::post('logistic-units/{logisticUnit}/reverse-production', [App\Http\Controllers\Inventory\TransformationController::class, 'reverse'])->name('logistic-units.reverse-production');
        Route::post('logistic-units/{logisticUnit}/reverse-consumption', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'reverseConsumption'])->name('logistic-units.reverse-consumption');
        Route::post('logistic-units/positions/{stockPosition}/transfer', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'transferPosition'])->name('logistic-units.transfer-position');
        Route::post('logistic-units/bulk-spatial', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'bulkSpatialUpdate'])->name('logistic-units.bulk-spatial');
        Route::put('logistic-units/{logisticUnit}', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'update'])->name('logistic-units.update');
        Route::delete('logistic-units/{logisticUnit}', [App\Http\Controllers\Inventory\LogisticUnitController::class, 'destroy'])->name('logistic-units.destroy');

        Route::post('scans/resolve', [App\Http\Controllers\Inventory\ScanController::class, 'resolve'])->name('scans.resolve');
        Route::post('scans/session/start', [App\Http\Controllers\Inventory\ScanController::class, 'startSession'])->name('scans.session.start');
        Route::post('scans/session/close', [App\Http\Controllers\Inventory\ScanController::class, 'closeSession'])->name('scans.session.close');

        Route::get('workflows/scan', [App\Http\Controllers\Inventory\WorkflowController::class, 'index'])->name('workflows.scan');
        Route::get('workflows/transfer-reference', [App\Http\Controllers\Inventory\WorkflowController::class, 'transferReference'])->name('workflows.transfer-reference');
        Route::get('workflows/lpn-search', [App\Http\Controllers\Inventory\WorkflowController::class, 'lpnSearch'])->name('workflows.lpn-search');
        Route::get('workflows/waste-reference', [App\Http\Controllers\Inventory\WorkflowController::class, 'wasteReference'])->name('workflows.waste-reference');
        Route::post('workflows/transfer-scan', [App\Http\Controllers\Inventory\WorkflowController::class, 'transfer'])->name('workflows.transfer');
        Route::post('workflows/waste-scan', [App\Http\Controllers\Inventory\WorkflowController::class, 'waste'])->name('workflows.waste');
        Route::post('transformation/check-availability', [App\Http\Controllers\Inventory\TransformationController::class, 'checkAvailability'])->name('transformation.check-availability');
        Route::post('transformation', [App\Http\Controllers\Inventory\TransformationController::class, 'store'])->name('transformation.store');
        Route::get('transformation/pending', [App\Http\Controllers\Inventory\PendingTransformationController::class, 'index'])->name('transformation.pending');
        Route::post('transformation/pending/process', [App\Http\Controllers\Inventory\PendingTransformationController::class, 'store'])->name('transformation.pending.process');

        Route::get('waste/{wasteRecord}/act-pdf', [App\Http\Controllers\Inventory\WasteController::class, 'pdfAct'])->name('waste.act-pdf');
        Route::get('waste/{wasteRecord}', [App\Http\Controllers\Inventory\WasteController::class, 'show'])->name('waste.show');
        Route::post('waste/{wasteRecord}/review', [App\Http\Controllers\Inventory\WasteController::class, 'review'])->name('waste.review');
        Route::post('waste/{wasteRecord}/send-to-quarantine', [App\Http\Controllers\Inventory\WasteController::class, 'sendToQuarantine'])->name('waste.send-to-quarantine');
        Route::post('waste/{wasteRecord}/dispose', [App\Http\Controllers\Inventory\WasteController::class, 'dispose'])->name('waste.dispose');
        Route::get('waste', [App\Http\Controllers\Inventory\WasteController::class, 'index'])->name('waste.index');

        Route::get('ledger/verify', [App\Http\Controllers\Inventory\LedgerController::class, 'verify'])->name('ledger.verify');
        Route::get('traceability-report', [App\Http\Controllers\Inventory\TraceabilityReportController::class, 'index'])->name('traceability-report.index');
        Route::get('planning-simulator', [App\Http\Controllers\Inventory\PlanningSimulatorController::class, 'index'])->name('planning-simulator.index');
        Route::get('guide', [App\Http\Controllers\Inventory\GuideController::class, 'index'])->name('guide');

        // Solicitudes de Materiales
        Route::get('material-requests/export-excel', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'exportExcel'])->name('material-requests.export-excel');
        Route::resource('material-requests', App\Http\Controllers\Inventory\MaterialRequestController::class)->only(['index', 'create', 'store', 'show'])->names('material-requests');
        Route::patch('material-requests/{material_request}/status', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'updateStatus'])->name('material-requests.update-status');
        Route::patch('material-requests/{material_request}/items/{item}', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'updateItemQuantity'])->name('material-requests.update-item-quantity');
        Route::post('material-requests/{material_request}/generate-transfer', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'generateTransfer'])->name('material-requests.generate-transfer');

        // Devoluciones
        Route::resource('returns', App\Http\Controllers\Inventory\ReturnController::class)->only(['index', 'create', 'store'])->names('returns');
        Route::patch('returns/{return}/status', [App\Http\Controllers\Inventory\ReturnController::class, 'updateStatus'])->name('returns.update-status');
        Route::post('returns/{return}/generate-transfer', [App\Http\Controllers\Inventory\ReturnController::class, 'generateTransfer'])->name('returns.generate-transfer');
        Route::get('person-deliveries/export-excel', [App\Http\Controllers\Inventory\PersonDeliveryController::class, 'exportExcel'])->name('person-deliveries.export-excel');
        Route::get('person-deliveries/returns', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'index'])->name('person-deliveries.returns.index');
        Route::get('person-deliveries/returns/export-excel', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'exportExcel'])->name('person-deliveries.returns.export-excel');
        Route::get('person-deliveries/returns/create', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'create'])->name('person-deliveries.returns.create');
        Route::get('person-deliveries/returns/person/{personal}/items', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'personItems'])->name('person-deliveries.returns.person-items');
        Route::post('person-deliveries/returns', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'store'])->name('person-deliveries.returns.store');
        Route::get('person-deliveries/returns/{person_delivery_return}', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'show'])->name('person-deliveries.returns.show');
        Route::get('person-deliveries/returns/{person_delivery_return}/pdf', [App\Http\Controllers\Inventory\PersonDeliveryReturnController::class, 'pdf'])->name('person-deliveries.returns.pdf');
        Route::get('person-deliveries/{person_delivery}/pdf', [App\Http\Controllers\Inventory\PersonDeliveryController::class, 'pdf'])->name('person-deliveries.pdf');
        Route::post('person-deliveries/{person_delivery}/reverse', [App\Http\Controllers\Inventory\PersonDeliveryController::class, 'reverse'])->name('person-deliveries.reverse');
        Route::resource('person-deliveries', App\Http\Controllers\Inventory\PersonDeliveryController::class)->only(['index', 'create', 'store', 'show'])->names('person-deliveries');
        Route::post('personal', [App\Http\Controllers\Inventory\PersonalController::class, 'store'])->name('personal.store');

        // Control del pañol (stock y entregas a personas)
        Route::get('panol', [App\Http\Controllers\Inventory\PanolController::class, 'index'])->name('panol.index');
        Route::get('panol/export-excel', [App\Http\Controllers\Inventory\PanolController::class, 'exportExcel'])->name('panol.export-excel');

        // Equipos tecnológicos y actas de entrega
        Route::get('tech-equipment', [App\Http\Controllers\Inventory\TechEquipmentController::class, 'index'])->name('tech-equipment.index');
        Route::post('tech-equipment', [App\Http\Controllers\Inventory\TechEquipmentController::class, 'store'])->name('tech-equipment.store');
        Route::patch('tech-equipment/{techEquipment}', [App\Http\Controllers\Inventory\TechEquipmentController::class, 'update'])->name('tech-equipment.update');
        Route::get('tech-equipment-deliveries/history', [App\Http\Controllers\Inventory\TechEquipmentDeliveryActController::class, 'history'])->name('tech-equipment-deliveries.history');
        Route::get('tech-equipment-deliveries/{deliveryAct}/pdf', [App\Http\Controllers\Inventory\TechEquipmentDeliveryActController::class, 'pdf'])->name('tech-equipment-deliveries.pdf');
        Route::post('tech-equipment-deliveries/{deliveryAct}/return', [App\Http\Controllers\Inventory\TechEquipmentDeliveryActController::class, 'returnAct'])->name('tech-equipment-deliveries.return');
        Route::resource('tech-equipment-deliveries', App\Http\Controllers\Inventory\TechEquipmentDeliveryActController::class)->only(['index', 'create', 'store'])->names('tech-equipment-deliveries');
        Route::get('tech-equipment-deliveries/{deliveryAct}', [App\Http\Controllers\Inventory\TechEquipmentDeliveryActController::class, 'show'])->name('tech-equipment-deliveries.show');

        Route::get('locations/{location}/users', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'showUsers'])->name('locations.users');
        Route::post('locations/{location}/users', [App\Http\Controllers\Inventory\MaterialRequestController::class, 'syncUsers'])->name('locations.users.sync');

        Route::resource('waste-types', App\Http\Controllers\Inventory\WasteTypeController::class)->only(['index', 'store', 'update'])->names('waste-types');
        // Laravel ya le pone automáticamente los nombres 'waste-types.index', etc.

        Route::get('technical-sheets', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'index'])->name('technical-sheets.index');
        Route::post('technical-sheets', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'store'])->name('technical-sheets.store');
        Route::get('technical-sheets/images/{image}', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'showImage'])->name('technical-sheets.images.show');
        Route::patch('technical-sheets/{technicalSheet}', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'update'])->name('technical-sheets.update');
        Route::post('technical-sheets/{technicalSheet}/clone', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'clone'])->name('technical-sheets.clone');
        Route::post('technical-sheets/sync-packagings', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'syncPackagings'])->name('technical-sheets.sync-packagings');
        Route::get('technical-sheets/template', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'downloadTemplate'])->name('technical-sheets.template');
        Route::post('technical-sheets/import', [App\Http\Controllers\Inventory\TechnicalSheetController::class, 'import'])->name('technical-sheets.import');

        Route::get('productions', [App\Http\Controllers\Inventory\ProductionController::class, 'index'])->name('productions.index');
        Route::post('productions', [App\Http\Controllers\Inventory\ProductionController::class, 'store'])->name('productions.store');
        Route::post('productions/preview', [App\Http\Controllers\Inventory\ProductionController::class, 'preview'])->name('productions.preview');

        Route::get('auto-consumption-folios', [App\Http\Controllers\Inventory\AutoConsumptionFolioController::class, 'index'])->name('auto-consumption-folios.index');
        Route::post('auto-consumption-folios/{folio}/retry', [App\Http\Controllers\Inventory\AutoConsumptionFolioController::class, 'retry'])->name('auto-consumption-folios.retry');

        Route::get('consumption-origins', [App\Http\Controllers\Inventory\ConsumptionOriginController::class, 'index'])->name('consumption-origins.index');
        Route::post('consumption-origins', [App\Http\Controllers\Inventory\ConsumptionOriginController::class, 'store'])->name('consumption-origins.store');
        Route::patch('consumption-origins/{origin}', [App\Http\Controllers\Inventory\ConsumptionOriginController::class, 'update'])->name('consumption-origins.update');
        Route::delete('consumption-origins/{origin}', [App\Http\Controllers\Inventory\ConsumptionOriginController::class, 'destroy'])->name('consumption-origins.destroy');

        Route::get('cost-centers', [App\Http\Controllers\Inventory\CostCenterController::class, 'index'])->name('cost-centers.index');
        Route::post('cost-centers', [App\Http\Controllers\Inventory\CostCenterController::class, 'store'])->name('cost-centers.store');
        Route::patch('cost-centers/{costCenter}', [App\Http\Controllers\Inventory\CostCenterController::class, 'update'])->name('cost-centers.update');
        Route::delete('cost-centers/{costCenter}', [App\Http\Controllers\Inventory\CostCenterController::class, 'destroy'])->name('cost-centers.destroy');
        Route::get('cost-centers/template', [App\Http\Controllers\Inventory\CostCenterController::class, 'downloadTemplate'])->name('cost-centers.template');
        Route::post('cost-centers/import', [App\Http\Controllers\Inventory\CostCenterController::class, 'import'])->name('cost-centers.import');

        Route::get('consumption-reports', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'index'])->name('consumption-reports.index');
        Route::get('consumption-reports/export-csv', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'exportCsv'])->name('consumption-reports.export-csv');
        Route::get('consumption-reports/export-pdf', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'exportPdf'])->name('consumption-reports.export-pdf');

        Route::get('consumption-reports/materiales', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'consumptionByMaterial'])->name('consumption-reports.materiales');
        Route::get('consumption-reports/materiales/export-excel', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'exportMaterialExcel'])->name('consumption-reports.materiales.export-excel');

        Route::post('consumption-reports/auto-consume', [App\Http\Controllers\Inventory\ConsumptionReportController::class, 'runAutoConsume'])->name('consumption-reports.auto-consume');

        Route::get('manual-consumptions', [App\Http\Controllers\Inventory\ManualConsumptionController::class, 'index'])->name('manual-consumptions.index');
        Route::post('manual-consumptions', [App\Http\Controllers\Inventory\ManualConsumptionController::class, 'store'])->name('manual-consumptions.store');
        Route::post('manual-consumptions/{consumption}/retry', [App\Http\Controllers\Inventory\ManualConsumptionController::class, 'retry'])->name('manual-consumptions.retry');

        Route::get('inventory-guide', [App\Http\Controllers\Inventory\InventoryGuideController::class, 'pdf'])->name('inventory-guide.pdf');
    });

    // Prefrío (Pre-Cooling)
    Route::prefix('prefrio')->name('prefrio.')->group(function () {
        Route::get('tipos-procesos', [App\Http\Controllers\PreCooling\TipoProcesoController::class, 'index'])->name('tipos-procesos.index');
        Route::post('tipos-procesos', [App\Http\Controllers\PreCooling\TipoProcesoController::class, 'store'])->name('tipos-procesos.store');
        Route::patch('tipos-procesos/{tipoProceso}', [App\Http\Controllers\PreCooling\TipoProcesoController::class, 'update'])->name('tipos-procesos.update');

        Route::get('tuneles', [App\Http\Controllers\PreCooling\TunelController::class, 'index'])->name('tuneles.index');
        Route::post('tuneles', [App\Http\Controllers\PreCooling\TunelController::class, 'store'])->name('tuneles.store');
        Route::patch('tuneles/{tunel}', [App\Http\Controllers\PreCooling\TunelController::class, 'update'])->name('tuneles.update');

        Route::get('camaras', [App\Http\Controllers\PreCooling\CamaraController::class, 'index'])->name('camaras.index');
        Route::post('camaras', [App\Http\Controllers\PreCooling\CamaraController::class, 'store'])->name('camaras.store');
        Route::patch('camaras/{camara}', [App\Http\Controllers\PreCooling\CamaraController::class, 'update'])->name('camaras.update');

        Route::get('atributos', [App\Http\Controllers\PreCooling\AtributoController::class, 'index'])->name('atributos.index');
        Route::post('atributos', [App\Http\Controllers\PreCooling\AtributoController::class, 'store'])->name('atributos.store');
        Route::patch('atributos/{atributo}', [App\Http\Controllers\PreCooling\AtributoController::class, 'update'])->name('atributos.update');

        Route::get('matriz-tunel', [App\Http\Controllers\PreCooling\MatrizController::class, 'tunel'])->name('matriz.tunel');
        Route::get('matriz-camara', [App\Http\Controllers\PreCooling\MatrizController::class, 'camara'])->name('matriz.camara');
        Route::post('saldos', [App\Http\Controllers\PreCooling\SaldoController::class, 'store'])->name('saldos.store');
        Route::patch('saldos/{saldo}/ubicacion', [App\Http\Controllers\PreCooling\SaldoController::class, 'update'])->name('saldos.update');
        Route::delete('saldos/{saldo}', [App\Http\Controllers\PreCooling\SaldoController::class, 'destroy'])->name('saldos.destroy');

        Route::get('loads', [App\Http\Controllers\PreCooling\LoadsController::class, 'index'])->name('loads.index');
        Route::post('loads', [App\Http\Controllers\PreCooling\LoadController::class, 'store'])->name('loads.store');
        Route::patch('loads/{load}', [App\Http\Controllers\PreCooling\LoadController::class, 'update'])->name('loads.update');
        Route::post('loads/{load}/folios', [App\Http\Controllers\PreCooling\LoadController::class, 'storeFolio'])->name('loads.folios.store');
        Route::delete('loads/{load}/folios/{folio}', [App\Http\Controllers\PreCooling\LoadController::class, 'destroyFolio'])->name('loads.folios.destroy');
        Route::post('loads/{load}/iniciar', [App\Http\Controllers\PreCooling\LoadController::class, 'iniciar'])->name('loads.iniciar');
        Route::post('loads/{load}/registrar-inversion', [App\Http\Controllers\PreCooling\LoadController::class, 'registrarInversion'])->name('loads.registrar-inversion');
        Route::post('loads/{load}/salir', [App\Http\Controllers\PreCooling\LoadController::class, 'salir'])->name('loads.salir');
        Route::post('folios/lookup', [App\Http\Controllers\PreCooling\LoadController::class, 'lookupFolio'])->name('folios.lookup');

        Route::get('dashboard', [App\Http\Controllers\PreCooling\DashboardController::class, 'index'])->name('dashboard.index');
        Route::get('planta', App\Http\Controllers\PreCooling\PlantaController::class)->name('planta');
        Route::get('reportes', [App\Http\Controllers\PreCooling\ReporteController::class, 'index'])->name('reportes.index');
        Route::get('reportes/exportar/{tipo}', [App\Http\Controllers\PreCooling\ReporteController::class, 'exportar'])->name('reportes.exportar');
    });

    // Producer Groups
    Route::resource('producer-groups', App\Http\Controllers\ProducerGroupController::class)->except(['show', 'create'])->names('producer-groups');

    // Detenciones de Máquinas
    Route::prefix('detenciones')->name('detenciones.')->group(function () {
        Route::get('dashboard', [App\Http\Controllers\Detenciones\DashboardController::class, 'index'])->name('dashboard.index');

        Route::get('registros', [App\Http\Controllers\Detenciones\RegistroController::class, 'index'])->name('registros.index');
        Route::post('turnos', [App\Http\Controllers\Detenciones\RegistroController::class, 'storeTurno'])->name('turnos.store');
        Route::patch('turnos/{turno}', [App\Http\Controllers\Detenciones\RegistroController::class, 'closeTurno'])->name('turnos.close');
        Route::post('turnos/{turno}/detenciones', [App\Http\Controllers\Detenciones\RegistroController::class, 'storeDetencion'])->name('turnos.detenciones.store');
        Route::patch('detenciones/{detencion}', [App\Http\Controllers\Detenciones\RegistroController::class, 'updateDetencion'])->name('detenciones.update');
        Route::delete('detenciones/{detencion}', [App\Http\Controllers\Detenciones\RegistroController::class, 'destroyDetencion'])->name('detenciones.destroy');

        Route::get('maquinas', [App\Http\Controllers\Detenciones\MaquinaController::class, 'index'])->name('maquinas.index');
        Route::post('maquinas', [App\Http\Controllers\Detenciones\MaquinaController::class, 'store'])->name('maquinas.store');
        Route::patch('maquinas/{maquina}', [App\Http\Controllers\Detenciones\MaquinaController::class, 'update'])->name('maquinas.update');

        Route::get('motivos', [App\Http\Controllers\Detenciones\MotivoController::class, 'index'])->name('motivos.index');
        Route::post('motivos/tipos', [App\Http\Controllers\Detenciones\MotivoController::class, 'storeTipo'])->name('motivos.tipos.store');
        Route::patch('motivos/tipos/{tipo}', [App\Http\Controllers\Detenciones\MotivoController::class, 'updateTipo'])->name('motivos.tipos.update');
        Route::post('motivos/tipos/{tipo}/causas', [App\Http\Controllers\Detenciones\MotivoController::class, 'storeCausa'])->name('motivos.tipos.causas.store');
        Route::patch('motivos/causas/{causa}', [App\Http\Controllers\Detenciones\MotivoController::class, 'updateCausa'])->name('motivos.causas.update');
    });

    // Integrations Module
    require __DIR__.'/integrations.php';
});

require __DIR__.'/auth.php';


