<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Satu ruang untuk undangan, RSVP, dan foto tamu di setiap acara. Buat ruang event bersama Joinara.">
    <title>Joinara — Satu ruang untuk cerita di setiap acara</title>
    <style>
        :root{--ink:#20201d;--muted:#68665f;--paper:#f8f6f1;--cream:#eee9df;--accent:#b65f4a;--line:#d9d2c7;--sage:#d9e0d7;--blue:#d9e3ea;--gold:#e9dfbd}
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--paper);color:var(--ink);font-family:Georgia,'Times New Roman',serif}a{color:inherit;text-decoration:none}.wrap{width:min(1120px,calc(100% - 40px));margin:auto}
        header{display:flex;align-items:center;justify-content:space-between;padding:22px 0;border-bottom:1px solid var(--line);font-family:Arial,sans-serif}.brand{font-weight:700;letter-spacing:.08em;font-size:19px}.nav{display:flex;gap:22px;align-items:center;font-size:13px}.nav a:not(.button){color:var(--muted)}.button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;background:var(--ink);color:#fff;padding:13px 19px;border-radius:2px;font:600 13px Arial,sans-serif}.button.alt{background:transparent;color:var(--ink);border:1px solid var(--ink)}
        .hero{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center;padding:76px 0 92px}.eyebrow{font:600 11px Arial,sans-serif;letter-spacing:.16em;text-transform:uppercase;color:var(--accent)}h1{font-size:clamp(46px,6vw,78px);font-weight:400;line-height:.98;letter-spacing:-.055em;margin:18px 0 24px}h1 em{color:var(--accent);font-style:italic}.lead{font-size:19px;line-height:1.6;color:var(--muted);max-width:500px;margin:0 0 28px}.actions{display:flex;gap:12px;flex-wrap:wrap}
        .scene{position:relative;min-height:430px;border:1px solid var(--line);background:linear-gradient(145deg,#f0e8dc,#e1e7dd);overflow:hidden;isolation:isolate}.scene:before,.scene:after{content:"";position:absolute;inset:auto;width:240px;height:240px;border-radius:50%;background:#ffffff65;filter:blur(1px);z-index:-1}.scene:before{top:-90px;right:-65px}.scene:after{bottom:-150px;left:-50px}.scene-title{position:absolute;left:20px;top:18px;font:600 10px Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:var(--muted)}.event-card{position:absolute;left:50%;top:50%;width:210px;min-height:270px;padding:30px 20px;background:#fff;text-align:center;box-shadow:0 20px 50px #433a2d20;transform:translate(-50%,-50%) rotate(-4deg);transition:transform .25s ease,box-shadow .25s ease}.event-card small{font:600 10px Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase;color:var(--accent)}.event-card h2{font-size:30px;font-weight:400;line-height:1.08;margin:25px 0 16px}.event-card p{font:12px/1.6 Arial,sans-serif;color:var(--muted)}.scene:hover .event-card,.scene:focus-within .event-card{transform:translate(-50%,-52%) rotate(0);box-shadow:0 27px 60px #433a2d2e}.scene-pin{position:absolute;display:flex;align-items:center;gap:8px;padding:10px 12px;background:#fff;border:1px solid var(--line);box-shadow:0 8px 22px #433a2d12;font:600 11px Arial,sans-serif;transition:transform .2s ease}.scene-pin span{display:grid;place-items:center;width:24px;height:24px;border-radius:50%;background:var(--ink);color:#fff}.scene-pin:hover,.scene-pin:focus-visible{transform:translateY(-4px)}.pin-invite{left:5%;top:24%}.pin-rsvp{right:4%;top:40%}.pin-photo{left:11%;bottom:15%}.pin-label{position:absolute;right:14px;bottom:12px;color:var(--muted);font:10px Arial,sans-serif}
        section{padding:78px 0;border-top:1px solid var(--line)}.section-head{display:flex;justify-content:space-between;gap:30px;align-items:end;margin-bottom:34px}.section-head h2{font-size:42px;font-weight:400;letter-spacing:-.04em;margin:0}.section-head p{max-width:370px;color:var(--muted);line-height:1.6;margin:0}.types{display:grid;grid-template-columns:repeat(5,1fr);gap:12px}.type-card{min-height:160px;display:flex;flex-direction:column;justify-content:space-between;padding:18px;background:var(--cream);border:1px solid transparent;transition:transform .2s ease,border-color .2s ease}.type-card:nth-child(2){background:var(--gold)}.type-card:nth-child(3){background:var(--sage)}.type-card:nth-child(4){background:var(--blue)}.type-card:nth-child(5){background:#ead8d0}.type-card:hover,.type-card:focus-visible{transform:translateY(-5px);border-color:var(--ink)}.type-mark{font-size:30px}.type-card strong{font-size:17px;font-weight:400}.type-card small{font:11px Arial,sans-serif;color:var(--muted)}
        .timeline{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}.moment{border-top:2px solid var(--ink);padding-top:15px}.moment b{font:600 11px Arial,sans-serif;color:var(--accent);letter-spacing:.1em;text-transform:uppercase}.moment h3{font-size:24px;font-weight:400;margin:17px 0 8px}.moment p{color:var(--muted);line-height:1.55;margin:0}.cta{background:var(--ink);color:#fff;padding:54px 7%;display:flex;align-items:center;justify-content:space-between;gap:30px}.cta h2{font-size:38px;font-weight:400;line-height:1.05;margin:0}.cta .button{background:#fff;color:var(--ink)}footer{padding:26px 0 42px;color:var(--muted);font:12px Arial,sans-serif;display:flex;justify-content:space-between}
        a:focus-visible{outline:3px solid var(--accent);outline-offset:4px}@media(max-width:800px){.types{grid-template-columns:repeat(3,1fr)}}@media(max-width:760px){.wrap{width:min(100% - 28px,560px)}.nav a:not(.button){display:none}.hero{grid-template-columns:1fr;gap:32px;padding:54px 0 64px}.scene{min-height:360px}.event-card{width:180px;min-height:240px;padding:24px 16px}.event-card h2{font-size:26px}.section-head{display:block}.section-head h2{font-size:36px;margin-bottom:12px}.types{grid-template-columns:repeat(2,1fr)}.type-card{min-height:140px}.timeline{grid-template-columns:1fr;gap:24px}.cta{display:block;padding:42px 24px}.cta h2{font-size:34px;margin-bottom:24px}footer{display:block}footer span{display:block;margin-top:8px}}
        @media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}.event-card,.scene-pin,.type-card{transition:none}.scene:hover .event-card,.scene:focus-within .event-card,.scene-pin:hover,.scene-pin:focus-visible,.type-card:hover,.type-card:focus-visible{transform:none}}
    </style>
</head>
<body>
<div class="wrap">
    <header><a class="brand" href="{{ url('/') }}" aria-label="Joinara, beranda">JOINARA</a><nav class="nav" aria-label="Navigasi utama"><a href="#jenis-event">Jenis event</a><a href="#alur">Cara kerja</a><a href="{{ route('templates.index') }}">Template</a><a class="button" href="{{ route('login') }}">Masuk</a></nav></header>
    <main id="landing-main">
        <section class="hero" style="border:0">
            <div><div class="eyebrow">Undangan · RSVP · Foto tamu</div><h1>Satu ruang untuk cerita di <em>setiap acara.</em></h1><p class="lead">Bagikan detail acara, kumpulkan respons, dan simpan momen tamu dalam satu tautan.</p><div class="actions"><a class="button" href="{{ route('login') }}">Buat ruang event</a><a class="button alt" href="#jenis-event">Jelajahi contoh</a></div></div>
            <div class="scene" aria-label="Ilustrasi alur event: undangan, RSVP, dan foto tamu">
                <span class="scene-title">Satu acara, banyak momen</span>
                <div class="event-card"><small>Contoh tampilan · gathering</small><h2>Ruang<br>Bersama</h2><p>Sabtu, 18 Juli 2027<br>Bandung</p></div>
                <a class="scene-pin pin-invite" href="{{ route('templates.index') }}"><span aria-hidden="true">01</span>Undangan</a>
                <a class="scene-pin pin-rsvp" href="{{ route('login') }}"><span aria-hidden="true">02</span>RSVP</a>
                <a class="scene-pin pin-photo" href="{{ route('login') }}"><span aria-hidden="true">03</span>Foto tamu</a>
                <span class="pin-label">Contoh ilustrasi, bukan event aktif</span>
            </div>
        </section>
        <section id="jenis-event"><div class="section-head"><h2>Cerita Anda,<br>jenis acara apa pun.</h2><p>Contoh visual ini memakai data fiktif. Pilih kategori untuk melihat arah suasananya.</p></div><div class="types">
            <a class="type-card" href="{{ route('templates.index') }}"><span class="type-mark" aria-hidden="true">✳</span><strong>Pernikahan</strong><small>Hangat · personal</small></a>
            <a class="type-card" href="{{ route('templates.index') }}"><span class="type-mark" aria-hidden="true">✦</span><strong>Ulang tahun</strong><small>Ceria · penuh warna</small></a>
            <a class="type-card" href="{{ route('templates.index') }}"><span class="type-mark" aria-hidden="true">◌</span><strong>Gathering</strong><small>Santai · bersama</small></a>
            <a class="type-card" href="{{ route('templates.index') }}"><span class="type-mark" aria-hidden="true">▤</span><strong>Acara kantor</strong><small>Jelas · teratur</small></a>
            <a class="type-card" href="{{ route('templates.index') }}"><span class="type-mark" aria-hidden="true">♫</span><strong>Konser</strong><small>Berani · ekspresif</small></a>
        </div></section>
        <section id="alur"><div class="section-head"><h2>Sebelum, saat,<br>dan sesudah acara.</h2><p>Alur yang mudah dipahami, dengan batas fitur yang jujur.</p></div><div class="timeline">
            <article class="moment"><b>Sebelum acara</b><h3>Bagikan undangan</h3><p>Kirim satu tautan berisi detail acara dan kumpulkan konfirmasi tamu.</p></article>
            <article class="moment"><b>Saat acara</b><h3>Kumpulkan momen</h3><p>Tamu bisa mengirim foto. Pemilik event mengelola dan meninjau foto secara privat.</p></article>
            <article class="moment"><b>Setelah acara</b><h3>Atur foto bersama</h3><p>Foto tersimpan di ruang event dan menunggu persetujuan owner. Galeri publik belum tersedia.</p></article>
        </div></section>
        <section><div class="cta"><h2>Acara Anda punya cerita.<br>Mulai kumpulkan momennya.</h2><a class="button" href="{{ route('login') }}">Buat ruang event</a></div></section>
    </main>
    <footer><strong>JOINARA</strong><span>Satu ruang untuk cerita di setiap acara. · <a href="{{ route('privacy') }}">Kebijakan privasi</a></span></footer>
</div>
</body>
</html>
