{{-- Shared form body for create/edit (subset of Event fields; token & owner never editable). --}}
<label class="label">Nama event *</label>
<input type="text" name="name" required maxlength="255" value="{{ old('name', $event->name) }}" placeholder="Contoh: Gathering Komunitas Fotografi" />
<label class="label">Jenis event *</label>
<select name="event_type" required>
    @foreach(['wedding' => 'Pernikahan', 'birthday' => 'Ulang tahun', 'corporate' => 'Korporat', 'community' => 'Komunitas', 'concert' => 'Konser', 'other' => 'Lainnya'] as $value => $label)
        <option value="{{ $value }}" @selected(old('event_type', $event->event_type ?: 'wedding') === $value)>{{ $label }}</option>
    @endforeach
</select>
<label class="label">Template desain *</label>
<select name="template_key" required>
    @foreach(\App\Http\Controllers\EventController::TEMPLATES as $value => $template)
        <option value="{{ $value }}" @selected(old('template_key', $event->template_key ?: 'sagara-minimal') === $value)>{{ $template['name'] }} — {{ $template['description'] }}</option>
    @endforeach
</select>
<label class="label">Penyimpanan foto</label>
<select name="storage_provider" required>
    <option value="local" @selected(old('storage_provider', $event->storage_provider ?: 'local') === 'local')>Joinara (aman, default)</option>
    <option value="google-drive" @selected(old('storage_provider', $event->storage_provider) === 'google-drive')>Google Drive (perlu koneksi)</option>
</select>
<p class="muted">Google Drive belum terhubung. Simpan lokal dulu, lalu hubungkan dari pengaturan event.</p>
<label class="label">Nama folder Google Drive (opsional)</label>
<input type="text" name="storage_folder" maxlength="255" value="{{ old('storage_folder', $event->storage_folder) }}" placeholder="Contoh: Acara 2027 / Gathering Tim" />
<label class="label">Nama pasangan 1 <span class="muted">(opsional)</span></label>
<input type="text" name="partner_1" maxlength="255" value="{{ old('partner_1', $event->partner_1) }}" />
<label class="label">Nama pasangan 2</label>
<input type="text" name="partner_2" maxlength="255" value="{{ old('partner_2', $event->partner_2) }}" />
<label class="label">Tanggal &amp; waktu acara</label>
<input type="datetime-local" name="starts_at" required
       value="{{ old('starts_at', $event->exists ? $event->starts_at->format('Y-m-d\TH:i') : '') }}" />
<label class="label">Lokasi</label>
<input type="text" name="location" maxlength="255" value="{{ old('location', $event->location) }}" />
@error('name')<p class="error">{{ $message }}</p>@enderror
@error('starts_at')<p class="error">{{ $message }}</p>@enderror
