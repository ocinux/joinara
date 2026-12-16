<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Masuk — Joinara</title>
    <link rel="manifest" href="/manifest.webmanifest" />
    <link rel="icon" href="/icons/icon-192.png" />
    <link rel="stylesheet" href="/css/app.css" />
    <meta name="theme-color" content="#b65f4a" />
</head>
<body class="login-page">
<div class="login-shell">
    <section class="login-art"><a class="login-brand" href="{{ url('/') }}">JOINARA</a><div class="login-artwork"><img src="/images/invitation-frame.png" alt="Bingkai ilustrasi undangan pernikahan Joinara"><div class="login-art-copy"><span>Undangan digital</span><strong>Ruang kecil<br>untuk cerita besar.</strong></div></div><p class="login-quote">Buat, bagikan, dan rayakan cerita kalian dengan cara yang terasa personal.</p></section>
    <section class="login-panel"><a class="back-link" href="{{ url('/') }}">← Kembali ke Joinara</a><div class="login-form-wrap"><p class="eyebrow">Ruang kerja pasangan</p><h1>Selamat datang<br>kembali.</h1><p class="login-lead">Masuk untuk melanjutkan undangan dan mengatur detail hari istimewa kalian.</p>
        @if ($errors->any())<p class="error login-error">Email atau password belum cocok. Coba lagi.</p>@endif
        <form method="POST" action="{{ route('login') }}">@csrf<label class="label" for="email">Email</label><input id="email" type="email" name="email" required autofocus value="{{ old('email') }}" autocomplete="email" placeholder="nama@email.com" /><label class="label" for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Masukkan password" /><button class="login-button" type="submit">Masuk ke dashboard <span>→</span></button></form>
        <p class="login-note">Belum punya akun? Hubungi tim Joinara untuk mulai.</p>
    </div></section>
</div>
</body>
</html>
