@extends('layouts.app')

@section('title', 'Penyimpanan — '.$event->name)
@section('content')
    <h1>Penyimpanan foto</h1>
    <p>{{ $event->name }} · atur tujuan file event tanpa membocorkan kredensial.</p>

    @if (session('error'))
        <p class="error" role="alert">{{ session('error') }}</p>
    @endif

    <div class="card">
        <h2>Google Drive</h2>
        @if ($connection && $connection->status === 'connected')
            <p><strong>Google Drive terhubung</strong></p>
            @if ($connection->google_email)
                <p>Akun: {{ $connection->google_email }}</p>
            @endif
            <p>Folder ID: <code>{{ $connection->folder_id }}</code></p>
            <p class="muted">Joinara meminta akses <code>drive.file</code> dan email akun. File baru dibuat di folder tersebut; file Drive lain tidak dibuka. Akses awal diberikan lewat halaman izin Google.</p>
            <form method="POST" action="{{ route('google.drive.test-upload') }}">
                @csrf
                <input type="hidden" name="event" value="{{ $event->id }}" />
                <button class="btn" type="submit">Tes upload file kecil</button>
            </form>
            <p class="muted">Tes membuat satu file teks tanpa data pribadi di folder Drive. Tidak mengubah foto atau data event.</p>
            <form method="POST" action="{{ route('google.drive.disconnect') }}"
                  onsubmit="return confirm('Putuskan Google Drive? File yang sudah tersimpan tetap berada di Drive.');">
                @csrf
                <input type="hidden" name="event" value="{{ $event->id }}" />
                <button class="btn-danger" type="submit">Putuskan Google Drive</button>
            </form>
        @elseif ($connection && $connection->status === 'revoked')
            <p><strong>Akses Google Drive berakhir.</strong></p>
            <p class="muted">Hubungkan kembali atau lanjutkan dengan penyimpanan lokal. File baru tetap aman di penyimpanan lokal.</p>
            @if ($driveConfigured)
                <a class="btn" href="{{ route('google.drive.redirect', ['event' => $event->id]) }}">Hubungkan ulang Google Drive</a>
            @endif
        @else
            <p><strong>Google Drive belum terhubung</strong></p>
            <p class="muted">Hubungkan tanpa membagikan kata sandi Anda. Joinara meminta akses <code>drive.file</code> dan email akun agar bisa membuat file di folder yang dipilih.</p>
            @if ($driveConfigured)
                <a class="btn" href="{{ route('google.drive.redirect', ['event' => $event->id]) }}">Hubungkan Google Drive</a>
            @else
                <p class="muted">Kredensial OAuth Google Drive belum dikonfigurasi di server. Penyimpanan lokal tetap aktif.</p>
            @endif
        @endif
    </div>

    <div class="card">
        <form method="POST" action="{{ route('events.storage.update', $event) }}">
            @csrf
            @method('PATCH')
            <label class="label" for="storage_provider">Lokasi penyimpanan</label>
            <select id="storage_provider" name="storage_provider" required>
                <option value="local" @selected(old('storage_provider', $event->storage_provider) === 'local')>Joinara private storage (default)</option>
                @if ($connection && $connection->status === 'connected')
                    <option value="google-drive" @selected(old('storage_provider', $event->storage_provider) === 'google-drive')>Google Drive</option>
                @endif
            </select>
            @error('storage_provider')<p class="error" role="alert">{{ $message }}</p>@enderror
            <label class="label" for="storage_folder">Catatan nama folder (opsional)</label>
            <input id="storage_folder" name="storage_folder" maxlength="255" value="{{ old('storage_folder', $event->storage_folder) }}" placeholder="Contoh: Gathering Komunitas 2027" />
            <p class="muted">Jika Google Drive gagal dihubungi saat upload, file baru tetap disimpan di penyimpanan lokal dan statusnya ditampilkan. Jangan tempel client secret atau token di sini.</p>
            <button class="btn" type="submit">Simpan pengaturan</button>
        </form>
    </div>
    <p><a href="{{ route('events.show', $event) }}">Kembali ke event</a></p>
@endsection
