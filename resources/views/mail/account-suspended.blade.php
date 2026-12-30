@extends('layouts.mail')

@section('title', __('mail.account_suspended.subject'))

@section('content')
    <p>{{ __('mail.account_suspended.greeting', ['userName' => $user->name]) }}</p>
    <p>{{ __('mail.account_suspended.intro') }}</p>
    <p>{{ __('mail.account_suspended.login') }}</p>
    <p>{{ __('mail.account_suspended.monitoring') }}</p>
    <p>{{ __('mail.account_suspended.support') }}</p>
@endsection
