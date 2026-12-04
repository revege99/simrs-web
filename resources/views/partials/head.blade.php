<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.($applicationName ?? config('app.name', 'Laravel')) : ($applicationName ?? config('app.name', 'Laravel')) }}
</title>

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@unless($fixedLightAppearance ?? false)
    @fluxAppearance
@endunless
