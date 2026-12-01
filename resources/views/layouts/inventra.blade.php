<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F5F7FC">
    <title>@yield('title') · Inventra</title>
    <link rel="icon" href="{{ asset('images/Inventra.png') }}" type="image/png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="inventra">
    @section('masthead')
    <header class="site-header">
        <div class="site-shell header-inner">
            <a class="wordmark" href="{{ url('/') }}">
                <img src="{{ asset('images/Inventra logo with royal blue wordmark.png') }}" alt="Inventra" width="1920" height="822">
            </a>
        </div>
    </header>
    @show

    @yield('content')
</body>
</html>
