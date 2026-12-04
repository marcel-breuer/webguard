@extends('layouts.mail')

@section('title', __('mail.public_status_page_announcement.title'))
@section('eyebrow', __('mail.general.notification_eyebrow'))

@section('content')
    <p>{{ __('mail.public_status_page_announcement.intro', ['statusPageName' => $statusPage->name]) }}</p>

    <h2>{{ $announcement->title }}</h2>
    {!! \Illuminate\Mail\Markdown::parse($announcement->message) !!}

    <p>
        <a href="{{ $statusPageUrl }}" class="mail-button">{{ __('mail.public_status_page_announcement.button_text') }}</a>
    </p>

    <p><a href="{{ $unsubscribeUrl }}">{{ __('mail.public_status_page_announcement.unsubscribe_text') }}</a></p>

    <p>{{ __('mail.public_status_page_announcement.salutation') }}<br>
    {{ config('app.name') }}</p>
@endsection
