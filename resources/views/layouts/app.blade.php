<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>@yield('title', 'Joinara')</title>
    <link rel="manifest" href="/manifest.webmanifest" />
    <link rel="icon" href="/icons/icon-192.png" />
    <link rel="stylesheet" href="/css/app.css" />
    <meta name="theme-color" content="#b65f4a" />
    @stack('head')
</head>
<body class="app-shell">
<header class="navbar"><div class="container nav-inner">
    <a class="brand" href="{{ route('dashboard') }}">JOINARA</a>
    <div class="nav-context">@yield('nav-title', 'Workspace')</div>
    <a href="{{ route('templates.index') }}">Templates</a>
    @hasSection('navbar-right')<div>@yield('navbar-right')</div>@endif
</div></header>
<div class="container app-content">
    @if (session('status'))<p class="status">{{ session('status') }}</p>@endif
    @yield('content')
    <p class="footer">Joinara · Undangan digital yang terasa personal.</p>
</div>
</body>
</html>
