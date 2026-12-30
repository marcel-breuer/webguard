<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\Ui\AdminWorkspaceController;
use App\Http\Controllers\Api\Internal\Ui\AppearanceController;
use App\Http\Controllers\Api\Internal\Ui\DashboardController;
use App\Http\Controllers\Api\Internal\Ui\EscalationPolicyController;
use App\Http\Controllers\Api\Internal\Ui\IncidentAcknowledgementController;
use App\Http\Controllers\Api\Internal\Ui\IncidentAnalyticsController;
use App\Http\Controllers\Api\Internal\Ui\IncidentDiagnosisController;
use App\Http\Controllers\Api\Internal\Ui\IncidentWorkspaceController;
use App\Http\Controllers\Api\Internal\Ui\LocaleController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringBulkActionController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringCardsController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringDetailDataController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringFormOptionsController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringGroupIndexController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringGroupSlaReportController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringIndexController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringManagementController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringOwnershipController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringSavedViewController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringSearchController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringShowController;
use App\Http\Controllers\Api\Internal\Ui\MonitoringTagController;
use App\Http\Controllers\Api\Internal\Ui\NotificationInboxController;
use App\Http\Controllers\Api\Internal\Ui\NotificationSettingsController;
use App\Http\Controllers\Api\Internal\Ui\OAuthConsentController;
use App\Http\Controllers\Api\Internal\Ui\OAuthGrantController;
use App\Http\Controllers\Api\Internal\Ui\OnboardingController;
use App\Http\Controllers\Api\Internal\Ui\OnCallScheduleController;
use App\Http\Controllers\Api\Internal\Ui\PasswordController;
use App\Http\Controllers\Api\Internal\Ui\ProfileApiKeyController;
use App\Http\Controllers\Api\Internal\Ui\ProfileController;
use App\Http\Controllers\Api\Internal\Ui\ProfileDeletionController;
use App\Http\Controllers\Api\Internal\Ui\SessionController;
use App\Http\Controllers\Api\Internal\Ui\StatusPageManagementController;
use App\Http\Controllers\Api\Internal\Ui\StatusPageWebhookController;
use App\Http\Controllers\Api\Internal\Ui\TeamIndexController;
use App\Http\Controllers\Api\Internal\Ui\TeamStoreController;
use App\Http\Controllers\Api\Internal\Ui\TeamWorkspaceController;
use App\Http\Controllers\Api\Metrics\PrometheusMetricsController;
use App\Http\Controllers\Api\Mobile\MobileMaintenanceController;
use App\Http\Controllers\Api\Mobile\MobileMonitoringGroupController;
use App\Http\Controllers\Api\Mobile\MobileMonitoringNotificationPreferenceController;
use App\Http\Controllers\Api\Mobile\MobileStatusPageWorkspaceController;
use App\Http\Controllers\Api\MonitoringConfigController;
use App\Http\Controllers\Api\MonitoringImportController;
use App\Http\Middleware\MeasureInternalUiRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(MeasureInternalUiRequest::class)->group(function (): void {
    Route::get('/oauth/authorization-request', [OAuthConsentController::class, 'show'])->middleware('role:member,admin')->name('oauth.authorization-request');
    Route::post('/oauth/authorize', [OAuthConsentController::class, 'store'])->middleware(['role:member,admin', 'throttle:20,1'])->name('oauth.authorize');
    Route::get('/oauth/grants', [OAuthGrantController::class, 'index'])->middleware('role:member,admin')->name('oauth.grants.index');
    Route::delete('/oauth/grants/{grant}', [OAuthGrantController::class, 'destroy'])->middleware('role:member,admin')->name('oauth.grants.destroy');
    Route::get('/session', [SessionController::class, 'show'])->name('session.show');
    Route::post('/session/logout', [SessionController::class, 'destroy'])->name('session.destroy');
    Route::patch('/onboarding', OnboardingController::class)
        ->middleware('role:member')
        ->name('onboarding.update');
    Route::patch('/appearance', AppearanceController::class)
        ->middleware('role:member,admin,demo')
        ->name('appearance.update');
    Route::patch('/locale', LocaleController::class)
        ->middleware('role:member,admin,demo')
        ->name('locale.update');
    Route::patch('/profile', [ProfileController::class, 'update'])
        ->middleware('role:member,admin')
        ->name('profile.update');
    Route::patch('/profile/preferences', [ProfileController::class, 'updatePreferences'])
        ->middleware('role:member,admin')
        ->name('profile.preferences.update');
    Route::put('/profile/password', [PasswordController::class, 'update'])
        ->middleware('role:member,admin')
        ->name('profile.password.update');
    Route::get('/profile/api-keys', [ProfileApiKeyController::class, 'index'])
        ->middleware('role:member,admin')
        ->name('profile.api-keys.index');
    Route::post('/profile/api-keys', [ProfileApiKeyController::class, 'store'])
        ->middleware('role:member,admin')
        ->name('profile.api-keys.store');
    Route::delete('/profile/api-keys/{apiKey}', [ProfileApiKeyController::class, 'destroy'])
        ->middleware('role:member,admin')
        ->whereNumber('apiKey')
        ->name('profile.api-keys.destroy');
    Route::delete('/profile/account', ProfileDeletionController::class)
        ->middleware('role:member,admin')
        ->name('profile.destroy');
    Route::get('/profile/notification-settings', [NotificationSettingsController::class, 'show'])
        ->middleware('role:member,admin,demo')
        ->name('profile.notification-settings.show');
    Route::patch('/profile/notification-settings', [NotificationSettingsController::class, 'update'])
        ->middleware('role:member,admin')
        ->name('profile.notification-settings.update');
    Route::post('/profile/notification-settings/{channel}/test', [NotificationSettingsController::class, 'test'])
        ->middleware('role:member,admin')
        ->name('profile.notification-settings.test');

    Route::middleware('auth:web')->group(function (): void {});

    Route::middleware('verified')->group(function (): void {
        Route::prefix('admin')->middleware('role:admin')->as('admin.')->group(function (): void {
            Route::get('/dashboard', [AdminWorkspaceController::class, 'dashboard'])->name('dashboard');
            Route::get('/users', [AdminWorkspaceController::class, 'users'])->name('users.index');
            Route::post('/users', [AdminWorkspaceController::class, 'storeUser'])->name('users.store');
            Route::patch('/users/{user}', [AdminWorkspaceController::class, 'updateUser'])->name('users.update');
            Route::post('/users/{user}/verify', [AdminWorkspaceController::class, 'verifyUser'])->name('users.verify');
            Route::post('/users/{user}/suspend', [AdminWorkspaceController::class, 'suspendUser'])->name('users.suspend');
            Route::post('/users/{user}/unsuspend', [AdminWorkspaceController::class, 'unsuspendUser'])->name('users.unsuspend');
            Route::delete('/users/{user}', [AdminWorkspaceController::class, 'destroyUser'])->name('users.destroy');
            Route::get('/packages', [AdminWorkspaceController::class, 'packages'])->name('packages.index');
            Route::post('/packages', [AdminWorkspaceController::class, 'storePackage'])->name('packages.store');
            Route::patch('/packages/{package}', [AdminWorkspaceController::class, 'updatePackage'])->name('packages.update');
            Route::delete('/packages/{package}', [AdminWorkspaceController::class, 'destroyPackage'])->name('packages.destroy');
            Route::get('/server-instances', [AdminWorkspaceController::class, 'serverInstances'])->name('server-instances.index');
            Route::post('/server-instances', [AdminWorkspaceController::class, 'storeServerInstance'])->name('server-instances.store');
            Route::patch('/server-instances/{serverInstance}', [AdminWorkspaceController::class, 'updateServerInstance'])->name('server-instances.update');
            Route::delete('/server-instances/{serverInstance}', [AdminWorkspaceController::class, 'destroyServerInstance'])->name('server-instances.destroy');
            Route::get('/api-logs', [AdminWorkspaceController::class, 'apiLogs'])->name('api-logs.index');
            Route::get('/activity-logs', [AdminWorkspaceController::class, 'activityLogs'])->name('activity-logs.index');
        });

        Route::get('/teams', TeamIndexController::class)->name('teams.index');
        Route::post('/teams', TeamStoreController::class)->name('teams.store');
        Route::get('/teams/{team}', [TeamWorkspaceController::class, 'show'])->name('teams.show');
        Route::middleware('auth:web')->group(function (): void {
            Route::get('/teams/{team}/my-shifts', [OnCallScheduleController::class, 'myShifts'])->name('teams.my-shifts');
            Route::post('/teams/{team}/on-call-calendar-link', [OnCallScheduleController::class, 'calendarLink'])->name('teams.on-call-calendar-link');
        });
        Route::get('/teams/{team}/on-call-schedules', [OnCallScheduleController::class, 'index'])->name('teams.on-call-schedules.index');
        Route::post('/teams/{team}/on-call-schedules', [OnCallScheduleController::class, 'store'])->name('teams.on-call-schedules.store');
        Route::get('/teams/{team}/on-call-schedules/{schedule}', [OnCallScheduleController::class, 'show'])->name('teams.on-call-schedules.show');
        Route::patch('/teams/{team}/on-call-schedules/{schedule}', [OnCallScheduleController::class, 'update'])->name('teams.on-call-schedules.update');
        Route::delete('/teams/{team}/on-call-schedules/{schedule}', [OnCallScheduleController::class, 'destroy'])->name('teams.on-call-schedules.destroy');
        Route::get('/teams/{team}/on-call-schedules/{schedule}/current', [OnCallScheduleController::class, 'current'])->name('teams.on-call-schedules.current');
        Route::get('/teams/{team}/on-call-schedules/{schedule}/shifts', [OnCallScheduleController::class, 'shifts'])->name('teams.on-call-schedules.shifts');
        Route::post('/teams/{team}/on-call-schedules/{schedule}/overrides', [OnCallScheduleController::class, 'storeOverride'])->name('teams.on-call-schedules.overrides.store');
        Route::delete('/teams/{team}/on-call-schedules/{schedule}/overrides/{override}', [OnCallScheduleController::class, 'destroyOverride'])->name('teams.on-call-schedules.overrides.destroy');
        Route::get('/teams/{team}/escalation-policies', [EscalationPolicyController::class, 'index'])->name('teams.escalation-policies.index');
        Route::post('/teams/{team}/escalation-policies', [EscalationPolicyController::class, 'store'])->name('teams.escalation-policies.store');
        Route::get('/teams/{team}/escalation-policies/{policy}', [EscalationPolicyController::class, 'show'])->name('teams.escalation-policies.show');
        Route::patch('/teams/{team}/escalation-policies/{policy}', [EscalationPolicyController::class, 'update'])->name('teams.escalation-policies.update');
        Route::delete('/teams/{team}/escalation-policies/{policy}', [EscalationPolicyController::class, 'destroy'])->name('teams.escalation-policies.destroy');
        Route::post('/teams/{team}/escalation-policies/{policy}/preview', [EscalationPolicyController::class, 'preview'])->name('teams.escalation-policies.preview');
        Route::get('/teams/{team}/members', [TeamWorkspaceController::class, 'show'])->name('teams.members.index');
        Route::get('/teams/{team}/invitations', [TeamWorkspaceController::class, 'show'])->name('teams.invitations.index');
        Route::patch('/teams/{team}', [TeamWorkspaceController::class, 'update'])->name('teams.update');
        Route::delete('/teams/{team}', [TeamWorkspaceController::class, 'destroy'])->name('teams.destroy');
        Route::patch('/teams/{team}/members/{teamMembership}', [TeamWorkspaceController::class, 'updateMember'])->name('teams.members.update');
        Route::delete('/teams/{team}/members/{teamMembership}', [TeamWorkspaceController::class, 'destroyMember'])->name('teams.members.destroy');
        Route::post('/teams/{team}/invitations', [TeamWorkspaceController::class, 'invite'])->name('teams.invitations.store');
        Route::delete('/teams/{team}/invitations/{teamInvitation}', [TeamWorkspaceController::class, 'destroyInvitation'])->name('teams.invitations.destroy');
        Route::delete('/teams/{team}/leave', [TeamWorkspaceController::class, 'leave'])->name('teams.leave');
        Route::get('/notifications', [NotificationInboxController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/read-all', [NotificationInboxController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationInboxController::class, 'markRead'])->name('notifications.read');
        Route::get('/status-pages', [MobileStatusPageWorkspaceController::class, 'index'])->name('status-pages.index');
        Route::get('/status-pages/options', [StatusPageManagementController::class, 'options'])->name('status-pages.options');
        Route::post('/status-pages', [StatusPageManagementController::class, 'store'])->name('status-pages.store');
        Route::get('/status-pages/{statusPage}', [MobileStatusPageWorkspaceController::class, 'show'])->name('status-pages.show');
        Route::patch('/status-pages/{statusPage}', [StatusPageManagementController::class, 'update'])->name('status-pages.update');
        Route::delete('/status-pages/{statusPage}', [StatusPageManagementController::class, 'destroy'])->name('status-pages.destroy');
        Route::post('/status-pages/{statusPage}/logo', [StatusPageManagementController::class, 'uploadLogo'])->middleware('role:member,admin')->name('status-pages.logo.store');
        Route::get('/status-pages/{statusPage}/webhooks', [StatusPageWebhookController::class, 'index'])->middleware('role:member,admin')->name('status-pages.webhooks.index');
        Route::post('/status-pages/{statusPage}/webhooks', [StatusPageWebhookController::class, 'store'])->middleware('role:member,admin')->name('status-pages.webhooks.store');
        Route::patch('/status-pages/{statusPage}/webhooks/{webhook}', [StatusPageWebhookController::class, 'update'])->middleware('role:member,admin')->name('status-pages.webhooks.update');
        Route::delete('/status-pages/{statusPage}/webhooks/{webhook}', [StatusPageWebhookController::class, 'destroy'])->middleware('role:member,admin')->name('status-pages.webhooks.destroy');
        Route::post('/status-pages/{statusPage}/webhooks/{webhook}/test', [StatusPageWebhookController::class, 'test'])->middleware(['role:member,admin', 'throttle:10,1'])->name('status-pages.webhooks.test');
        Route::delete('/status-pages/{statusPage}/logo', [StatusPageManagementController::class, 'deleteLogo'])->middleware('role:member,admin')->name('status-pages.logo.destroy');
        Route::patch('/status-pages/{statusPage}/publication', [MobileStatusPageWorkspaceController::class, 'updatePublication'])->name('status-pages.publication.update');
        Route::post('/status-pages/{statusPage}/announcements', [MobileStatusPageWorkspaceController::class, 'storeAnnouncement'])->name('status-pages.announcements.store');
        Route::patch('/status-pages/{statusPage}/announcements/{announcement}', [MobileStatusPageWorkspaceController::class, 'updateAnnouncement'])->name('status-pages.announcements.update');
        Route::delete('/status-pages/{statusPage}/announcements/{announcement}', [MobileStatusPageWorkspaceController::class, 'dismissAnnouncement'])->name('status-pages.announcements.dismiss');
        Route::get('/status-pages/{statusPage}/incidents', [MobileStatusPageWorkspaceController::class, 'incidents'])->name('status-pages.incidents.index');
        Route::get('/status-pages/{statusPage}/incidents/{incident}', [MobileStatusPageWorkspaceController::class, 'showIncident'])->name('status-pages.incidents.show');
        Route::post('/status-pages/{statusPage}/incidents/{incident}/updates', [MobileStatusPageWorkspaceController::class, 'storeIncidentUpdate'])->name('status-pages.incidents.updates.store');
        Route::patch('/status-pages/{statusPage}/incidents/{incident}/updates/{incidentUpdate}', [MobileStatusPageWorkspaceController::class, 'updateIncidentUpdate'])->name('status-pages.incidents.updates.update');
        Route::delete('/status-pages/{statusPage}/incidents/{incident}/updates/{incidentUpdate}', [MobileStatusPageWorkspaceController::class, 'suppressIncidentUpdate'])->name('status-pages.incidents.updates.suppress');
        Route::patch('/status-pages/{statusPage}/incidents/{incident}/metadata', [MobileStatusPageWorkspaceController::class, 'updateMetadata'])->name('status-pages.incidents.metadata.update');
        Route::patch('/status-pages/{statusPage}/incidents/{incident}/review', [MobileStatusPageWorkspaceController::class, 'updateReview'])->name('status-pages.incidents.review.update');
        Route::post('/status-pages/{statusPage}/incidents/{incident}/follow-ups', [MobileStatusPageWorkspaceController::class, 'storeFollowUp'])->name('status-pages.incidents.follow-ups.store');
        Route::patch('/status-pages/{statusPage}/incidents/{incident}/follow-ups/{incidentFollowUp}', [MobileStatusPageWorkspaceController::class, 'updateFollowUp'])->name('status-pages.incidents.follow-ups.update');
        Route::delete('/status-pages/{statusPage}/incidents/{incident}/follow-ups/{incidentFollowUp}', [MobileStatusPageWorkspaceController::class, 'destroyFollowUp'])->name('status-pages.incidents.follow-ups.destroy');
        Route::post('/status-pages/{statusPage}/incidents/{incident}/timeline', [MobileStatusPageWorkspaceController::class, 'storeTimelineEvent'])->name('status-pages.incidents.timeline.store');
        Route::patch('/status-pages/{statusPage}/incidents/{incident}/timeline/{incidentTimelineEvent}', [MobileStatusPageWorkspaceController::class, 'updateTimelineEvent'])->name('status-pages.incidents.timeline.update');
        Route::delete('/status-pages/{statusPage}/incidents/{incident}/timeline/{incidentTimelineEvent}', [MobileStatusPageWorkspaceController::class, 'destroyTimelineEvent'])->name('status-pages.incidents.timeline.destroy');
        Route::get('/monitoring-groups', [MonitoringGroupIndexController::class, 'index'])->name('monitoring-groups.index');
        Route::get('/monitoring-groups/{monitoringGroup}/sla-report', MonitoringGroupSlaReportController::class)->name('monitoring-groups.sla-report');
        Route::get('/monitoring-groups/assignment-options', [MobileMonitoringGroupController::class, 'assignmentOptions'])->name('monitoring-groups.assignment-options');
        Route::post('/monitoring-groups', [MobileMonitoringGroupController::class, 'store'])->name('monitoring-groups.store');
        Route::get('/monitoring-groups/{monitoringGroup}', [MobileMonitoringGroupController::class, 'show'])->name('monitoring-groups.show');
        Route::patch('/monitoring-groups/{monitoringGroup}', [MobileMonitoringGroupController::class, 'update'])->name('monitoring-groups.update');
        Route::delete('/monitoring-groups/{monitoringGroup}', [MobileMonitoringGroupController::class, 'destroy'])->name('monitoring-groups.destroy');
        Route::get('/maintenance/capabilities', [MobileMaintenanceController::class, 'capabilities'])->name('maintenance.capabilities');
        Route::get('/maintenance/one-off', [MobileMaintenanceController::class, 'oneOffIndex'])->name('maintenance.one-off.index');
        Route::get('/maintenance/recurring', [MobileMaintenanceController::class, 'recurringIndex'])->name('maintenance.recurring.index');
        Route::post('/maintenance', [MobileMaintenanceController::class, 'store'])->middleware(App\Http\Middleware\ThrottleDemoSandbox::class)->name('maintenance.store');
        Route::patch('/maintenance/recurring/{maintenanceWindow}', [MobileMaintenanceController::class, 'updateRecurring'])->name('maintenance.recurring.update');
        Route::delete('/maintenance/one-off/{monitoring}', [MobileMaintenanceController::class, 'cancelOneOff'])->name('maintenance.one-off.destroy');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/metrics', PrometheusMetricsController::class)->name('metrics.index');
        Route::get('/incidents/analytics', IncidentAnalyticsController::class)->name('incidents.analytics');
        Route::get('/incidents', [IncidentDiagnosisController::class, 'index'])->name('incidents.index');
        Route::get('/incidents/open/diagnoses', [IncidentDiagnosisController::class, 'open'])->name('incidents.diagnoses.open');
        Route::get('/incidents/{incident}/diagnosis', [IncidentDiagnosisController::class, 'show'])->name('incidents.diagnosis.show');
        Route::post('/incidents/{incident}/diagnosis', [IncidentDiagnosisController::class, 'recompute'])->name('incidents.diagnosis.recompute');
        Route::get('/incidents/{incident}/workspace', [IncidentWorkspaceController::class, 'show'])->name('incidents.workspace.show');
        Route::post('/incidents/{incident}/acknowledge', IncidentAcknowledgementController::class)->middleware(App\Http\Middleware\ThrottleDemoSandbox::class)->name('incidents.acknowledge');
        Route::post('/monitoring-imports/preview', [MonitoringImportController::class, 'preview'])->middleware('throttle:10,1')->name('monitoring-imports.preview');
        Route::post('/monitoring-imports/confirm', [MonitoringImportController::class, 'confirm'])->middleware('throttle:10,1')->name('monitoring-imports.confirm');
        Route::get('/monitorings', MonitoringIndexController::class)->name('monitorings.index');
        Route::post('/monitorings/bulk', MonitoringBulkActionController::class)->name('monitorings.bulk');
        Route::get('/monitoring-saved-views', [MonitoringSavedViewController::class, 'index'])->name('monitoring-saved-views.index');
        Route::post('/monitoring-saved-views', [MonitoringSavedViewController::class, 'store'])->name('monitoring-saved-views.store');
        Route::delete('/monitoring-saved-views/{monitoringSavedView}', [MonitoringSavedViewController::class, 'destroy'])->name('monitoring-saved-views.destroy');
        Route::get('/monitoring-tags', [MonitoringTagController::class, 'index'])->name('monitoring-tags.index');
        Route::post('/monitoring-tags', [MonitoringTagController::class, 'store'])->name('monitoring-tags.store');
        Route::patch('/monitoring-tags/{monitoringTag}', [MonitoringTagController::class, 'update'])->name('monitoring-tags.update');
        Route::delete('/monitoring-tags/{monitoringTag}', [MonitoringTagController::class, 'destroy'])->name('monitoring-tags.destroy');
        Route::get('/monitorings/search', MonitoringSearchController::class)->name('monitorings.search');
        Route::get('/monitorings/form-options', [MonitoringFormOptionsController::class, 'create'])->name('monitorings.form-options');
        Route::post('/monitorings', [MonitoringManagementController::class, 'store'])->name('monitorings.store');
        Route::post('/config/plan', [MonitoringConfigController::class, 'plan'])->middleware('role:member,admin,demo')->name('config.plan');
        Route::post('/config/apply', [MonitoringConfigController::class, 'apply'])->middleware('role:member,admin')->name('config.apply');
        Route::get('/config/export', [MonitoringConfigController::class, 'export'])->middleware('role:member,admin')->name('config.export');
        Route::get('/monitorings/cards', MonitoringCardsController::class)->name('monitorings.cards');
        Route::get('/monitorings/{monitoring}/form-options', [MonitoringFormOptionsController::class, 'edit'])->name('monitorings.form-options.edit');
        Route::get('/monitorings/{monitoring}/detail-data', MonitoringDetailDataController::class)->name('monitorings.detail-data');
        Route::get('/monitorings/{monitoring}/notification-preferences', [MobileMonitoringNotificationPreferenceController::class, 'show'])->name('monitorings.notification-preferences.show');
        Route::patch('/monitorings/{monitoring}/notification-preferences', [MobileMonitoringNotificationPreferenceController::class, 'update'])->name('monitorings.notification-preferences.update');
        Route::post('/monitorings/{monitoring}/ownership/team', [MonitoringOwnershipController::class, 'moveToTeam'])->name('monitorings.ownership.team.store');
        Route::post('/monitorings/{monitoring}/ownership/private', [MonitoringOwnershipController::class, 'moveToPrivate'])->name('monitorings.ownership.private.store');
        Route::patch('/monitorings/{monitoring}', [MonitoringManagementController::class, 'update'])->name('monitorings.update');
        Route::delete('/monitorings/{monitoring}', [MonitoringManagementController::class, 'destroy'])->name('monitorings.destroy');
        Route::delete('/monitorings/{monitoring}/results', [MonitoringManagementController::class, 'resetResults'])->name('monitorings.results.destroy');
        Route::get('/monitorings/{monitoring}', MonitoringShowController::class)->name('monitorings.show');
    });
});
