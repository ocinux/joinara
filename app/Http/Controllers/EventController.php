<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public const TEMPLATES = [
        'sagara' => ['name' => 'Sagara Minimal', 'description' => 'Rapi dan hangat untuk wedding, ulang tahun, dan komunitas.', 'types' => ['wedding', 'birthday', 'community', 'other']],
        'melati' => ['name' => 'Melati Nusantara', 'description' => 'Nuansa budaya lembut untuk perayaan dan komunitas.', 'types' => ['wedding', 'community']],
        'senja' => ['name' => 'Senja Ceria', 'description' => 'Warna ringan untuk ulang tahun dan reuni.', 'types' => ['birthday', 'community']],
        'ruang' => ['name' => 'Ruang Bersama', 'description' => 'Jelas dan profesional untuk komunitas atau kantor.', 'types' => ['corporate', 'community']],
        'gema' => ['name' => 'Gema Panggung', 'description' => 'Berani dan kontras untuk konser serta pertunjukan.', 'types' => ['concert']],
        'arsip' => ['name' => 'Arsip Acara', 'description' => 'Tenang untuk seminar dan dokumentasi.', 'types' => ['other', 'corporate', 'community']],
    ];

    private static function defaultTemplate(string $eventType): string
    {
        foreach (self::TEMPLATES as $key => $template) {
            if (in_array($eventType, $template['types'], true)) {
                return $key;
            }
        }

        return 'sagara';
    }

    private const RULES = [
        'name' => ['required', 'string', 'max:255'],
        'event_type' => ['required', 'string', 'in:wedding,birthday,corporate,community,concert,other'],
        'template_key' => ['nullable', 'string', 'in:sagara,melati,senja,ruang,gema,arsip'],
        'storage_provider' => ['required', 'string', 'in:local,google-drive'],
        'storage_folder' => ['nullable', 'string', 'max:255'],
        'starts_at' => ['required', 'date'],
        'location' => ['nullable', 'string', 'max:255'],
        'partner_1' => ['nullable', 'string', 'max:255'],
        'partner_2' => ['nullable', 'string', 'max:255'],
    ];

    public function index(Request $request): View
    {
        return view('events.index', [
            'events' => $request->user()->events()->orderBy('starts_at')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $event = new Event();
        if (array_key_exists($request->query('template_key'), self::TEMPLATES)) {
            $event->template_key = $request->query('template_key');
            $event->event_type = $request->query('event_type', self::TEMPLATES[$event->template_key]['types'][0]);
        }

        return view('events.create', ['event' => $event]);
    }

    public function store(Request $request): RedirectResponse
    {
        // ponytail: inline validation; extract a FormRequest only if rules get shared.
        $payload = $request->merge([
            'event_type' => $request->input('event_type', 'wedding'),
            'template_key' => $request->input('template_key', 'sagara'),
            'storage_provider' => $request->input('storage_provider', 'local'),
        ])->validate(self::RULES);
        $payload['template_key'] ??= 'sagara';
        $payload['storage_provider'] ??= 'local';
        if (! in_array($payload['event_type'], self::TEMPLATES[$payload['template_key']]['types'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'template_key' => 'Template tidak tersedia untuk jenis event ini.',
            ]);
        }
        $this->ensureDriveConnected($request, $payload['storage_provider']);
        $event = $request->user()->events()->create($payload);

        return redirect()->route('events.show', $event)->with('status', 'Event dibuat.');
    }

    public function show(Request $request, string $event): View
    {
        $event = $request->user()->events()->findOrFail($event);

        return view('events.show', [
            'event' => $event,
            'invitationUrl' => route('invitation.show', $event->invitation_token),
            'checkinUrl' => route('invitation.checkin', $event->invitation_token),
        ]);
    }

    public function edit(Request $request, string $event): View
    {
        return view('events.edit', ['event' => $request->user()->events()->findOrFail($event)]);
    }

    public function update(Request $request, string $event): RedirectResponse
    {
        $event = $request->user()->events()->findOrFail($event);
        $templateProvided = $request->filled('template_key');
        $payload = $request->merge([
            'event_type' => $request->input('event_type', $event->event_type ?: 'wedding'),
            'template_key' => $request->input('template_key', $event->template_key ?: self::defaultTemplate($request->input('event_type', $event->event_type ?: 'wedding'))),
            'storage_provider' => $request->input('storage_provider', $event->storage_provider ?: 'local'),
        ])->validate(self::RULES);
        $payload['template_key'] ??= self::defaultTemplate($payload['event_type']);
        $payload['storage_provider'] ??= 'local';
        if (! $templateProvided && ! in_array($payload['event_type'], self::TEMPLATES[$payload['template_key']]['types'], true)) {
            $payload['template_key'] = self::defaultTemplate($payload['event_type']);
        }
        if (! in_array($payload['event_type'], self::TEMPLATES[$payload['template_key']]['types'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'template_key' => 'Template tidak tersedia untuk jenis event ini.',
            ]);
        }
        $this->ensureDriveConnected($request, $payload['storage_provider']);
        $event->update($payload);

        return redirect()->route('events.show', $event)->with('status', 'Event diperbarui.');
    }

    public function storage(Request $request, string $event): View
    {
        return view('events.storage', [
            'event' => $request->user()->events()->findOrFail($event),
            'connection' => $request->user()->storageConnection()->first(),
            'driveConfigured' => app(\App\Services\GoogleDriveService::class)->configured(),
        ]);
    }

    public function updateStorage(Request $request, string $event): RedirectResponse
    {
        $event = $request->user()->events()->findOrFail($event);
        $data = $request->validate([
            'storage_provider' => ['required', 'in:local,google-drive'],
            'storage_folder' => ['nullable', 'string', 'max:255'],
        ]);
        $this->ensureDriveConnected($request, $data['storage_provider']);
        $event->update($data);

        return redirect()->route('events.storage', $event)->with('status', 'Pengaturan penyimpanan disimpan.');
    }

    private function ensureDriveConnected(Request $request, string $provider): void
    {
        if ($provider === 'google-drive' && $request->user()->storageConnection()->first()?->status !== 'connected') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'storage_provider' => 'Hubungkan Google Drive terlebih dahulu sebelum memilihnya.',
            ]);
        }
    }

    public function destroy(Request $request, string $event, \App\Services\GoogleDriveService $drive): RedirectResponse
    {
        $event = $request->user()->events()->findOrFail($event);
        $driveMedia = $event->media()->whereNotNull('drive_file_id')->get();

        if ($driveMedia->isNotEmpty()) {
            $connection = $request->user()->storageConnection()->first();
            if (! $connection || $connection->status !== 'connected' || ! $drive->configured()) {
                return redirect()->route('events.show', $event)
                    ->with('error', 'Event belum dihapus karena Google Drive tidak terhubung. Hubungkan kembali Drive lalu coba hapus lagi.');
            }

            foreach ($driveMedia as $item) {
                try {
                    $drive->deleteFile($connection, $item->drive_file_id);
                    $item->update(['drive_file_id' => null]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('google_drive.delete_failed', [
                        'event_id' => $event->id,
                        'media_id' => $item->id,
                        'error' => class_basename($e),
                    ]);

                    return redirect()->route('events.show', $event)
                        ->with('error', 'Event belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.');
                }
            }
        }

        foreach ($event->media as $item) {
            $prefix = 'media/event-'.$event->id.'/';
            if (str_starts_with($item->path, $prefix) && ! str_contains($item->path, '..')) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($item->path);
            }
        }

        $event->delete();

        return redirect()->route('events.index')->with('status', 'Event dihapus.');
    }
}
