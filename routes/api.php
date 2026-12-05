<?php

use App\Http\Controllers\Api\V1\Ai\AiModelDestroyController;
use App\Http\Controllers\Api\V1\Ai\AiModelIndexController;
use App\Http\Controllers\Api\V1\Ai\AiModelShowController;
use App\Http\Controllers\Api\V1\Ai\AiModelUpdateController;
use App\Http\Controllers\Api\V1\Ai\AiModelVersionDeployController;
use App\Http\Controllers\Api\V1\Ai\AiServiceCredentialRotateController;
use App\Http\Controllers\Api\V1\Ai\AiServiceDestroyController;
use App\Http\Controllers\Api\V1\Ai\AiServiceHealthTestController;
use App\Http\Controllers\Api\V1\Ai\AiServiceOverviewController;
use App\Http\Controllers\Api\V1\Ai\AiServiceStoreController;
use App\Http\Controllers\Api\V1\Ai\AiServiceSynchronizeController;
use App\Http\Controllers\Api\V1\Annotation\AnnotationExportStoreController;
use App\Http\Controllers\Api\V1\Annotation\AnnotationObjectReplaceController;
use App\Http\Controllers\Api\V1\Annotation\AnnotationProjectIndexController;
use App\Http\Controllers\Api\V1\Annotation\AnnotationProjectStoreController;
use App\Http\Controllers\Api\V1\Audit\AuditLogIndexController;
use App\Http\Controllers\Api\V1\Audit\AuditLogShowController;
use App\Http\Controllers\Api\V1\Auth\AccountActivateController;
use App\Http\Controllers\Api\V1\Auth\AuthenticatedProfileController;
use App\Http\Controllers\Api\V1\Auth\EffectivePermissionsController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\PasswordChangeController;
use App\Http\Controllers\Api\V1\Auth\PasswordForgotController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RefreshTokenController;
use App\Http\Controllers\Api\V1\Auth\RegisterUserController;
use App\Http\Controllers\Api\V1\Auth\RegistrationOptionsController;
use App\Http\Controllers\Api\V1\Battery\BatteryDeleteController;
use App\Http\Controllers\Api\V1\Battery\BatteryIndexController;
use App\Http\Controllers\Api\V1\Battery\BatteryShowController;
use App\Http\Controllers\Api\V1\Battery\BatteryStoreController;
use App\Http\Controllers\Api\V1\Battery\BatteryUpdateController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardOverviewController;
use App\Http\Controllers\Api\V1\Dashboard\MissionDashboardController;
use App\Http\Controllers\Api\V1\Dashboard\SavedViewDeleteController;
use App\Http\Controllers\Api\V1\Dashboard\SavedViewIndexController;
use App\Http\Controllers\Api\V1\Dashboard\SavedViewStoreController;
use App\Http\Controllers\Api\V1\Dashboard\SavedViewUpdateController;
use App\Http\Controllers\Api\V1\Drone\DroneDeleteController;
use App\Http\Controllers\Api\V1\Drone\DroneIndexController;
use App\Http\Controllers\Api\V1\Drone\DroneReplaceController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorDeleteController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorIndexController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorReplaceController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorShowController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorStoreController;
use App\Http\Controllers\Api\V1\Drone\DroneSensorUpdateController;
use App\Http\Controllers\Api\V1\Drone\DroneShowController;
use App\Http\Controllers\Api\V1\Drone\DroneStoreController;
use App\Http\Controllers\Api\V1\Drone\DroneUpdateController;
use App\Http\Controllers\Api\V1\Drone\SensorCalibrationIndexController;
use App\Http\Controllers\Api\V1\Drone\SensorCalibrationStoreController;
use App\Http\Controllers\Api\V1\Export\ExportDownloadController;
use App\Http\Controllers\Api\V1\Export\ExportedFileIndexController;
use App\Http\Controllers\Api\V1\Export\ExportStoreController;
use App\Http\Controllers\Api\V1\Flight\BatteryUsageStoreController;
use App\Http\Controllers\Api\V1\Flight\EnvironmentLogStoreController;
use App\Http\Controllers\Api\V1\Flight\FlightChecklistStoreController;
use App\Http\Controllers\Api\V1\Flight\FlightCompleteController;
use App\Http\Controllers\Api\V1\Flight\FlightFailController;
use App\Http\Controllers\Api\V1\Flight\FlightShowController;
use App\Http\Controllers\Api\V1\Flight\FlightStartController;
use App\Http\Controllers\Api\V1\Flight\FlightUpdateController;
use App\Http\Controllers\Api\V1\Flight\FlightWaypointReplaceController;
use App\Http\Controllers\Api\V1\Flight\MissionFlightIndexController;
use App\Http\Controllers\Api\V1\Flight\MissionFlightStoreController;
use App\Http\Controllers\Api\V1\Lookup\LookupIndexController;
use App\Http\Controllers\Api\V1\Media\FlightMediaIndexController;
use App\Http\Controllers\Api\V1\Media\MediaDeleteController;
use App\Http\Controllers\Api\V1\Media\MediaDownloadController;
use App\Http\Controllers\Api\V1\Media\MediaLocationUpdateController;
use App\Http\Controllers\Api\V1\Media\MediaPreviewController;
use App\Http\Controllers\Api\V1\Media\MediaQualityUpdateController;
use App\Http\Controllers\Api\V1\Media\MediaShowController;
use App\Http\Controllers\Api\V1\Media\MediaStreamController;
use App\Http\Controllers\Api\V1\Media\MediaUploadCompleteController;
use App\Http\Controllers\Api\V1\Media\MediaUploadInitiateController;
use App\Http\Controllers\Api\V1\Mission\MissionApprovalController;
use App\Http\Controllers\Api\V1\Mission\MissionCompleteController;
use App\Http\Controllers\Api\V1\Mission\MissionDeleteController;
use App\Http\Controllers\Api\V1\Mission\MissionIndexController;
use App\Http\Controllers\Api\V1\Mission\MissionShowController;
use App\Http\Controllers\Api\V1\Mission\MissionStartController;
use App\Http\Controllers\Api\V1\Mission\MissionStoreController;
use App\Http\Controllers\Api\V1\Mission\MissionTeamCandidateIndexController;
use App\Http\Controllers\Api\V1\Mission\MissionTeamReplaceController;
use App\Http\Controllers\Api\V1\Mission\MissionUpdateController;
use App\Http\Controllers\Api\V1\Mobile\MobileBootstrapController;
use App\Http\Controllers\Api\V1\Mobile\MobileMissionBundleController;
use App\Http\Controllers\Api\V1\Mobile\MobileSyncController;
use App\Http\Controllers\Api\V1\Mobile\MobileSyncStatusController;
use App\Http\Controllers\Api\V1\Mobile\SyncDeviceRegisterController;
use App\Http\Controllers\Api\V1\Notification\NotificationIndexController;
use App\Http\Controllers\Api\V1\Notification\NotificationReadAllController;
use App\Http\Controllers\Api\V1\Notification\NotificationReadController;
use App\Http\Controllers\Api\V1\Notification\NotificationUnreadCountController;
use App\Http\Controllers\Api\V1\Organization\OrganizationDeleteController;
use App\Http\Controllers\Api\V1\Organization\OrganizationIndexController;
use App\Http\Controllers\Api\V1\Organization\OrganizationRequestApproveController;
use App\Http\Controllers\Api\V1\Organization\OrganizationRequestIndexController;
use App\Http\Controllers\Api\V1\Organization\OrganizationRequestRejectController;
use App\Http\Controllers\Api\V1\Organization\OrganizationRequestStoreController;
use App\Http\Controllers\Api\V1\Organization\OrganizationShowController;
use App\Http\Controllers\Api\V1\Organization\OrganizationStoreController;
use App\Http\Controllers\Api\V1\Organization\OrganizationUpdateController;
use App\Http\Controllers\Api\V1\Platform\HealthController;
use App\Http\Controllers\Api\V1\Platform\MetaCapabilitiesController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobAnnotatedStreamController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobCancelController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobDownloadAnnotatedController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobIndexController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobRetryController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobShowController;
use App\Http\Controllers\Api\V1\Processing\ProcessingJobStoreController;
use App\Http\Controllers\Api\V1\Rbac\PermissionIndexController;
use App\Http\Controllers\Api\V1\Rbac\RoleIndexController;
use App\Http\Controllers\Api\V1\Rbac\RolePermissionReplaceController;
use App\Http\Controllers\Api\V1\Rbac\RolePermissionShowController;
use App\Http\Controllers\Api\V1\Rbac\UserRoleReplaceController;
use App\Http\Controllers\Api\V1\Report\ReportApprovalController;
use App\Http\Controllers\Api\V1\Report\ReportCsvExportController;
use App\Http\Controllers\Api\V1\Report\ReportDownloadController;
use App\Http\Controllers\Api\V1\Report\ReportGenerateController;
use App\Http\Controllers\Api\V1\Report\ReportIndexController;
use App\Http\Controllers\Api\V1\Report\ReportPreviewController;
use App\Http\Controllers\Api\V1\Report\ReportShowController;
use App\Http\Controllers\Api\V1\Report\ReportStoreController;
use App\Http\Controllers\Api\V1\Report\ReportUpdateController;
use App\Http\Controllers\Api\V1\Sensor\SensorDatasetUploadCompleteController;
use App\Http\Controllers\Api\V1\Sensor\SensorDatasetUploadInitiateController;
use App\Http\Controllers\Api\V1\Setting\RuntimeSettingController;
use App\Http\Controllers\Api\V1\Setting\SystemSettingIndexController;
use App\Http\Controllers\Api\V1\Setting\SystemSettingUpdateController;
use App\Http\Controllers\Api\V1\Share\PublicShareShowController;
use App\Http\Controllers\Api\V1\Share\ShareLinkDeleteController;
use App\Http\Controllers\Api\V1\Share\ShareLinkIndexController;
use App\Http\Controllers\Api\V1\Share\ShareLinkStoreController;
use App\Http\Controllers\Api\V1\Site\PlotDeleteController;
use App\Http\Controllers\Api\V1\Site\PlotReplaceController;
use App\Http\Controllers\Api\V1\Site\PlotShowController;
use App\Http\Controllers\Api\V1\Site\PlotUpdateController;
use App\Http\Controllers\Api\V1\Site\SiteAccessPermissionIndexController;
use App\Http\Controllers\Api\V1\Site\SiteAccessPermissionStoreController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryDeleteController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryIndexController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryReplaceController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryShowController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryStoreController;
use App\Http\Controllers\Api\V1\Site\SiteBoundaryUpdateController;
use App\Http\Controllers\Api\V1\Site\SiteDeleteController;
use App\Http\Controllers\Api\V1\Site\SiteIndexController;
use App\Http\Controllers\Api\V1\Site\SitePlotIndexController;
use App\Http\Controllers\Api\V1\Site\SitePlotStoreController;
use App\Http\Controllers\Api\V1\Site\SiteReplaceController;
use App\Http\Controllers\Api\V1\Site\SiteShowController;
use App\Http\Controllers\Api\V1\Site\SiteStoreController;
use App\Http\Controllers\Api\V1\Site\SiteUpdateController;
use App\Http\Controllers\Api\V1\Training\TrainingDatasetIndexController;
use App\Http\Controllers\Api\V1\Training\TrainingDatasetItemStoreController;
use App\Http\Controllers\Api\V1\Training\TrainingDatasetStoreController;
use App\Http\Controllers\Api\V1\Tree\MissionLayerBuildController;
use App\Http\Controllers\Api\V1\Tree\MissionLayerIndexController;
use App\Http\Controllers\Api\V1\Tree\MissionTreeCountController;
use App\Http\Controllers\Api\V1\Tree\MissionTreeGeoJsonController;
use App\Http\Controllers\Api\V1\Tree\TreeAgeEstimationIndexController;
use App\Http\Controllers\Api\V1\Tree\TreeHeightEstimationIndexController;
use App\Http\Controllers\Api\V1\Tree\TreeObservationIndexController;
use App\Http\Controllers\Api\V1\Tree\TreeObservationShowController;
use App\Http\Controllers\Api\V1\Tree\TreeSpeciesPredictionIndexController;
use App\Http\Controllers\Api\V1\Upload\ImageUploadController;
use App\Http\Controllers\Api\V1\User\UserActivationController;
use App\Http\Controllers\Api\V1\User\UserActivationResendController;
use App\Http\Controllers\Api\V1\User\UserAvatarUploadController;
use App\Http\Controllers\Api\V1\User\UserDeleteController;
use App\Http\Controllers\Api\V1\User\UserIndexController;
use App\Http\Controllers\Api\V1\User\UserRegistrationApproveController;
use App\Http\Controllers\Api\V1\User\UserRegistrationIndexController;
use App\Http\Controllers\Api\V1\User\UserRegistrationRejectController;
use App\Http\Controllers\Api\V1\User\UserSettingShowController;
use App\Http\Controllers\Api\V1\User\UserSettingUpdateController;
use App\Http\Controllers\Api\V1\User\UserShowController;
use App\Http\Controllers\Api\V1\User\UserStoreController;
use App\Http\Controllers\Api\V1\User\UserUpdateController;
use App\Http\Controllers\Api\V1\Validation\AccuracyRecomputeController;
use App\Http\Controllers\Api\V1\Validation\ConfidenceFlagUpdateController;
use App\Http\Controllers\Api\V1\Validation\ConfidenceReviewIndexController;
use App\Http\Controllers\Api\V1\Validation\GroundTruthStoreController;
use App\Http\Controllers\Api\V1\Validation\ValidationDecisionStoreController;
use App\Http\Controllers\Api\V1\Validation\ValidationScopeController;
use App\Http\Controllers\Api\V1\Validation\ValidationSessionCompleteController;
use App\Http\Controllers\Api\V1\Validation\ValidationSessionIndexController;
use App\Http\Controllers\Api\V1\Validation\ValidationSessionShowController;
use App\Http\Controllers\Api\V1\Validation\ValidationSessionStoreController;
use App\Http\Middleware\EnsureActiveIdentity;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // [SYS-01] GET /api/v1/health
    Route::get('/health', HealthController::class);

    // [SYS-02] GET /api/v1/meta/capabilities
    Route::get('/meta/capabilities', MetaCapabilitiesController::class);

    // [PUBLIC-SHARE-01] GET /api/v1/public/share/{token}
    Route::get('/public/share/{token}', PublicShareShowController::class)
        ->middleware('throttle:auth.login');

    // [ORG-REQ-01] POST /api/v1/organization-requests & /api/v1/organizations/register
    Route::post('/organization-requests', OrganizationRequestStoreController::class)
        ->middleware('throttle:auth.login');
    Route::post('/organizations/register', OrganizationRequestStoreController::class)
        ->middleware('throttle:auth.login');

    // [USER-REG-01] Public registration options & self-registration queue
    Route::get('/registration/options', RegistrationOptionsController::class);
    Route::post('/auth/register', RegisterUserController::class)
        ->middleware('throttle:auth.login');

    // [AUTH-01] POST /api/v1/auth/login
    Route::post('/auth/login', LoginController::class)->middleware('throttle:auth.login');

    // [AUTH-04] POST /api/v1/auth/refresh
    Route::post('/auth/refresh', RefreshTokenController::class)->middleware('throttle:auth.login');

    // [AUTH-02] GET /api/v1/auth/me
    Route::get('/auth/me', AuthenticatedProfileController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [AUTH-03] POST /api/v1/auth/logout
    Route::post('/auth/logout', LogoutController::class)->middleware([
        'auth:sanctum',
        'throttle:auth.authenticated',
    ]);

    // [AUTH-05] PUT /api/v1/auth/password
    Route::put('/auth/password', PasswordChangeController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [AUTH-06] POST /api/v1/auth/password/forgot
    Route::post('/auth/password/forgot', PasswordForgotController::class)
        ->middleware('throttle:auth.login');

    // [AUTH-07] POST /api/v1/auth/password/reset
    Route::post('/auth/password/reset', PasswordResetController::class)
        ->middleware('throttle:auth.login');

    // [AUTH-09] POST /api/v1/auth/activate
    Route::post('/auth/activate', AccountActivateController::class)
        ->middleware('throttle:auth.login');

    // [AUTH-08] GET /api/v1/auth/permissions
    Route::get('/auth/permissions', EffectivePermissionsController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [USER-SET-01] GET /api/v1/user/settings
    Route::get('/user/settings', UserSettingShowController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [USER-SET-02] PUT /api/v1/user/settings
    Route::put('/user/settings', UserSettingUpdateController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [NOTIF-04] POST /api/v1/notifications/read-all
    Route::post('/notifications/read-all', NotificationReadAllController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:notifications.read',
        'throttle:auth.authenticated',
    ]);

    // [ORG-01] GET /api/v1/organizations
    Route::get('/organizations', OrganizationIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:organizations.manage',
        'throttle:auth.authenticated',
    ]);

    // [ORG-02] POST /api/v1/organizations
    Route::post('/organizations', OrganizationStoreController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:organizations.manage',
        'throttle:auth.authenticated',
    ]);

    // [ORG-03] GET /api/v1/organizations/{id}
    Route::get('/organizations/{organization}', OrganizationShowController::class)
        ->whereUuid('organization')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:organizations.manage',
            'throttle:auth.authenticated',
        ]);

    // [ORG-04] PATCH /api/v1/organizations/{id}
    Route::patch('/organizations/{organization}', OrganizationUpdateController::class)
        ->whereUuid('organization')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:organizations.manage',
            'throttle:auth.authenticated',
        ]);

    // [ORG-05] DELETE /api/v1/organizations/{id}
    Route::delete('/organizations/{organization}', OrganizationDeleteController::class)
        ->whereUuid('organization')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:organizations.manage',
            'throttle:auth.authenticated',
        ]);

    // [ORG-REQ-02] GET /api/v1/organization-requests
    Route::get('/organization-requests', OrganizationRequestIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:organizations.manage',
        'throttle:auth.authenticated',
    ]);

    // [ORG-REQ-03] POST /api/v1/organization-requests/{id}/approve
    Route::post('/organization-requests/{id}/approve', OrganizationRequestApproveController::class)
        ->whereUuid('id')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:organizations.manage',
            'throttle:auth.authenticated',
        ]);

    // [ORG-REQ-04] POST /api/v1/organization-requests/{id}/reject
    Route::post('/organization-requests/{id}/reject', OrganizationRequestRejectController::class)
        ->whereUuid('id')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:organizations.manage',
            'throttle:auth.authenticated',
        ]);

    // [USER-REG-02] Administrator queue for self-registered users
    Route::get('/user-registrations', UserRegistrationIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:users.manage',
        'throttle:auth.authenticated',
    ]);
    Route::post('/user-registrations/{registration}/approve', UserRegistrationApproveController::class)
        ->whereUuid('registration')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);
    Route::post('/user-registrations/{registration}/reject', UserRegistrationRejectController::class)
        ->whereUuid('registration')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);

    // [SYNC-01] POST /api/v1/mobile/devices/register
    Route::post('/mobile/devices/register', SyncDeviceRegisterController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [SYNC-02] GET /api/v1/mobile/bootstrap
    Route::get('/mobile/bootstrap', MobileBootstrapController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:missions.read',
        'permission:flights.read',
        'throttle:auth.authenticated',
    ]);

    // [SYNC-03] GET /api/v1/mobile/missions/{id}/bundle
    Route::get('/mobile/missions/{mission}/bundle', MobileMissionBundleController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:missions.read',
            'permission:flights.read',
            'permission:sites.read',
            'throttle:auth.authenticated',
        ]);

    // [RBAC-01] GET /api/v1/roles
    Route::get('/roles', RoleIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:roles.manage',
        'throttle:auth.authenticated',
    ]);

    // [RBAC-02] GET /api/v1/permissions
    Route::get('/permissions', PermissionIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:permissions.manage',
        'throttle:auth.authenticated',
    ]);

    // [RBAC-05] GET /api/v1/roles/{id}/permissions
    Route::get('/roles/{role}/permissions', RolePermissionShowController::class)
        ->whereUuid('role')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:roles.manage', 'permission:permissions.manage',
            'throttle:auth.authenticated',
        ]);

    // [RBAC-04] PUT /api/v1/roles/{id}/permissions
    Route::put('/roles/{role}/permissions', RolePermissionReplaceController::class)
        ->whereUuid('role')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:roles.manage', 'permission:permissions.manage',
            'throttle:auth.authenticated',
        ]);

    // [USR-01] GET /api/v1/users
    Route::get('/users', UserIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:users.manage',
        'throttle:auth.authenticated',
    ]);

    // [USR-02] POST /api/v1/users
    Route::post('/users', UserStoreController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:users.manage',
        'throttle:auth.authenticated',
    ]);

    // [USR-03] GET /api/v1/users/{id}
    Route::get('/users/{user}', UserShowController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);

    // [USR-04] PATCH /api/v1/users/{id}
    Route::patch('/users/{user}', UserUpdateController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'throttle:auth.authenticated',
        ]);

    // [USR-07] DELETE /api/v1/users/{id}
    Route::delete('/users/{user}', UserDeleteController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);

    // POST /api/v1/users/{id}/avatar
    Route::post('/users/{user}/avatar', UserAvatarUploadController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'throttle:auth.authenticated',
        ]);

    // POST /api/v1/uploads/image
    Route::post('/uploads/image', ImageUploadController::class)
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            \App\Http\Middleware\AuthorizeImageUpload::class,
            'throttle:auth.authenticated',
        ]);

    // [USR-05] POST /api/v1/users/{id}/activation
    Route::post('/users/{user}/activation', UserActivationController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);

    // [USR-06] POST /api/v1/users/{id}/activation/resend
    Route::post('/users/{user}/activation/resend', UserActivationResendController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:users.manage',
            'throttle:auth.authenticated',
        ]);

    // [RBAC-03] PUT /api/v1/users/{id}/roles
    Route::put('/users/{user}/roles', UserRoleReplaceController::class)
        ->whereUuid('user')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:roles.manage',
            'throttle:auth.authenticated',
        ]);

    // [SITE-01] GET /api/v1/sites
    Route::get('/sites', SiteIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:sites.read',
        'etag',
        'throttle:auth.authenticated',
    ]);

    // [SITE-02] POST /api/v1/sites
    Route::post('/sites', SiteStoreController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:sites.manage',
        'throttle:auth.authenticated',
    ]);

    // [SITE-03] GET /api/v1/sites/{id}
    Route::get('/sites/{site}', SiteShowController::class)
        ->whereUuid('site')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sites.read',
            'throttle:auth.authenticated',
        ]);

    // [SITE-04] PATCH /api/v1/sites/{id}
    Route::patch('/sites/{site}', SiteUpdateController::class)->whereUuid('site')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:sites.manage', 'throttle:auth.authenticated',
    ]);

    // [SITE-05] DELETE /api/v1/sites/{id}
    Route::delete('/sites/{site}', SiteDeleteController::class)->whereUuid('site')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:sites.manage', 'throttle:auth.authenticated',
    ]);

    // [SITE-06] PUT /api/v1/sites/{id}
    Route::put('/sites/{site}', SiteReplaceController::class)->whereUuid('site')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:sites.manage', 'throttle:auth.authenticated',
    ]);

    // [BOUND-01] GET /api/v1/sites/{id}/boundaries
    Route::get('/sites/{site}/boundaries', SiteBoundaryIndexController::class)
        ->whereUuid('site')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sites.read',
            'throttle:auth.authenticated',
        ]);

    // [BOUND-02] POST /api/v1/sites/{id}/boundaries
    Route::post('/sites/{site}/boundaries', SiteBoundaryStoreController::class)
        ->whereUuid('site')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:boundaries.manage',
            'throttle:auth.authenticated',
        ]);

    // [BOUND-03] PATCH /api/v1/boundaries/{id}
    Route::patch('/boundaries/{boundary}', SiteBoundaryUpdateController::class)->whereUuid('boundary')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:boundaries.manage', 'throttle:auth.authenticated',
    ]);

    // [BOUND-04] GET /api/v1/boundaries/{id}
    Route::get('/boundaries/{boundary}', SiteBoundaryShowController::class)->whereUuid('boundary')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:sites.read', 'throttle:auth.authenticated',
    ]);

    // [BOUND-05] PUT /api/v1/boundaries/{id}
    Route::put('/boundaries/{boundary}', SiteBoundaryReplaceController::class)->whereUuid('boundary')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:boundaries.manage', 'throttle:auth.authenticated',
    ]);

    // [BOUND-06] DELETE /api/v1/boundaries/{id}
    Route::delete('/boundaries/{boundary}', SiteBoundaryDeleteController::class)->whereUuid('boundary')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:boundaries.manage', 'throttle:auth.authenticated',
    ]);

    // [PLOT-01] GET /api/v1/sites/{id}/plots
    Route::get('/sites/{site}/plots', SitePlotIndexController::class)
        ->whereUuid('site')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:sites.read', 'throttle:auth.authenticated',
        ]);

    // [PLOT-02] POST /api/v1/sites/{id}/plots
    Route::post('/sites/{site}/plots', SitePlotStoreController::class)
        ->whereUuid('site')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:plots.manage', 'throttle:auth.authenticated',
        ]);

    // [PLOT-03] PATCH /api/v1/plots/{id}
    Route::patch('/plots/{plot}', PlotUpdateController::class)->whereUuid('plot')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:plots.manage', 'throttle:auth.authenticated',
    ]);

    // [PLOT-04] GET /api/v1/plots/{id}
    Route::get('/plots/{plot}', PlotShowController::class)->whereUuid('plot')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:sites.read', 'throttle:auth.authenticated',
    ]);

    // [PLOT-05] PUT /api/v1/plots/{id}
    Route::put('/plots/{plot}', PlotReplaceController::class)->whereUuid('plot')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:plots.manage', 'throttle:auth.authenticated',
    ]);

    // [PLOT-06] DELETE /api/v1/plots/{id}
    Route::delete('/plots/{plot}', PlotDeleteController::class)->whereUuid('plot')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:plots.manage', 'throttle:auth.authenticated',
    ]);

    // [PERMIT-01] GET /api/v1/sites/{id}/access-permissions
    Route::get('/sites/{site}/access-permissions', SiteAccessPermissionIndexController::class)
        ->whereUuid('site')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:site_permissions.manage', 'throttle:auth.authenticated',
        ]);

    // [PERMIT-02] POST /api/v1/sites/{id}/access-permissions
    Route::post('/sites/{site}/access-permissions', SiteAccessPermissionStoreController::class)
        ->whereUuid('site')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:site_permissions.manage', 'throttle:auth.authenticated',
        ]);
    // [MSN-01] GET /api/v1/missions
    Route::get('/missions', MissionIndexController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'permission:missions.read',
        'throttle:auth.authenticated',
    ]);
    // [MSN-02] POST /api/v1/missions
    Route::post('/missions', MissionStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:missions.create', 'throttle:auth.authenticated',
    ]);
    // [MSN-02] List active organization members eligible for mission team assignment.
    Route::get('/mission-team-candidates', MissionTeamCandidateIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:missions.create', 'throttle:auth.authenticated',
    ]);

    // Consolidated lookup aggregate endpoint for planning and workflow dropdowns.
    Route::get('/lookups', LookupIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'etag', 'throttle:auth.authenticated',
    ]);

    // [MSN-03] GET /api/v1/missions/{id}
    Route::get('/missions/{mission}', MissionShowController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.read', 'throttle:auth.authenticated',
    ]);

    // [MSN-04] PATCH /api/v1/missions/{id}
    Route::patch('/missions/{mission}', MissionUpdateController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.update', 'throttle:auth.authenticated',
    ]);
    // [MSN-05] DELETE /api/v1/missions/{id}
    Route::delete('/missions/{mission}', MissionDeleteController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.delete', 'throttle:auth.authenticated',
    ]);

    // [TEAM-01] PUT /api/v1/missions/{id}/team
    Route::put('/missions/{mission}/team', MissionTeamReplaceController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:mission_team.manage', 'throttle:auth.authenticated',
    ]);

    // [MSN-06] POST /api/v1/missions/{id}/approve
    Route::post('/missions/{mission}/approve', MissionApprovalController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.approve', 'throttle:auth.authenticated',
    ]);

    // [MSN-07] POST /api/v1/missions/{id}/start
    Route::post('/missions/{mission}/start', MissionStartController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.update', 'throttle:auth.authenticated',
    ]);

    // [MSN-08] POST /api/v1/missions/{id}/complete
    Route::post('/missions/{mission}/complete', MissionCompleteController::class)->whereUuid('mission')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:missions.complete', 'throttle:auth.authenticated',
    ]);

    // [DRONE-01] GET /api/v1/drones
    Route::get('/drones', DroneIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.read', 'etag', 'throttle:auth.authenticated',
    ]);

    // [DRONE-02] POST /api/v1/drones
    Route::post('/drones', DroneStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.manage', 'throttle:auth.authenticated',
    ]);

    // [DRONE-03] GET /api/v1/drones/{id}
    Route::get('/drones/{drone}', DroneShowController::class)->whereUuid('drone')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.read', 'throttle:auth.authenticated',
    ]);

    // [DRONE-04] PATCH /api/v1/drones/{id}
    Route::patch('/drones/{drone}', DroneUpdateController::class)->whereUuid('drone')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.manage', 'throttle:auth.authenticated',
    ]);

    // [DRONE-05] PUT /api/v1/drones/{id}
    Route::put('/drones/{drone}', DroneReplaceController::class)->whereUuid('drone')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.manage', 'throttle:auth.authenticated',
    ]);

    // [DRONE-06] DELETE /api/v1/drones/{id}
    Route::delete('/drones/{drone}', DroneDeleteController::class)->whereUuid('drone')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:drones.manage', 'throttle:auth.authenticated',
    ]);

    // [SENSOR-01] POST /api/v1/drones/{id}/sensors
    Route::post('/drones/{drone}/sensors', DroneSensorStoreController::class)->whereUuid('drone')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:sensors.manage', 'throttle:auth.authenticated',
    ]);

    // [SENSOR-02] PATCH /api/v1/sensors/{id}
    Route::patch('/sensors/{sensor}', DroneSensorUpdateController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensors.manage',
            'throttle:auth.authenticated',
        ]);

    // [SENSOR-03] GET /api/v1/drones/{id}/sensors
    Route::get('/drones/{drone}/sensors', DroneSensorIndexController::class)
        ->whereUuid('drone')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:drones.read',
            'throttle:auth.authenticated',
        ]);

    // [SENSOR-04] GET /api/v1/sensors/{id}
    Route::get('/sensors/{sensor}', DroneSensorShowController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:drones.read',
            'throttle:auth.authenticated',
        ]);

    // [SENSOR-05] PUT /api/v1/sensors/{id}
    Route::put('/sensors/{sensor}', DroneSensorReplaceController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensors.manage',
            'throttle:auth.authenticated',
        ]);

    // [SENSOR-06] DELETE /api/v1/sensors/{id}
    Route::delete('/sensors/{sensor}', DroneSensorDeleteController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensors.manage',
            'throttle:auth.authenticated',
        ]);

    // [CAL-01] POST /api/v1/sensors/{sensor}/calibrations
    Route::post('/sensors/{sensor}/calibrations', SensorCalibrationStoreController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensor_calibrations.manage',
            'throttle:auth.authenticated',
        ]);

    Route::get('/sensors/{sensor}/calibrations', SensorCalibrationIndexController::class)
        ->whereUuid('sensor')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensor_calibrations.manage',
            'throttle:auth.authenticated',
        ]);

    Route::get('/calibrations', SensorCalibrationIndexController::class)
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:sensor_calibrations.manage',
            'throttle:auth.authenticated',
        ]);

    // [BAT-01] GET /api/v1/batteries
    Route::get('/batteries', BatteryIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.read', 'etag', 'throttle:auth.authenticated',
    ]);

    // [BAT-02] POST /api/v1/batteries
    Route::post('/batteries', BatteryStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.manage', 'throttle:auth.authenticated',
    ]);

    // [BAT-04] GET /api/v1/batteries/{id}
    Route::get('/batteries/{battery}', BatteryShowController::class)->whereUuid('battery')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.read', 'throttle:auth.authenticated',
    ]);

    // [BAT-05] PUT /api/v1/batteries/{id}
    Route::put('/batteries/{battery}', BatteryUpdateController::class)->whereUuid('battery')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.manage', 'throttle:auth.authenticated',
    ]);

    // [BAT-05b] PATCH /api/v1/batteries/{id}
    Route::patch('/batteries/{battery}', BatteryUpdateController::class)->whereUuid('battery')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.manage', 'throttle:auth.authenticated',
    ]);

    // [BAT-06] DELETE /api/v1/batteries/{id}
    Route::delete('/batteries/{battery}', BatteryDeleteController::class)->whereUuid('battery')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:batteries.manage', 'throttle:auth.authenticated',
    ]);

    // [FLT-01] GET /api/v1/missions/{id}/flights
    Route::get('/missions/{mission}/flights', MissionFlightIndexController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.read', 'throttle:auth.authenticated',
        ]);

    // [FLT-02] POST /api/v1/missions/{id}/flights
    Route::post('/missions/{mission}/flights', MissionFlightStoreController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.create', 'throttle:auth.authenticated',
        ]);

    // [FLT-03] GET /api/v1/flights/{id}
    Route::get('/flights/{flight}', FlightShowController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.read', 'throttle:auth.authenticated',
        ]);

    // [FLT-04] PATCH /api/v1/flights/{id}
    Route::patch('/flights/{flight}', FlightUpdateController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.update', 'throttle:auth.authenticated',
        ]);
    // [BAT-03] POST /api/v1/flights/{id}/battery-usage
    Route::post('/flights/{flight}/battery-usage', BatteryUsageStoreController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:flights.update',
            'throttle:auth.authenticated',
        ]);

    // [WPT-01] PUT /api/v1/flights/{id}/waypoints
    Route::put('/flights/{flight}/waypoints', FlightWaypointReplaceController::class)->whereUuid('flight')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'permission:flights.update', 'throttle:auth.authenticated',
    ]);

    // [CHK-01] POST /api/v1/flights/{id}/checklists
    Route::post('/flights/{flight}/checklists', FlightChecklistStoreController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:checklists.submit', 'throttle:auth.authenticated',
        ]);

    // [FLT-05] POST /api/v1/flights/{id}/start
    Route::post('/flights/{flight}/start', FlightStartController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.start', 'throttle:auth.authenticated',
        ]);

    // [FLT-06] POST /api/v1/flights/{id}/complete
    Route::post('/flights/{flight}/complete', FlightCompleteController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.complete', 'throttle:auth.authenticated',
        ]);

    // [FLT-07] POST /api/v1/flights/{id}/fail
    Route::post('/flights/{flight}/fail', FlightFailController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:flights.complete', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-01] GET /api/v1/flights/{id}/media
    Route::get('/flights/{flight}/media', FlightMediaIndexController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.read', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-02] POST /api/v1/flights/{id}/media/uploads
    Route::post('/flights/{flight}/media/uploads', MediaUploadInitiateController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.upload', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-03] POST /api/v1/media/uploads/{uploadId}/complete
    Route::post('/media/uploads/{upload}/complete', MediaUploadCompleteController::class)
        ->whereUuid('upload')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.upload', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-05] POST /api/v1/media/{id}/download
    Route::post('/media/{media}/download', MediaDownloadController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.read', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-05B] GET /api/v1/media/{id}/preview
    Route::get('/media/{media}/preview', MediaPreviewController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.read', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-05C] GET /api/v1/media/{id}/stream (HMAC relative-signed preview stream)
    Route::get('/media/{media}/stream', MediaStreamController::class)
        ->whereUuid('media')
        ->name('v1.media.stream');

    // [MEDIA-04] GET /api/v1/media/{id}
    Route::get('/media/{media}', MediaShowController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.read', 'throttle:auth.authenticated',
        ]);

    // PATCH /api/v1/media/{id}
    Route::patch('/media/{media}', MediaLocationUpdateController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.upload', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-06] PATCH /api/v1/media/{id}/quality
    Route::patch('/media/{media}/quality', MediaQualityUpdateController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.quality_review', 'throttle:auth.authenticated',
        ]);

    // [MEDIA-07] DELETE /api/v1/media/{id}
    Route::delete('/media/{media}', MediaDeleteController::class)
        ->whereUuid('media')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:media.delete', 'throttle:auth.authenticated',
        ]);

    // [JOB-01] GET /api/v1/processing-jobs
    Route::get('/processing-jobs', ProcessingJobIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:processing_jobs.manage', 'throttle:auth.authenticated',
    ]);

    // [JOB-02] POST /api/v1/processing-jobs
    Route::post('/processing-jobs', ProcessingJobStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:processing_jobs.create', 'throttle:auth.authenticated',
    ]);

    // [JOB-03] GET /api/v1/processing-jobs/{id}
    Route::get('/processing-jobs/{job}', ProcessingJobShowController::class)
        ->whereUuid('job')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:processing_jobs.manage', 'throttle:auth.authenticated',
        ]);

    // [JOB-03B] GET /api/v1/processing-jobs/{id}/download-annotated
    Route::get('/processing-jobs/{job}/download-annotated', ProcessingJobDownloadAnnotatedController::class)
        ->whereUuid('job');

    // [JOB-03C] GET /api/v1/processing-jobs/{id}/annotated-stream (HMAC relative-signed inline stream)
    Route::get('/processing-jobs/{job}/annotated-stream', ProcessingJobAnnotatedStreamController::class)
        ->whereUuid('job')
        ->name('v1.processing.annotated-stream');

    // [JOB-04] POST /api/v1/processing-jobs/{id}/retry
    Route::post('/processing-jobs/{job}/retry', ProcessingJobRetryController::class)
        ->whereUuid('job')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:processing_jobs.create', 'throttle:auth.authenticated',
        ]);

    // [JOB-05] POST /api/v1/processing-jobs/{id}/cancel
    Route::post('/processing-jobs/{job}/cancel', ProcessingJobCancelController::class)
        ->whereUuid('job')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:processing_jobs.manage', 'throttle:auth.authenticated',
        ]);

    // [TREE-01] GET /api/v1/tree-observations
    Route::get('/tree-observations', TreeObservationIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [TREE-02] GET /api/v1/tree-observations/{id}
    Route::get('/tree-observations/{tree}', TreeObservationShowController::class)
        ->whereUuid('tree')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [RESULT-01] GET /api/v1/tree-observations/{id}/species
    Route::get('/tree-observations/{tree}/species', TreeSpeciesPredictionIndexController::class)
        ->whereUuid('tree')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [RESULT-02] GET /api/v1/tree-observations/{id}/heights
    Route::get('/tree-observations/{tree}/heights', TreeHeightEstimationIndexController::class)
        ->whereUuid('tree')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [RESULT-03] GET /api/v1/tree-observations/{id}/ages
    Route::get('/tree-observations/{tree}/ages', TreeAgeEstimationIndexController::class)
        ->whereUuid('tree')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [TREE-03] GET /api/v1/missions/{id}/trees.geojson
    Route::get('/missions/{mission}/trees.geojson', MissionTreeGeoJsonController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [COUNT-01] GET /api/v1/missions/{id}/tree-counts
    Route::get('/missions/{mission}/tree-counts', MissionTreeCountController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [LAYER-01] GET /api/v1/missions/{id}/layers
    Route::get('/missions/{mission}/layers', MissionLayerIndexController::class)
        ->whereUuid('mission')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [LAYER-02] Queue a durable geospatial layer build.
    Route::post('/missions/{mission}/layers/build', MissionLayerBuildController::class)
        ->whereUuid('mission')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:processing_jobs.manage', 'throttle:auth.authenticated',
        ]);

    // [CONF-01] List the mission-scoped low-confidence review queue.
    Route::get('/confidence-review', ConfidenceReviewIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [CONF-02] Create or update a confidence review flag.
    Route::put('/confidence-review/{result}', ConfidenceFlagUpdateController::class)
        ->whereUuid('result')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:validation.decide', 'throttle:auth.authenticated',
        ]);

    // [VAL-01] Return tenant-scoped mission, species, assignee and session options.
    Route::get('/validation/scopes', ValidationScopeController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:validation.read', 'throttle:auth.authenticated',
    ]);

    // [VAL-02] List field validation sessions visible through current-tenant lineage.
    Route::get('/validation-sessions', ValidationSessionIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:validation.read', 'throttle:auth.authenticated',
    ]);

    // [VAL-03] Create a mission-scoped field validation session.
    Route::post('/validation-sessions', ValidationSessionStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:validation.create', 'throttle:auth.authenticated',
    ]);

    // [VAL-04] Return validation workspace context, evidence and safe layer metadata.
    Route::get('/validation-sessions/{session}', ValidationSessionShowController::class)
        ->whereUuid('session')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:validation.read', 'throttle:auth.authenticated',
        ]);

    // [GT-01] Create a manual field tree record within a tenant-scoped open session.
    Route::post('/validation-sessions/{session}/ground-truth', GroundTruthStoreController::class)
        ->whereUuid('session')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:validation.record_ground_truth', 'throttle:auth.authenticated',
        ]);

    // [MATCH-01] Store a matched, corrected, false-positive, or false-negative decision.
    Route::post('/validation-sessions/{session}/decisions', ValidationDecisionStoreController::class)
        ->whereUuid('session')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:validation.decide', 'throttle:auth.authenticated',
        ]);

    // [ACC-01] Recompute authoritative validation-session metrics.
    Route::post('/validation-sessions/{session}/accuracy/recompute', AccuracyRecomputeController::class)
        ->whereUuid('session')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:accuracy.recompute', 'throttle:auth.authenticated',
        ]);

    // [VAL-05] Complete a validation session after decisions and fresh metrics.
    Route::post('/validation-sessions/{session}/complete', ValidationSessionCompleteController::class)
        ->whereUuid('session')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:validation.complete', 'throttle:auth.authenticated',
        ]);

    // [SDS-01] POST /api/v1/flights/{id}/sensor-datasets/uploads
    Route::post('/flights/{flight}/sensor-datasets/uploads', SensorDatasetUploadInitiateController::class)
        ->whereUuid('flight')->middleware(['auth:sanctum', EnsureActiveIdentity::class, 'permission:media.upload', 'throttle:auth.authenticated']);

    // [SDS-02] POST /api/v1/sensor-datasets/uploads/{uploadId}/complete
    Route::post('/sensor-datasets/uploads/{upload}/complete', SensorDatasetUploadCompleteController::class)
        ->whereUuid('upload')->middleware(['auth:sanctum', EnsureActiveIdentity::class, 'permission:media.upload', 'throttle:auth.authenticated']);

    // [AUD-01] GET /api/v1/audit-logs
    Route::get('/audit-logs', AuditLogIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:audit.read', 'throttle:auth.authenticated',
    ]);

    // [AUD-02] GET /api/v1/audit-logs/{id}
    Route::get('/audit-logs/{audit}', AuditLogShowController::class)
        ->whereUuid('audit')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:audit.read', 'throttle:auth.authenticated',
        ]);

    // [DATASET-01] GET /api/v1/training-datasets
    Route::get('/training-datasets', TrainingDatasetIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_models.read', 'throttle:auth.authenticated',
    ]);

    // [DATASET-02] POST /api/v1/training-datasets
    Route::post('/training-datasets', TrainingDatasetStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_models.manage', 'throttle:auth.authenticated',
    ]);

    // [DATASET-03] POST /api/v1/training-datasets/{id}/items
    Route::post('/training-datasets/{dataset}/items', TrainingDatasetItemStoreController::class)
        ->whereUuid('dataset')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [ANN-01] GET /api/v1/annotation/projects
    Route::get('/annotation/projects', AnnotationProjectIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_models.read', 'throttle:auth.authenticated',
    ]);

    // [ANN-02] POST /api/v1/annotation/projects
    Route::post('/annotation/projects', AnnotationProjectStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_models.manage', 'throttle:auth.authenticated',
    ]);

    // [ANN-03] PUT /api/v1/annotation/items/{id}/objects
    Route::put('/annotation/items/{item}/objects', AnnotationObjectReplaceController::class)
        ->whereUuid('item')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [ANN-04] POST /api/v1/annotation/projects/{id}/exports
    Route::post('/annotation/projects/{project}/exports', AnnotationExportStoreController::class)
        ->whereUuid('project')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [NOTIF-01] GET /api/v1/notifications
    Route::get('/notifications', NotificationIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:notifications.read', 'throttle:auth.authenticated',
    ]);

    // [NOTIF-02] GET /api/v1/notifications/unread-count
    Route::get('/notifications/unread-count', NotificationUnreadCountController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:notifications.read', 'throttle:auth.authenticated',
    ]);

    // [NOTIF-03] POST /api/v1/notifications/{id}/read
    Route::post('/notifications/{notification}/read', NotificationReadController::class)
        ->whereUuid('notification')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:notifications.read', 'throttle:auth.authenticated',
        ]);

    // [RPT-01] GET /api/v1/reports
    Route::get('/reports', ReportIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:reports.read', 'throttle:auth.authenticated',
    ]);

    // [RPT-02] POST /api/v1/reports
    Route::post('/reports', ReportStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:reports.create', 'throttle:auth.authenticated',
    ]);

    // [RPT-03] GET /api/v1/reports/{report}
    Route::get('/reports/{report}', ReportShowController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.read', 'throttle:auth.authenticated',
        ]);

    // [RPT-03b] GET /api/v1/reports/{report}/preview
    Route::get('/reports/{report}/preview', ReportPreviewController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.read', 'throttle:auth.authenticated',
        ]);

    // [RPT-05b] GET /api/v1/reports/{report}/download
    Route::get('/reports/{report}/download', ReportDownloadController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.read', 'throttle:auth.authenticated',
        ]);

    // [EXP-01b] GET /api/v1/reports/{report}/export-csv
    Route::get('/reports/{report}/export-csv', ReportCsvExportController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.export', 'permission:reports.generate',
            'throttle:auth.authenticated',
        ]);

    // [RPT-04] PATCH /api/v1/reports/{report}
    Route::patch('/reports/{report}', ReportUpdateController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.create', 'throttle:auth.authenticated',
        ]);

    // [RPT-05] POST /api/v1/reports/{report}/generate
    Route::post('/reports/{report}/generate', ReportGenerateController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.generate', 'throttle:auth.authenticated',
        ]);

    // [RPT-06] POST /api/v1/reports/{report}/approve
    Route::post('/reports/{report}/approve', ReportApprovalController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:reports.approve', 'throttle:auth.authenticated',
        ]);

    // [EXP-01] Queue a canonical mission-result export for one tenant report.
    Route::post('/reports/{report}/exports', ExportStoreController::class)
        ->whereUuid('report')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.export', 'permission:reports.generate',
            'throttle:auth.authenticated',
        ]);

    // [EXP-02] List safe completed-export registry metadata in current-tenant scope.
    Route::get('/exported-files', ExportedFileIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:exports.download', 'throttle:auth.authenticated',
    ]);

    // [EXP-03] Issue one audited short-lived URL for a tenant export artifact.
    Route::post('/exported-files/{exportedFile}/download', ExportDownloadController::class)
        ->whereUuid('exportedFile')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:exports.download', 'throttle:auth.authenticated',
        ]);

    // [DASH-01] Return role-scoped dashboard KPI aggregates.
    Route::get('/dashboard/overview', DashboardOverviewController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [DASH-02] Return tenant-scoped analytics for one visible mission.
    Route::get('/dashboard/missions/{mission}', MissionDashboardController::class)
        ->whereUuid('mission')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:results.read', 'throttle:auth.authenticated',
        ]);

    // [VIEW-01] GET /api/v1/dashboard/saved-views
    Route::get('/dashboard/saved-views', SavedViewIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [VIEW-02] POST /api/v1/dashboard/saved-views
    Route::post('/dashboard/saved-views', SavedViewStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [VIEW-03] PATCH /api/v1/dashboard/saved-views/{id}
    Route::patch('/dashboard/saved-views/{view}', SavedViewUpdateController::class)->whereUuid('view')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [VIEW-04] DELETE /api/v1/dashboard/saved-views/{id}
    Route::delete('/dashboard/saved-views/{view}', SavedViewDeleteController::class)->whereUuid('view')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [SHARE-01] GET /api/v1/share-links
    Route::get('/share-links', ShareLinkIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [SHARE-02] POST /api/v1/share-links
    Route::post('/share-links', ShareLinkStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [SHARE-03] DELETE /api/v1/share-links/{id}
    Route::delete('/share-links/{id}', ShareLinkDeleteController::class)->whereUuid('id')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:results.read', 'throttle:auth.authenticated',
    ]);

    // [SET-01] GET /api/v1/settings
    Route::get('/settings/runtime', RuntimeSettingController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class, 'throttle:auth.authenticated',
    ]);

    Route::get('/settings', SystemSettingIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:settings.manage', 'throttle:auth.authenticated',
    ]);

    // [SET-02] PUT /api/v1/settings/{key}
    Route::put('/settings/{key}', SystemSettingUpdateController::class)->where('key', '[A-Za-z0-9_.-]+')->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:settings.manage', 'throttle:auth.authenticated',
    ]);

    // [MODEL-01] GET /api/v1/ai-models
    Route::get('/ai-models', AiModelIndexController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_models.read', 'etag', 'throttle:auth.authenticated',
    ]);

    // [MODEL-02] GET /api/v1/ai-models/{id}
    Route::get('/ai-models/{model}', AiModelShowController::class)
        ->whereUuid('model')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.read', 'throttle:auth.authenticated',
        ]);

    // [MODEL-03] POST /api/v1/ai-models/{id}/versions/{versionId}/deploy
    Route::post('/ai-models/{model}/versions/{version}/deploy', AiModelVersionDeployController::class)
        ->whereUuid('model')->whereUuid('version')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [MODEL-04] PUT /api/v1/ai-models/{id}
    Route::put('/ai-models/{model}', AiModelUpdateController::class)
        ->whereUuid('model')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [MODEL-05] DELETE /api/v1/ai-models/{id}
    Route::delete('/ai-models/{model}', AiModelDestroyController::class)
        ->whereUuid('model')->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_models.manage', 'throttle:auth.authenticated',
        ]);

    // [AISVC-01] GET /api/v1/admin/ai-services
    Route::get('/admin/ai-services', AiServiceOverviewController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_services.manage', 'throttle:auth.authenticated',
    ]);

    // [AISVC-02] POST /api/v1/admin/ai-services
    Route::post('/admin/ai-services', AiServiceStoreController::class)->middleware([
        'auth:sanctum', EnsureActiveIdentity::class,
        'permission:ai_services.manage', 'throttle:auth.authenticated',
    ]);

    // [AISVC-03] POST /api/v1/admin/ai-services/{id}/test
    Route::post('/admin/ai-services/{service}/test', AiServiceHealthTestController::class)
        ->whereUuid('service')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_services.manage', 'throttle:auth.authenticated',
        ]);

    // [AISVC-04] POST /api/v1/admin/ai-services/{id}/synchronize
    Route::post('/admin/ai-services/{service}/synchronize', AiServiceSynchronizeController::class)
        ->whereUuid('service')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_services.manage', 'throttle:auth.authenticated',
        ]);

    // [SYNC-04] POST /api/v1/mobile/sync
    Route::post('/mobile/sync', MobileSyncController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);

    // [SYNC-05] GET /api/v1/mobile/sync/status
    Route::get('/mobile/sync/status', MobileSyncStatusController::class)->middleware([
        'auth:sanctum',
        EnsureActiveIdentity::class,
        'throttle:auth.authenticated',
    ]);
    // [AISVC-05] POST /api/v1/admin/ai-services/{id}/credentials
    Route::post('/admin/ai-services/{service}/credentials', AiServiceCredentialRotateController::class)
        ->whereUuid('service')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_services.manage', 'throttle:auth.authenticated',
        ]);

    // [AISVC-06] DELETE /api/v1/admin/ai-services/{id}
    Route::delete('/admin/ai-services/{service}', AiServiceDestroyController::class)
        ->whereUuid('service')
        ->middleware([
            'auth:sanctum', EnsureActiveIdentity::class,
            'permission:ai_services.manage', 'throttle:auth.authenticated',
        ]);

    // [ENV-01] POST /api/v1/flights/{flight}/environment-logs
    Route::post('/flights/{flight}/environment-logs', EnvironmentLogStoreController::class)
        ->whereUuid('flight')
        ->middleware([
            'auth:sanctum',
            EnsureActiveIdentity::class,
            'permission:flights.update',
            'throttle:auth.authenticated',
        ]);
});
