<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Joinara — Dashboard</title>
    <link rel="manifest" href="/manifest.webmanifest" />
    <link rel="icon" href="/icons/icon-192.png" />
    <link rel="stylesheet" href="/css/app.css" />
    <meta name="theme-color" content="#b65f4a" />
    <script>if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));</script>
</head>
<body class="app-shell">
<header class="navbar"><div class="container nav-inner"><a class="brand" href="{{ route('dashboard') }}">JOINARA</a><span class="nav-context">Workspace</span><form method="POST" action="{{ route('logout') }}">@csrf <button class="btn-nav" type="submit">Keluar</button></form></div></header>
<main class="container app-content">
    <section class="dashboard-hero">
        <div><p class="eyebrow">Ruang kerja undangan</p><h1>Halo, {{ auth()->user()->name }}.</h1><p class="lead">Siapkan satu ruang kecil untuk cerita besar kalian.</p><a class="btn" href="{{ route('events.index') }}">Kelola event</a></div>
        <div class="sample-art"><img src="/images/invitation-sample.png" alt="Contoh artwork undangan Joinara"><div class="sample-caption"><strong>Contoh gaya</strong><span>Hangat · personal · siap dibagikan</span></div></div>
    </section>
    <section class="dashboard-grid"><div class="card card-feature"><p class="eyebrow">Mulai dari sini</p><h2>Buat undangan yang terasa seperti kalian.</h2><p>Pilih detail acara, bagikan tautan, lalu pantau RSVP tamu dalam satu dashboard.</p><a class="text-link" href="{{ route('events.create') }}">Buat event baru →</a></div><div class="card card-note"><span class="note-mark">✦</span><h2>Tip kecil</h2><p>Gunakan satu foto favorit sebagai pembuka. Tamu langsung tahu, ini undangan yang dibuat dengan hati.</p></div></section>
    <p class="footer">Joinara · Undangan digital yang terasa personal.</p>
</main>
</body>
</html>
