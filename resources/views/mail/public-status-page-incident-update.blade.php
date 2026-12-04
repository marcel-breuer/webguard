@extends('layouts.mail')

@section('title', __('mail.public_status_page_incident_update.heading', ['statusPageName' => $statusPage->name]))
@section('eyebrow', __('mail.general.notification_eyebrow'))

@section('content')
    {!! \Illuminate\Mail\Markdown::parse($incidentUpdate->message) !!}

    <p><a href="{{ $statusPageUrl }}" class="mail-button">{{ __('mail.public_status_page_incident_update.view_status_page') }}</a></p>

    <p><a href="{{ $unsubscribeUrl }}">{{ __('mail.public_status_page_incident_update.unsubscribe_text') }}</a></p>

    <p>{{ config('app.name') }}</p>
@endsection
