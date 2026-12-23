@extends('layouts.app')

@section('title', 'Privasi — Joinara')
@section('content')
    <div class="card">
        <h1>Privasi &amp; data Anda</h1>

        <h2>Data apa yang disimpan</h2>
        <ul>
            <li>Nama tamu (dan telepon/email bila diisi) untuk keperluan RSVP.</li>
            <li>Status kehadiran, jumlah pendamping, dan catatan dari form RSVP.</li>
            <li>Foto yang Anda unggah lewat tautan undangan.</li>
            <li>Waktu check-in saat QR dipindai.</li>
        </ul>

        <h2>Siapa yang bisa mengakses</h2>
        <p>Hanya pemilik acara yang dapat membuka antrean foto dan data tamu dari dashboard. Foto tamu disimpan di penyimpanan lokal Joinara saat pertama diunggah dan berstatus <em>pending</em>; foto pending tidak diunggah ke Google Drive dan tidak tampil di galeri sebelum pemilik acara menyetujuinya.</p>
        <p>Jika pemilik acara mengaktifkan Google Drive untuk sebuah event, salinan foto yang sudah disetujui dikirim ke folder Google Drive milik pemilik acara tersebut. Akses ke folder itu mengikuti izin yang diatur pemilik di Google Drive. Joinara tidak mengubah izin folder menjadi publik. Joinara memakai Google OAuth hanya untuk membuat dan menghapus file yang dibuat aplikasi di folder tersebut; token akses tidak disimpan, sedangkan izin koneksi disimpan terenkripsi di server Joinara. Bila unggahan terputus setelah Google sempat membuat file, Joinara mencocokkan kunci unggahan tetap di folder itu agar tidak membuat salinan ganda dan tetap bisa menghapus salinan tersebut.</p>

        <h2>Cara meminta penghapusan</h2>
        <p>Hubungi pemilik acara melalui kontak yang tertera di undangan, minta data Anda dihapus. Pemilik acara dapat menghapus data tamu dan foto dari dashboard. Saat foto dihapus dari dashboard, Joinara menghapus salinan lokal dan juga menghapus salinan Google Drive bila foto pernah diunggah ke Drive. Jika Google Drive tidak terhubung atau gagal menghapus salinan Drive, Joinara menolak menghapus salinan lokal dan menampilkan pesan agar pemilik menghubungkan ulang atau mencoba lagi, sehingga tidak ada salinan yang hilang diam-diam. Jika penyimpanan lokal gagal menghapus file, Joinara menyimpan metadata dan menampilkan pesan error agar operasi bisa diulang; Joinara tidak melaporkan penghapusan sebagai berhasil. Prosedur manual tersedia di <code>docs/privacy-delete-procedure.md</code>.</p>

        <p class="footer"><a href="/">Kembali</a></p>
    </div>
@endsection
