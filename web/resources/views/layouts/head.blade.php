<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light dark">

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Termtime') }}</title>

{{-- Set the theme before first paint so there is no flash. --}}
<script>
    (function () {
        var m = localStorage.getItem('tt-theme') || 'system';
        var dark = m === 'dark' || (m === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
