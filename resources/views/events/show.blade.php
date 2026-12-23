@extends('layouts.app')

@section('title', $event->name.' — Joinara')
@section('content')
    <h1>{{ $event->name }}</h1>
    @if (session('error'))
        <p class="error" role="alert">{{ session('error') }}</p>
    @endif
    <div class="card">
        <p><strong>Jenis:</strong> {{ ['wedding' => 'Pernikahan', 'birthday' => 'Ulang tahun', 'corporate' => 'Korporat', 'community' => 'Komunitas', 'concert' => 'Konser', 'other' => 'Lainnya'][$event->event_type] ?? 'Event' }}</p>
        <p><strong>Template:</strong> {{ \App\Http\Controllers\EventController::TEMPLATES[$event->template_key]['name'] ?? 'Sagara Minimal' }}</p>
        <p><strong>Penyimpanan:</strong> {{ $event->storage_provider === 'google-drive' ? 'Google Drive' : 'Joinara private storage' }}</p>
        <p><strong>Pasangan / penyelenggara:</strong> {{ $event->partner_1 ?? '—' }} {{ $event->partner_2 ? ' & '.$event->partner_2 : '' }}</p>
        <p><strong>Tanggal:</strong> {{ $event->starts_at->format('d M Y H:i') }}</p>
        <p><strong>Lokasi:</strong> {{ $event->location ?? '—' }}</p>

        <h2>Tautan undangan</h2>
        <p class="token">{{ $invitationUrl }}</p>
        <p><a href="{{ $invitationUrl }}" target="_blank" rel="noopener">Buka halaman undangan</a>
           · <a href="{{ route('events.edit', $event) }}">Ubah event</a>
           · <a href="{{ route('guests.index', $event) }}">Tamu &amp; RSVP</a></p>

        <h2>QR check-in</h2>
        <p>Tampilkan/scan tautan ini untuk check-in tamu.</p>
        <div class="qr">{!! \App\Support\Qr::svg($checkinUrl) !!}</div>
        <p><small>Mengarah ke: <code>{{ $checkinUrl }}</code></small></p>
        <p><a class="btn" href="{{ route('checkin.show', $event) }}">Buka halaman check-in operator</a></p>

        <h2>Foto event</h2>
        <p>Foto kiriman tamu menunggu persetujuan Anda.</p>
        <p><a class="btn" href="{{ route('media.index', $event) }}">Kelola foto event</a></p>
        <p><a href="{{ route('events.storage', $event) }}">Konfigurasi penyimpanan Google Drive</a></p>
    </div>
    <form method="POST" action="{{ route('events.destroy', $event) }}"
          onsubmit="return confirm('Hapus event ini? Semua data terkait ikut terhapus.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-danger">Hapus event</button>
    </form>
@endsection
