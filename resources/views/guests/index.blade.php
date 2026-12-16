@extends('layouts.app')

@section('title', 'Tamu & RSVP — '.$event->name)
@section('nav-title', 'Tamu & RSVP')

@section('content')
    @php
        $chips = ['semua' => 'Semua', 'hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'belum' => 'Belum konfirmasi'];
        $labels = ['hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'belum' => 'Belum konfirmasi'];
    @endphp

    <header class="guest-header">
        <h1>Tamu &amp; RSVP</h1>
        <p>{{ $event->name }}</p>
    </header>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif

    <section class="guest-stats" aria-live="polite" aria-label="Ringkasan RSVP">
        <div class="stat-card stat-present">
            <strong>{{ $stats['headcount'] }}</strong>
            <span>Hadir ({{ $stats['hadir'] }} konfirmasi)</span>
        </div>
        <div class="stat-card stat-declined"><strong>{{ $stats['tidak'] }}</strong><span>Tidak hadir</span></div>
        <div class="stat-card stat-pending"><strong>{{ $stats['belum'] }}</strong><span>Belum konfirmasi</span></div>
    </section>
    <p class="guest-total">Total tamu: {{ $stats['total'] }}</p>

    <div class="guest-actions">
        <a class="btn" href="#tambah-tamu">Tambah Tamu</a>
        <a class="btn btn-outline" href="{{ route('guests.export', $event) }}" download>Ekspor CSV</a>
    </div>

    <form method="GET" action="{{ route('guests.index', $event) }}" class="filter-form">
        <fieldset class="status-filters">
            <legend>Filter status</legend>
            @foreach ($chips as $value => $label)
                <label class="filter-chip">
                    <input type="radio" name="status" value="{{ $value }}" @checked($filter === $value)>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            <noscript><button type="submit" class="filter-apply">Terapkan</button></noscript>
        </fieldset>
    </form>

    <p id="filter-count" class="guest-total" aria-live="polite">{{ $guests->count() }} tamu ditampilkan</p>

    @php $added = $addedGuestId ? $event->guests()->find($addedGuestId) : null; @endphp
    @if ($added)
        @php $addedLink = route('invitation.show', [$event->invitation_token, 'code' => $added->unique_code]); @endphp
        <p class="added-panel">
            Link undangan {{ $added->name }}: <code class="added-link">{{ $addedLink }}</code>
            <button type="button" class="copy-link" data-url="{{ $addedLink }}">Salin link</button>
        </p>
    @endif
    <p id="copy-feedback" class="status" role="status" hidden></p>

    <section class="guest-list" aria-labelledby="guest-list-title">
        <h2 id="guest-list-title">Daftar tamu</h2>

        @if ($stats['total'] === 0)
            <div class="empty-state">
                <p>Belum ada tamu.</p>
                <a class="btn" href="#tambah-tamu">Tambah tamu pertama</a>
            </div>
        @else
            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="guest-caption">
                <table class="guest-table">
                    <caption id="guest-caption">Daftar tamu {{ $event->name }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">Kode</th>
                        <th scope="col">Status</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($guests as $guest)
                        @php
                            $rsvp = $guest->rsvps->first();
                            $status = match ($rsvp?->status) { 'attending' => 'hadir', 'declined' => 'tidak', default => 'belum' };
                            $partySize = $rsvp?->status === 'attending' ? ((int) $rsvp->plus_ones) + 1 : null;
                            $link = route('invitation.show', [$event->invitation_token, 'code' => $guest->unique_code]);
                        @endphp
                        <tr data-guest-id="{{ $guest->id }}">
                            <th scope="row" data-label="Nama">{{ $guest->name }}</th>
                            <td data-label="Kode"><code title="{{ $guest->unique_code }}">{{ \Illuminate\Support\Str::limit($guest->unique_code, 11, '...') }}</code></td>
                            <td data-label="Status"><span class="status-chip status-{{ $status }}">{{ $labels[$status] }}</span></td>
                            <td data-label="Jumlah">{{ $partySize ?? '—' }}</td>
                            <td data-label="Aksi" class="row-actions">
                                <button type="button" class="copy-link" data-url="{{ $link }}" aria-label="Salin link untuk {{ $guest->name }}">Salin link</button>
                                <button type="button" class="js-edit" data-target="edit-{{ $guest->id }}" aria-label="Ubah tamu {{ $guest->name }}">Ubah</button>
                                <button type="button" class="js-delete del-button" aria-label="Hapus tamu {{ $guest->name }}">Hapus</button>
                                <dialog id="edit-{{ $guest->id }}" aria-labelledby="edit-title-{{ $guest->id }}">
                                    <h2 id="edit-title-{{ $guest->id }}">Ubah tamu</h2>
                                    <form method="POST" action="{{ route('guests.update', [$event, $guest]) }}">
                                        @csrf @method('PATCH')
                                        <label for="edit-name-{{ $guest->id }}">Nama tamu</label>
                                        <input id="edit-name-{{ $guest->id }}" name="guest_name" type="text" maxlength="100" value="{{ $guest->name }}" required>
                                        <label for="edit-code-{{ $guest->id }}">Kode undangan</label>
                                        <input id="edit-code-{{ $guest->id }}" name="invitation_code" type="text" pattern="[A-Za-z0-9-]{6,32}" maxlength="32" value="{{ $guest->unique_code }}" required>
                                        <button type="submit">Simpan Perubahan</button>
                                        <button type="button" class="btn-outline js-cancel" autofocus>Batal</button>
                                    </form>
                                </dialog>
                                <dialog id="confirm-delete-{{ $guest->id }}" aria-labelledby="del-title-{{ $guest->id }}">
                                    <h2 id="del-title-{{ $guest->id }}">Hapus tamu ini?</h2>
                                    <p>{{ $guest->name }} tidak bisa mengisi RSVP lagi. Tindakan ini tidak bisa dibatalkan.</p>
                                    <form method="POST" action="{{ route('guests.destroy', [$event, $guest]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn-danger">Hapus</button>
                                        <button type="button" class="btn-outline js-cancel" autofocus>Batal</button>
                                    </form>
                                </dialog>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section id="tambah-tamu" class="card guest-form-section">
        <h2>Tambah Tamu</h2>
        <form method="POST" action="{{ route('guests.store', $event) }}">
            @csrf
            <label class="label" for="guest_name">Nama tamu</label>
            <input id="guest_name" name="guest_name" type="text" maxlength="100" autocomplete="off"
                   value="{{ old('guest_name') }}" required
                   @error('guest_name') aria-invalid="true" aria-describedby="guest-name-error" @enderror>
            @error('guest_name')<span id="guest-name-error" class="error">{{ $message }}</span>@enderror

            <label class="label" for="invitation_code">Kode undangan</label>
            <input id="invitation_code" name="invitation_code" type="text" pattern="[A-Za-z0-9-]{6,32}" maxlength="32"
                   value="{{ old('invitation_code', $suggestedCode) }}" required
                   aria-describedby="{{ $errors->has('invitation_code') ? 'code-help code-error' : 'code-help' }}"
                   @error('invitation_code') aria-invalid="true" @enderror>
            <small id="code-help">Kode unik per tamu. Dipakai di link undangan.</small>
            @error('invitation_code')<span id="code-error" class="error">{{ $message }}</span>@enderror

            <button type="submit">Simpan Tamu</button>
        </form>
    </section>
@endsection

@push('head')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var filterForm = document.querySelector('.filter-form');
            if (filterForm) {
                filterForm.querySelectorAll('input[name=status]').forEach(function (input) {
                    input.addEventListener('change', function () { filterForm.submit(); });
                });
            }

            document.addEventListener('click', async function (event) {
                var copyButton = event.target.closest('.copy-link');
                if (copyButton) {
                    var feedback = document.getElementById('copy-feedback');
                    try {
                        await navigator.clipboard.writeText(copyButton.dataset.url);
                        feedback.textContent = 'Tersalin.';
                    } catch (error) {
                        feedback.textContent = 'Gagal menyalin. Link: ' + copyButton.dataset.url;
                    }
                    feedback.hidden = false;
                    return;
                }

                var deleteButton = event.target.closest('.js-delete');
                if (deleteButton) {
                    var dialog = document.getElementById('confirm-delete-' + deleteButton.closest('tr').dataset.guestId);
                    if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
                    return;
                }

                var cancel = event.target.closest('.js-cancel');
                if (cancel) cancel.closest('dialog').close('cancel');

                var editButton = event.target.closest('.js-edit');
                if (editButton) {
                    var editDialog = document.getElementById(editButton.dataset.target);
                    if (editDialog && typeof editDialog.showModal === 'function') editDialog.showModal();
                }
            });
        });
    </script>
@endpush
