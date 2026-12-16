@extends('layouts.app')

@section('title', 'Penyimpanan — '.$event->name)
@section('content')
    <h1>Penyimpanan foto</h1>
    <p>{{ $event->name }} · atur tujuan file event tanpa membocorkan kredensial.</p>
    <div class="card">
        <form method="POST" action="{{ route('events.storage.update', $event) }}">
            @csrf
            @method('PATCH')
            <label class="label" for="storage_provider">Lokasi penyimpanan</label>
            <select id="storage_provider" name="storage_provider" required>
                <option value="local" @selected($event->storage_provider === 'local')>Joinara private storage (aktif)</option>
                <option value="google-drive" @selected($event->storage_provider === 'google-drive')>Google Drive</option>
            </select>
            <label class="label" for="storage_folder">Nama folder</label>
            <input id="storage_folder" name="storage_folder" maxlength="255" value="{{ old('storage_folder', $event->storage_folder) }}" placeholder="Contoh: Gathering Komunitas 2027" />
            <p class="muted">Koneksi Google Drive belum aktif di MVP. Jangan tempel client secret atau token di sini. Saat koneksi tersedia, Joinara akan memakai OAuth dan folder khusus event.</p>
            <button class="btn" type="submit">Simpan pengaturan</button>
        </form>
    </div>
    <p><a href="{{ route('events.show', $event) }}">Kembali ke event</a></p>
@endsection
