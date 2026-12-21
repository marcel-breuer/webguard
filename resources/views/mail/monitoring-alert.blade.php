@extends('layouts.mail')

@section('title', $isTest ? __('mail.monitoring_alert.test_title') : $eventLabel)
@section('eyebrow', __('mail.general.notification_eyebrow'))
@if (! $isTest && in_array($eventType, ['incident', 'recovery', 'performance_degraded'], true))
    @section('headline')
        {{ $monitoringName }} <span style="color:{{ $eventType === 'incident' ? '#f87171' : ($eventType === 'recovery' ? '#86efac' : '#fcd34d') }};">{{ __('mail.monitoring_alert.headlines.' . $eventType) }}</span>
    @endsection
@endif

@section('content')
    <p>{{ __('mail.monitoring_alert.greeting', ['userName' => $user->name]) }}</p>

    <p>{{ $intro }}</p>

    @unless ($isTest)
        <table class="alert-details" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:4px 0 20px;border-collapse:separate;border-spacing:0 8px;">
            <tbody>
                <tr>
                    <td class="alert-detail-cell" width="50%" style="width:50%;padding:12px;background-color:#f5f3fa;border-radius:8px 0 0 8px;">
                        <span style="display:block;margin-bottom:3px;color:#686b86;font-size:11px;">{{ __('mail.monitoring_alert.event_label') }}</span>
                        <strong style="color:#1d2036;font-size:14px;">{{ $eventLabel }}</strong>
                    </td>
                    <td class="alert-detail-cell" width="50%" style="width:50%;padding:12px;background-color:#f5f3fa;border-radius:0 8px 8px 0;">
                        <span style="display:block;margin-bottom:3px;color:#686b86;font-size:11px;">{{ __('mail.monitoring_alert.severity_label') }}</span>
                        <strong style="color:#1d2036;font-size:14px;">{{ $severityLabel }}</strong>
                    </td>
                </tr>
                @if ($monitoringName)
                    <tr>
                        <td class="alert-detail-cell" colspan="2" style="padding:12px;background-color:#f5f3fa;border-radius:8px;">
                            <span style="display:block;margin-bottom:3px;color:#686b86;font-size:11px;">{{ __('mail.monitoring_alert.monitoring_label') }}</span>
                            <strong style="color:#1d2036;font-size:14px;">{{ $monitoringName }}</strong>
                        </td>
                    </tr>
                @endif
                @if ($monitoringTarget)
                    <tr>
                        <td class="alert-detail-cell" colspan="2" style="padding:12px;background-color:#f5f3fa;border-radius:8px;">
                            <span style="display:block;margin-bottom:3px;color:#686b86;font-size:11px;">{{ __('mail.monitoring_alert.target_label') }}</span>
                            <strong style="color:#1d2036;font-family:monospace;font-size:13px;overflow-wrap:anywhere;word-break:break-word;">{{ $monitoringTarget }}</strong>
                        </td>
                    </tr>
                @endif
                @if ($occurredAt)
                    <tr>
                        <td class="alert-detail-cell" colspan="2" style="padding:12px;background-color:#f5f3fa;border-radius:8px;">
                            <span style="display:block;margin-bottom:3px;color:#686b86;font-size:11px;">{{ __('mail.monitoring_alert.occurred_at_label') }}</span>
                            <strong style="color:#1d2036;font-size:14px;">{{ $occurredAt }}</strong>
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endunless

    @if ($evidence)
        <h2>{{ __('mail.monitoring_alert.evidence_heading') }}</h2>
        <p>{{ __('mail.monitoring_alert.evidence_summary', [
            'classification' => $evidence['classification'],
            'failed_count' => $evidence['failed_count'],
            'reporting' => $evidence['reporting'],
            'total' => $evidence['total'],
            'required' => $evidence['required'],
        ]) }}</p>

        @if ($evidence['locations'] !== [])
            <table class="digest-table" width="100%" cellpadding="8" cellspacing="0" role="table">
                <thead>
                    <tr>
                        <th align="left">{{ __('mail.monitoring_alert.location_label') }}</th>
                        <th align="left">{{ __('mail.monitoring_alert.location_status_label') }}</th>
                        <th align="left">{{ __('mail.monitoring_alert.checked_at_label') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($evidence['locations'] as $location)
                        <tr>
                            <td>{{ $location['code'] }}</td>
                            <td>{{ $location['status'] }}</td>
                            <td>{{ $location['checked_at'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @elseif (! $isTest && $details !== '')
        <p>{{ $details }}</p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 14px;">
        <tr>
            <td bgcolor="#7e22ce" style="border-radius:24px;background-color:#7e22ce;">
                <a href="{{ $acknowledgementUrl ?? $actionUrl }}" class="mail-button" style="display:inline-block;padding:12px 20px;border:1px solid #7e22ce;border-radius:24px;color:#ffffff;font-size:14px;font-weight:700;line-height:20px;text-decoration:none;">{{ $isTest ? __('mail.monitoring_alert.settings_button_text') : ($acknowledgementUrl ? __('incident_acknowledgement.confirm') : __('mail.monitoring_alert.button_text')) }}</a>
            </td>
            @unless ($isTest)
                <td width="10" style="width:10px;"></td>
                <td style="border:1px solid #c5c3d6;border-radius:24px;background-color:#ffffff;">
                    <a href="{{ rtrim((string) config('app.url'), '/') }}/profile/notifications" class="mail-secondary-button" style="display:inline-block;padding:11px 18px;border-radius:24px;color:#393d56;font-size:14px;font-weight:700;line-height:20px;text-decoration:none;">{{ __('mail.monitoring_alert.preferences_button_text') }}</a>
                </td>
            @endunless
        </tr>
    </table>

    <p>{{ __('mail.monitoring_alert.manage_text') }}</p>

    <p>{{ __('mail.monitoring_alert.salutation') }}<br>
    {{ __('mail.general.team_name') }}</p>
@endsection
