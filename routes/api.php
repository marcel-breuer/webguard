<?php

declare(strict_types=1);

use App\Http\Controllers\Api\External\ApiKeyController;
use App\Http\Controllers\Api\External\BearerServerHealthReportController;
use App\Http\Controllers\Api\External\PublicMonitoringLocationController;
use App\Http\Controllers\Api\Internal\Ui\EscalationPolicyController;
use App\Http\Controllers\Api\Internal\Ui\OnCallScheduleController;
use App\Http\Controllers\Api\FrontendTranslationController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\Mobile\MobileAuthController;
use App\Http\Controllers\Api\Monitoring\MonitoringAvailabilityController;
use App\Http\Controllers\Api\Monitoring\PublicMonitoringBadgeController;
use App\Http\Controllers\Api\MonitoringImportController;
use App\Http\Controllers\Api\PublicStatusPayloadController;
use App\Http\Controllers\Api\PublicStatusSubscriptionController;
use App\Http\Controllers\Api\ServerHealthReportController;
use App\Http\Controllers\Api\TwilioVoiceAcknowledgementController;
use App\Http\Middleware\RequireExternalApiAbility;
use App\Http\Middleware\TrackApiUsage;
use App\Http\Controllers\PublicStatusPageUptimeCalendarController;
use Illuminate\Support\Facades\Route;

Route::get('/public/monitorings/{monitoring}/badge', PublicMonitoringBadgeController::class)
    ->middleware('throttle:60,1')
    ->name('public.monitorings.badge');
Route::get('/public/monitorings/{monitoring}/uptime-calendar', [MonitoringAvailabilityController::class, 'uptimeCalendar'])
    ->name('public.monitorings.uptime-calendar');
Route::get('/public/status-pages/{statusPage}/uptime-calendar', PublicStatusPageUptimeCalendarController::class)
    ->name('public.status-pages.uptime-calendar');
Route::get('/public/status/{status}', PublicStatusPayloadController::class)
    ->middleware('throttle:60,1')
    ->name('public.status.show');
Route::get('/public/status-pages/{statusPage}/feed/{format}', [PublicStatusPayloadController::class, 'feed'])
    ->whereIn('format', ['rss', 'atom'])->name('public.status-pages.feed');
Route::post('/public/status/{status}/subscribers', PublicStatusSubscriptionController::class)
    ->middleware('throttle:6,1')
    ->name('public.status.subscribers.store');
Route::post('/public/status/{status}/subscribers/confirm/{token}', [PublicStatusSubscriptionController::class, 'confirm'])
    ->middleware('throttle:6,1')
    ->name('public.status.subscribers.confirm');
Route::delete('/public/status/{status}/subscribers/unsubscribe/{token}', [PublicStatusSubscriptionController::class, 'destroy'])
    ->middleware('throttle:6,1')
    ->name('public.status.subscribers.destroy');

Route::post('/server-health/{token}', ServerHealthReportController::class)
    ->middleware('throttle:60,1')
    ->name('server-health.store');

// Keep the pre-namespace-consolidation endpoint available for installed agents.
Route::post('/v1/server-health/{token}', ServerHealthReportController::class)
    ->middleware('throttle:60,1')
    ->name('server-health.legacy.store');

Route::get('/public/monitoring-locations', PublicMonitoringLocationController::class)
    ->middleware('throttle:60,1')
    ->name('public.monitoring-locations.index');

Route::post('/twilio/voice/acknowledge/{incident}/{user}', TwilioVoiceAcknowledgementController::class)
    ->middleware('throttle:60,1')
    ->name('twilio.voice.acknowledge');

Route::get('/translations', FrontendTranslationController::class)
    ->middleware('public.cache')
    ->name('translations.index');

Route::post('/server-health/monitorings/{monitoring}', BearerServerHealthReportController::class)
    ->middleware(['auth:sanctum', 'api-key.ability:server-health:write', 'throttle:60,1'])
    ->name('server-health.bearer.store');

Route::post('/v1/server-health/monitorings/{monitoring}', BearerServerHealthReportController::class)
    ->middleware(['auth:sanctum', 'api-key.ability:server-health:write', 'throttle:60,1'])
    ->name('server-health.bearer.legacy.store');

Route::any('/mcp', McpController::class)
    ->middleware([\App\Http\Middleware\AuthenticateMcpRequest::class, 'mcp.read', 'throttle:60,1'])
    ->name('mcp');

Route::group(['prefix' => 'api-keys', 'as' => 'api-keys.', 'middleware' => ['auth:sanctum', 'api-key.manage']], function (): void {
    Route::get('/', [ApiKeyController::class, 'index'])->name('index');
    Route::post('/', [ApiKeyController::class, 'store'])->name('store');
    Route::get('/{apiKey}', [ApiKeyController::class, 'show'])->whereNumber('apiKey')->name('show');
    Route::delete('/{apiKey}', [ApiKeyController::class, 'destroy'])->whereNumber('apiKey')->name('destroy');
});

Route::post('/mobile/login', [MobileAuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('mobile.login');

Route::group(['prefix' => 'mobile', 'as' => 'mobile.', 'middleware' => ['auth:sanctum', 'api-key.deny']], function (): void {
    Route::get('/me', [MobileAuthController::class, 'me'])->name('me');
    Route::post('/logout', [MobileAuthController::class, 'logout'])->name('logout');

    require __DIR__ . '/api/external.php';
});

Route::group(['as' => 'app.', 'middleware' => ['auth:sanctum', TrackApiUsage::class, RequireExternalApiAbility::class]], function (): void {
    Route::post('/monitoring-imports/preview', [MonitoringImportController::class, 'preview'])->middleware('throttle:10,1')->name('monitoring-imports.preview');
    Route::post('/monitoring-imports/confirm', [MonitoringImportController::class, 'confirm'])->middleware('throttle:10,1')->name('monitoring-imports.confirm');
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
});

require __DIR__ . '/api/instance.php';
