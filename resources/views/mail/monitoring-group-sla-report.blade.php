@extends('layouts.mail')

@section('title', __('mail.monitoring_group_sla_report.heading', ['group' => $monitoringGroup->name]))
@section('eyebrow', __('mail.general.notification_eyebrow'))

@section('content')
    <p>{{ __('mail.monitoring_group_sla_report.summary', ['period' => $report['period_start']->locale(app()->getLocale())->translatedFormat('F Y')]) }}</p>

    <table class="digest-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
        <tbody>
            <tr><th>{{ __('mail.monitoring_group_sla_report.target', ['target' => number_format($report['target_percentage'], 2)]) }}</th></tr>
            <tr><td>{{ __('mail.monitoring_group_sla_report.actual', ['actual' => $report['uptime_percentage'] === null ? __('mail.monitoring_group_sla_report.no_data') : number_format($report['uptime_percentage'], 2)]) }}</td></tr>
            <tr><td>{{ __('mail.monitoring_group_sla_report.result', ['result' => $report['meets_target'] === null ? __('mail.monitoring_group_sla_report.no_data') : ($report['meets_target'] ? __('mail.monitoring_group_sla_report.met') : __('mail.monitoring_group_sla_report.missed'))]) }}</td></tr>
        </tbody>
    </table>

    <p>{{ __('mail.monitoring_group_sla_report.attachment') }}</p>
    <p>{{ config('app.name') }}</p>
@endsection
