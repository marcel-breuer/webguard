<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('incident_acknowledgement.title') }}</title>
</head>
<body style="font-family:system-ui,sans-serif;max-width:38rem;margin:10vh auto;padding:0 1.25rem;color:#1d2036;line-height:1.5">
    <main>
        <h1>{{ __('incident_acknowledgement.title') }}</h1>
        @if ($alreadyAcknowledged)
            <p>{{ __('incident_acknowledgement.already_acknowledged') }}</p>
        @elseif (! $open)
            <p>{{ __('incident_acknowledgement.resolved') }}</p>
        @else
            <p>{{ __('incident_acknowledgement.confirmation') }}</p>
            <form method="post" action="{{ $postUrl }}">
                @csrf
                <button type="submit">{{ __('incident_acknowledgement.confirm') }}</button>
            </form>
        @endif
    </main>
</body>
</html>
