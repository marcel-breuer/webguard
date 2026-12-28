@extends('layouts.mail')

@section('title', $title)

@section('content-cell-style', 'border-radius: 0 0 14px 14px;')

@section('content')
    <p>{{ $intro }}</p>
    <p style="margin: 24px 0">
        <a class="mail-button" href="{{ $url }}">{{ $action }}</a>
    </p>
    @isset($expiry)
        <p>{{ $expiry }}</p>
    @endisset
    <p>{{ $outro }}</p>
@endsection
