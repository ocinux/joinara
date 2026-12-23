<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Rsvp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvitationController extends Controller
{
    /** Server-side upload rules (MVP-3): MIME by content + 25 MB per file. */
    private const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const PHOTO_MAX_KB = 25_600;

    private const RSVP_MESSAGES = [
        'guest_name.required' => 'Nama wajib diisi.',
        'guest_name.max' => 'Nama maksimal :max karakter.',
        'attendance.required' => 'Pilih status kehadiran.',
        'attendance.in' => 'Status kehadiran tidak valid.',
        'party_size.required_if' => 'Jumlah tamu wajib diisi bila hadir.',
        'party_size.integer' => 'Jumlah tamu harus berupa angka.',
        'party_size.min' => 'Jumlah tamu minimal :min.',
        'party_size.max' => 'Jumlah tamu maksimal :max.',
        'notes.max' => 'Catatan maksimal :max karakter.',
        'invitation_code.required' => 'Undangan ini bersifat personal. Mohon gunakan tautan undangan yang dikirim oleh pengundang.',
    ];

    private const PHOTO_MESSAGES = [
        'photo.required' => 'Pilih foto untuk diunggah.',
        'photo.mimetypes' => 'Format file harus JPG, PNG, atau WebP.',
        'photo.max' => 'Ukuran foto maksimal 25 MB.',
        'photo.uploaded' => 'Unggahan gagal: file terlalu besar atau rusak.',
    ];

    /**
     * Public invitation page reached via the event token, with an optional personal
     * `?code=` (legacy links) resolved against this event only.
     */
    public function show(Request $request, string $token): View
    {
        $event = $this->findOr404($token);

        // Access log WITHOUT token or guest PII (MVP-3: the token never reaches logs).
        Log::info('invitation.view', ['event_id' => $event->id]);

        $guest = $this->resolveGuest($request, $event);
        $rsvp = $guest?->rsvps()->first();

        return view('invitation.show', [
            'event' => $event,
            'guest' => $guest,
            'rsvp' => $rsvp,
            'success' => session('rsvp_success'),
            'photoStatus' => session('status'),
        ]);
    }

    /** Check-in landing target the QR points at (scan flow lands here in MVP check-in). */
    public function checkin(string $token): View
    {
        $event = $this->findOr404($token);

        Log::info('invitation.checkin', ['event_id' => $event->id]);

        return view('invitation.checkin', ['event' => $event]);
    }

    /**
     * RSVP submit (personal code required). PRG so a reload never double-posts and no PII
     * (or personal code) is echoed back into the URL.
     */
    public function rsvp(Request $request, string $token): RedirectResponse
    {
        $event = $this->findOr404($token);

        // Personal code is the identity: without it this page cannot reach a guest row.
        $guest = $this->resolveGuest($request, $event);

        if (! $guest) {
            return redirect()
                ->route('invitation.show', $event->invitation_token)
                ->withErrors(['invitation_code' => self::RSVP_MESSAGES['invitation_code.required']], 'rsvp');
        }

        $data = $request->validateWithBag('rsvp', [
            'guest_name' => ['required', 'string', 'max:100'],
            'attendance' => ['required', 'in:hadir,tidak'],
            'party_size' => ['nullable', 'required_if:attendance,hadir', 'integer', 'min:1', 'max:10'],
            'notes' => ['nullable', 'string', 'max:300'],
            'invitation_code' => ['required', 'string', 'max:255'],
        ], self::RSVP_MESSAGES);

        DB::transaction(function () use ($guest, $event, $data) {
            // Self-reported name wins; dedup stays on unique_code, the name is only a label.
            $guest->update(['name' => trim($data['guest_name'])]);

            Rsvp::updateOrCreate(
                ['guest_id' => $guest->id],
                [
                    'event_id' => $event->id,
                    'status' => $data['attendance'] === 'hadir' ? 'attending' : 'declined',
                    'plus_ones' => $data['attendance'] === 'hadir' ? max(0, ((int) $data['party_size']) - 1) : 0,
                    'message' => trim($data['notes'] ?? '') ?: null,
                ]
            );
        });

        // No name/message/code in the log — RSVP text is PII.
        Log::info('rsvp.submitted', ['event_id' => $event->id, 'status' => $data['attendance']]);

        // Success state travels in the session, not the query string (no code/PII in URL or history).
        return redirect()
            ->to(route('invitation.show', $event->invitation_token))
            ->with('rsvp_success', true)
            ->with('rsvp_guest_code', $guest->unique_code);
    }

    /** Public photo upload — server-side MIME + size validation, stored as pending. */
    public function photos(Request $request, string $token, \App\Services\GoogleDriveService $drive): RedirectResponse
    {
        $event = $this->findOr404($token);

        $request->validate([
            'photo' => ['required', 'file', 'mimetypes:'.implode(',', self::PHOTO_MIMES), 'max:'.self::PHOTO_MAX_KB],
        ], self::PHOTO_MESSAGES);

        $file = $request->file('photo');
        $uploadKey = Str::uuid()->toString();
        $extension = strtolower($file->extension() ?: 'jpg');
        $path = $file->storeAs(
            'media/event-'.$event->id,
            $uploadKey.'.'.$extension,
            'local'
        );

        $media = $event->media()->create(['path' => $path, 'status' => 'pending']);
        $driveFallback = false;

        if ($event->storage_provider === 'google-drive') {
            $connection = $event->owner?->storageConnection;
            if ($connection && $connection->status === 'connected' && $drive->configured()) {
                try {
                    $fileId = $drive->upload(
                        $event,
                        $connection,
                        $path,
                        'event-'.$event->id.'-'.$uploadKey.'.'.$extension,
                        $file->getMimeType() ?: 'application/octet-stream',
                        $uploadKey
                    );
                    $media->update(['drive_file_id' => $fileId]);
                    $connection->update(['last_synced_at' => now()]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('google_drive.upload_failed', [
                        'event_id' => $event->id,
                        'error' => class_basename($e),
                    ]);
                    $driveFallback = true;
                }
            } else {
                $driveFallback = true;
            }
        }

        Log::info('photo.uploaded', ['event_id' => $event->id, 'storage' => $media->drive_file_id ? 'google-drive' : 'local']);

        return back()->with('status', $driveFallback
            ? 'Foto terkirim dan menunggu persetujuan pemilik acara. Google Drive belum tersedia, jadi file disimpan di penyimpanan lokal.'
            : 'Foto terkirim dan menunggu persetujuan pemilik acara.');
    }

    private function findOr404(string $token): Event
    {
        // Explicit 404 with a readable message — never a 500 on a bad token.
        return Event::where('invitation_token', $token)->first()
            ?? abort(404, 'Tautan undangan tidak ditemukan atau sudah tidak berlaku.');
    }

    /**
     * Resolve a Guest by personal code, scoped to this event. POST reads the hidden field,
     * GET reads the legacy `?code=` query, then the just-submitted code flashed in the session
     * (so the success panel needs neither a code nor PII in the URL).
     */
    private function resolveGuest(Request $request, Event $event): ?Guest
    {
        $code = $request->input('invitation_code')
            ?: $request->query('code')
            ?: $request->session()->get('rsvp_guest_code');

        return $code
            ? Guest::where('unique_code', $code)->where('event_id', $event->id)->first()
            : null;
    }
}
