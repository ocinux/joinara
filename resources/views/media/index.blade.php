@extends('layouts.app')

@section('title', 'Foto Event — '.$event->name)
@section('nav-title', 'Foto Event')

@section('content')
    @php
        $chips = ['semua' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
        $labels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
    @endphp

    <header class="media-header">
        <h1>Foto Event</h1>
        <p>{{ $event->name }}</p>
    </header>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="error" role="alert">{{ session('error') }}</p>
    @endif

    <p class="media-note">Foto dari tamu masuk sebagai "Menunggu" dan hanya terlihat oleh Anda sampai disetujui.</p>

    <nav aria-label="Filter status foto" class="media-filters">
        @foreach ($chips as $value => $label)
            <a class="filter-chip {{ $filter === $value ? 'selected' : '' }}"
               href="{{ route('media.index', ['event' => $event, 'status' => $value]) }}"
               @if ($filter === $value) aria-current="page" @endif>
                {{ $label }} ({{ $counts[$value] }})
            </a>
        @endforeach
    </nav>

    @if ($media->isEmpty())
        <div class="media-empty">
            <p>Belum ada foto{{ $filter !== 'semua' ? ' dengan status ini' : '' }}.</p>
        </div>
    @else
        <ul class="media-grid" aria-label="Foto event {{ $event->name }}">
            @foreach ($media as $item)
                @php $name = $item->guest?->name ?? 'Tamu tanpa nama'; @endphp
                <li class="media-card">
                    <a class="media-preview" href="{{ route('media.show', [$event, $item]) }}" target="_blank" rel="noopener">
                        <img src="{{ route('media.show', [$event, $item]) }}" alt="Foto dari {{ $name }}" loading="lazy" width="320" height="240">
                    </a>
                    <div class="media-meta">
                        <strong>{{ $name }}</strong>
                        <span class="status-chip status-{{ $item->status }}">{{ $labels[$item->status] }}</span>
                        <time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->format('d M Y H.i') }}</time>
                    </div>
                    <div class="media-actions">
                        <form method="POST" action="{{ route('media.approve', [$event, $item]) }}">
                            @csrf @method('PATCH')
                            <button type="submit" class="btn-approve" @disabled($item->status === 'approved' || $item->status === 'rejected')>
                                {{ $item->status === 'approved' ? 'Sudah disetujui' : 'Setujui' }}
                            </button>
                        </form>
                        @if ($event->storage_provider === 'google-drive' && $item->status === 'approved' && ! $item->drive_file_id)
                            <form method="POST" action="{{ route('media.approve', [$event, $item]) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn-outline">Coba unggah ke Drive</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('media.reject', [$event, $item]) }}">
                            @csrf @method('PATCH')
                            <button type="submit" class="btn-outline" @disabled($item->status === 'rejected')>
                                {{ $item->status === 'rejected' ? 'Sudah ditolak' : 'Tolak' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('media.destroy', [$event, $item]) }}"
                              onsubmit="return confirm('Hapus foto dari {{ addslashes($name) }}? File akan dihapus permanen.');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn-danger">Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <p><a href="{{ route('events.show', $event) }}">Kembali ke event</a></p>
@endsection