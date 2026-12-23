{{-- Shared form body for create/edit (subset of Event fields; token & owner never editable). --}}
<label class="label">Nama event *</label>
<input type="text" name="name" required maxlength="255" value="{{ old('name', $event->name) }}" placeholder="Contoh: Gathering Komunitas Fotografi" />
<label class="label">Jenis event *</label>
<select name="event_type" id="event_type" required>
    @foreach(['wedding' => 'Pernikahan', 'birthday' => 'Ulang tahun', 'corporate' => 'Korporat', 'community' => 'Komunitas', 'concert' => 'Konser', 'other' => 'Lainnya'] as $value => $label)
        <option value="{{ $value }}" @selected(old('event_type', $event->event_type ?: 'wedding') === $value)>{{ $label }}</option>
    @endforeach
</select>
<fieldset class="template-picker">
    <legend class="label">Pilih suasana acara</legend>
    <p class="muted">Pilih tampilan yang cocok. Anda bisa menggantinya nanti.</p>
    @foreach(\App\Http\Controllers\EventController::TEMPLATES as $value => $template)
        <label class="template-option" data-types="{{ implode(',', $template['types']) }}">
            <input type="radio" name="template_key" value="{{ $value }}" @checked(old('template_key', $event->template_key ?: 'sagara') === $value) required>
            <span class="template-thumb template-{{ $value }}" aria-hidden="true"><span>Contoh tampilan</span><strong>{{ $template['name'] }}</strong></span>
            <span><strong>{{ $template['name'] }}</strong><small>{{ $template['description'] }}</small><span class="selected-copy">Pilih template</span></span>
        </label>
    @endforeach
</fieldset>
<script>
    (() => {
        const type = document.getElementById('event_type');
        const options = [...document.querySelectorAll('.template-option')];
        const update = () => {
            const visible = options.filter(option => option.dataset.types.split(',').includes(type.value));
            options.forEach(option => {
                const allowed = visible.includes(option);
                option.hidden = !allowed;
                const input = option.querySelector('input');
                input.disabled = !allowed;
                if (!allowed) input.checked = false;
            });
            if (!visible.some(option => option.querySelector('input').checked)) {
                visible[0]?.querySelector('input').click();
            }
        };
        type.addEventListener('change', update);
        const query = new URLSearchParams(window.location.search);
        if (query.has('event_type') && [...type.options].some(option => option.value === query.get('event_type'))) type.value = query.get('event_type');
        if (query.has('template_key')) {
            const requested = options.find(option => option.querySelector('input').value === query.get('template_key'));
            if (requested && requested.dataset.types.split(',').includes(type.value)) requested.querySelector('input').checked = true;
        }
        update();
    })();
</script>
<label class="label">Penyimpanan foto</label>
<input type="hidden" name="storage_provider" value="local">
<p class="muted">Penyimpanan Joinara aktif. Koneksi Google Drive belum tersedia; foto baru belum bisa diarahkan ke Drive.</p>
<label class="label">Nama folder Google Drive (catatan saja, opsional)</label>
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
@error('template_key')<p class="error" role="alert">{{ $message }}</p>@enderror
