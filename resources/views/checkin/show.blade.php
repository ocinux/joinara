@extends('layouts.app')

@section('title', 'Check-in Tamu — '.$event->name)
@section('nav-title', 'Check-in Tamu')

@section('content')
    <main class="checkin">
        <header class="checkin-header">
            <h1>Check-in Tamu</h1>
            <p class="checkin-event">{{ $event->name }}</p>
            <p id="connection-badge" class="conn-badge conn-online">
                <span aria-hidden="true">&#9679;</span> <span id="connection-text">Online</span>
            </p>
        </header>

        <section class="checkin-camera" aria-labelledby="camera-title">
            <h2 id="camera-title">Kamera</h2>
            <div class="camera-frame">
                <video id="camera" playsinline muted aria-label="Pratinjau kamera untuk scan QR undangan"></video>
                <div class="qr-overlay" aria-hidden="true"></div>
                <p id="camera-hint" class="camera-hint">Tekan "Mulai Scan" untuk mengaktifkan kamera.</p>
            </div>
            <button type="button" id="camera-toggle" class="camera-button">Mulai Scan</button>
            <p id="camera-error" class="error" role="alert" hidden></p>
        </section>

        <section class="checkin-result" aria-labelledby="result-title">
            <h2 id="result-title">Hasil scan</h2>
            <div id="result-panel" class="result-panel" role="status" aria-live="polite">Belum ada scan.</div>
            <button type="button" id="scan-again" class="btn-outline wide" hidden>Scan Lagi</button>
            <button type="button" id="retry-checkin" class="wide" hidden>Coba Lagi</button>
        </section>

        <section class="checkin-manual" aria-labelledby="manual-title">
            <h2 id="manual-title">Cari Nama (manual)</h2>
            <form method="GET" action="{{ route('checkin.show', $event) }}" class="checkin-search">
                <label class="label" for="guest-search">Cari nama tamu</label>
                <input id="guest-search" name="q" type="search" maxlength="100" enterkeyhint="search"
                       value="{{ $query }}" placeholder="Ketik nama tamu...">
                <button type="submit">Cari</button>
            </form>

            @if ($query !== '')
                @if ($results->isEmpty())
                    <p class="checkin-note">Tidak ada tamu dengan nama itu.</p>
                @else
                    <ul class="checkin-results">
                        @foreach ($results as $guest)
                            @php
                                $checkIn = $guest->checkIns->first();
                                $rsvpStatus = $guest->rsvps->first()?->status;
                            @endphp
                            <li>
                                <div class="result-name">
                                    <strong>{{ $guest->name }}</strong>
                                    <small>
                                        @if ($rsvpStatus === 'attending') RSVP: hadir
                                        @elseif ($rsvpStatus === 'declined') RSVP: tidak hadir
                                        @else RSVP: belum konfirmasi
                                        @endif
                                        @if ($checkIn) &middot; hadir pukul {{ $checkIn->checked_in_at->format('H.i') }} @endif
                                    </small>
                                </div>
                                @if ($checkIn)
                                    <span class="badge-present">Sudah hadir</span>
                                @else
                                    <button type="button" class="js-checkin" data-guest-id="{{ $guest->id }}"
                                            aria-label="Tandai hadir {{ $guest->name }}">Tandai Hadir</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </section>

        <section class="checkin-live" aria-labelledby="live-title">
            <h2 id="live-title">Daftar Hadir</h2>
            <p class="checkin-counter" id="attended-counter" role="status">Hadir: {{ $checkedIn }} dari {{ $total }} tamu</p>
            <ul class="checkin-recent" id="attended-recent">
                @forelse ($recent as $entry)
                    <li><time>{{ $entry['time'] }}</time> {{ $entry['name'] }}</li>
                @empty
                    <li class="checkin-note">Belum ada tamu yang check-in.</li>
                @endforelse
            </ul>
        </section>

        <p class="checkin-footer">Check-in butuh koneksi internet.</p>
    </main>
@endsection

@push('head')
    <script>
        window.checkinConfig = {
            endpoint: @json(route('checkin.store', $event)),
            statusUrl: @json(route('checkin.status', $event)),
            csrf: @json(csrf_token()),
            timeoutMs: 8000,
            pollMs: 10000,
        };
    </script>
    <script src="/js/checkin.js" defer></script>
@endpush