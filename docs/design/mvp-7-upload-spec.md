# Spesifikasi Upload Foto/Video Tamu — MVP-7 (issue #8)

Sumber: ocinux/joinara#8. Halaman dibuka tamu via link token (tanpa login), mobile-first.
Design system: lihat `design-system.md` (ada di worktree t_b0c562ed, belum merge — flag ke cofounder).
Guide referensi: `guides-referenced.txt` (bagian "file upload progress", "image preview", "error state").

## Tujuan halaman

Tamu membuka link undangan → scroll ke seksi "Bagikan Momen" → pilih 1 foto/video → lihat preview → kirim → dapat konfirmasi "menunggu moderasi". Media `pending` default: **tidak tampil ke publik** sampai owner approve (selaras backlog item 8 / issue #9).

Keputusan desain (sudah diputuskan di spec ini, dev tidak perlu memilih ulang):

- **1 file per unggahan.** Upload ulang bisa dilakukan berkali-kali dengan tautan yang sama. Alasan: progress bar per file jelas, error handling sederhana, SQLite MVP 7 hari tidak butuh queue multi-file. Multi-file = tambahan UX, bukan kebutuhan tamu (tamu datang untuk mengucapkan selamat, bukan memindahkan galeri).
- **Preview wajib sebelum kirim** — video salah pilih adalah bug UX termahal (25 MB terbuang di jaringan tamu).
- **Progress determinate** (bukan spinner) karena upload punya persentase nyata dari XHR `upload.onprogress`.

## Struktur halaman (mobile 360px, 1 kolom)

Halaman undangan MVP-4 tetap satu halaman; seksi upload adalah `<section>` tambahan setelah form RSVP:

1. **Judul seksi** (H2): "Bagikan Momen Bahagia"
2. **Intro 1 kalimat**: helper copy (di bawah).
3. **Field file picker** (rincian di bawah).
4. **Area preview** (muncul hanya setelah file dipilih).
5. **Tombol "Kirim"** + **progress bar** (muncul saat upload).
6. **Panel status** setelah submit.
7. **Tautan kecil**: "Privasi" + "Minta hapus data saya" (jalur permintaan hapus manual, backlog item 3) — konsisten dengan halaman undangan, flag posisi final ke cofounder.

## Form upload — rincian

Satu field dalam satu `<form>`, label di atas input (stacked):

| Field | Element | `name` | Validasi | Catatan |
|---|---|---|---|---|
| Pilih file | `<input type="file" accept="image/jpeg,image/png,image/heic,video/mp4,video/webm">` | `media` | `required`; cek MIME+ekstensi, ukuran, durasi (video) | Label: "Pilih foto atau video" |
| (hidden) token | `<input type="hidden">` | `token` | — | Token unik dari URL tautan (satu token per event, bukan per tamu — beda dengan RSVP) |
| Nama pengirim | `<input type="text">` | `guest_name` | `required`, `maxlength=100` | Label: "Nama Anda" — wajib agar owner tahu siapa pengirim |

Catatan implementasi (saran dev, bukan scope design):

- `accept` memfilter picker di OS, **bukan** validasi — MIME + ekstensi tetap dicek di JS saat file dipilih dan server-side saat diterima (WAJIB per backlog item 3).
- Ukuran file dibaca dari `file.size` sebelum upload dimulai (fail-fast, tidak buang kuota tamu).
- Durasi video dibaca via `video.played`/`loadedmetadata` (`URL.createObjectURL` + `<video>` hidden) sebelum upload. HEIC di banyak browser tidak bisa dipreview — lihat fallback preview di bawah.
- Progress upload: `XMLHttpRequest` (`xhr.upload.onprogress`) — Fetch API belum punya upload progress andal lintas browser. Native `<progress>` element (`value`/`max`), `accent-color: var(--accent)`, label eksplisit via `<label for>`.
- Disable tombol kirim setelah klik valid (cegah double-upload) — sama dengan pola MVP-4.
- Batas uji awal (dari issue, **belum final**): foto JPEG/PNG/HEIC, video MP4/WebM, ≤ 25 MB/file, video ≤ 2 menit. Angka ini hanya titik awal; dikunci/diubah dari hasil uji nyata (P1 test plan, backlog item 10, Q8). UI menampilkan angka ini dari config server, bukan hardcode di copy — supaya perubahan batas tidak menyentuh copy.

## Preview sebelum kirim

Setelah file valid dipilih, area preview muncul menggantikan tombol "Pilih file":

- **Foto JPEG/PNG**: `<img src="{objectURL}" alt="Pratinjau: {nama file}">`, `aspect-ratio` reserved (maks tinggi 240px, `object-fit: cover`) — hindari layout shift.
- **Video MP4/WebM**: `<video controls preload="metadata">` + poster kosong; tamu bisa play sebelum kirim. Tombol "Ganti file" di bawahnya.
- **HEIC (iOS)**: browser umumnya tidak bisa render HEIC → tampilkan placeholder kartu (ikon foto + nama file + ukuran, tanpa thumbnail) dan tetap boleh dikirim. Jangan gagalkan upload hanya karena preview gagal render. Flag ke cofounder: konversi HEIC→JPEG di klien (WebCodecs/canvas) adalah nice-to-have, bukan MVP.
- Di bawah preview selalu ada: nama file, ukuran ("3,2 MB"), tombol sekunder "Ganti file" (≥ 44px).

## Progress bar upload

- Muncul setelah klik "Kirim", menggantikan tombol (tombol jadi disabled/hidden).
- Native `<progress id="upload-progress" max="100" value="{pct}">` + `<label for="upload-progress">Mengunggah… {pct}%</label>` — screen reader punya `role="progressbar"` implisit.
- Sebelum persentase pertama masuk (XHR headers sent), state indeterminate: `<progress>` tanpa `value`, teks "Menyiapkan unggahan…".
- Setelah 100%: teks berubah "Menyimpan…" (server masih proses) — jangan langsung sukses sebelum response 2xx.
- Jangan fokuskan `<progress>` (non-interaktif); pengumuman selesai lewat `role="status"` polite.

## States

| State | Perilaku | Visual |
|---|---|---|
| **default** | Field kosong, hanya tombol pilih file | Sesuai desain |
| **file terpilih (preview)** | Preview foto/video + nama + ukuran + tombol "Ganti file" + "Kirim" aktif | Preview card `--radius`, `--shadow-sm` |
| **validating** | Cek ukuran/durasi (~instan, tidak butuh spinner terpisah) | Dilewati langsung ke preview atau error |
| **uploading** | Progress bar determinate, form `inert`, tombol disabled | Bar `--accent` di track `--sand`; teks "Mengunggah… 42%" |
| **error: tipe salah** | Kembali ke default, pesan di bawah field, `role="alert"` | Warna `--error` (#A63A2C), pesan per tipe (copy di bawah) |
| **error: ukuran > batas** | Sama | Tampilkan batas aktual: "Maksimal 25 MB" |
| **error: durasi video > 2 menit** | Sama | "Video maksimal 2 menit" |
| **error: jaringan gagal / timeout** | Progress berhenti, tampilkan panel error dengan 2 tombol: "Coba lagi" (re-upload seluruh file dari awal) dan "Simpan draf" (out of scope — hanya tombol Coba lagi untuk MVP) | Panel `--error` border; file tetap di state preview agar tidak pilih ulang |
| **error: server menolak (4xx/5xx)** | Sama dengan jaringan, tapi pesan beda jika penyebab diketahui (mis. rate limit) | "Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi." |
| **success: menunggu moderasi** | Form diganti panel status; `aria-live="polite"` mengumumkan | Panel `--success`: "Terima kasih! {nama file} sudah kami terima dan akan tampil setelah diperiksa." + catatan kecil: "Foto/video Anda tidak langsung tampil di galeri." |
| **token invalid/kedaluwarsa** | Seluruh seksi diganti notice; tidak ada form | "Tautan tidak valid atau sudah berakhir. Silakan hubungi pengundang." (selaras fallback MVP-4) |

Pesan error selalu: apa yang salah + apa yang harus dilakukan + non-color cue (ikon/teks), tidak hanya border merah.

## Copy Bahasa Indonesia (placeholder, final oleh cofounder/founder)

- Judul seksi: "Bagikan Momen Bahagia"
- Intro: "Punya foto atau video dari acara ini? Bagikan ke kami lewat tautan ini."
- Label field: "Pilih foto atau video"
- Helper di bawah field: "Foto atau video, maksimal 25 MB. Video maksimal 2 menit."
- Tombol kirim: "Kirim"
- Uploading: "Mengunggah… {pct}%" / "Menyiapkan unggahan…" / "Menyimpan…"
- Error tipe: "Format file belum didukung. Gunakan foto JPEG, PNG, atau HEIC, atau video MP4/WebM."
- Error ukuran: "Ukuran file melebihi batas. Maksimal 25 MB."
- Error durasi: "Video terlalu panjang. Maksimal 2 menit."
- Error jaringan: "Koneksi terputus saat mengunggah. Periksa internet Anda, lalu coba lagi."
- Tombol retry: "Coba lagi"
- Success pending: "Terima kasih! {nama file} sudah kami terima dan akan tampil setelah diperiksa."
- Catatan pending: "Unggahan Anda tidak langsung tampil di galeri."
- Token invalid: "Tautan tidak valid atau sudah berakhir. Silakan hubungi pengundang."

Tanpa emoji. Tone hangat tapi tidak berlebihan — ini form utilitas, bukan hero.

## Wireframe ASCII (mobile 360px)

```
┌────────────────────────────┐
│  (halaman undangan MVP-4)  │
├────────────────────────────┤
│  Bagikan Momen Bahagia     │
│  Punya foto atau video     │
│  dari acara ini? Bagikan   │
│  ke kami lewat tautan ini. │
│                            │
│  Nama Anda                 │
│  ┌──────────────────────┐  │
│  │                      │  │
│  └──────────────────────┘  │
│                            │
│  Pilih foto atau video     │
│  ┌──────────────────────┐  │
│  │   [+ Pilih File]     │  │
│  └──────────────────────┘  │
│  Foto/video, maks 25 MB.   │
│                            │
│  ┌──────────────────────┐  │
│  │  [preview foto/video]│  │
│  │  DSC_1234.jpg  3,2MB │  │
│  │  [ Ganti file ]      │  │
│  └──────────────────────┘  │
│                            │
│  [       Kirim       ]     │
├────────────────────────────┤
│  (state uploading)         │
│  Mengunggah… 42%           │
│  ▓▓▓▓▓░░░░░░░░░            │
├────────────────────────────┤
│  (state success)           │
│  Terima kasih!             │
│  DSC_1234.jpg diterima,    │
│  tampil setelah diperiksa. │
└────────────────────────────┘
```

## Aksesibilitas & responsive

- Viewport 360px: semua elemen satu kolom, tanpa zoom horizontal; preview card `width: 100%`, tinggi terbatas.
- Touch target ≥ 44px: tombol pilih file, "Ganti file", "Kirim", "Coba lagi" (padding, bukan ukuran glyph).
- Label di atas input (stacked); `<progress>` berlabel via `<label for>`.
- `:focus-visible` outline 3px solid `--terracotta`, offset 3px (konsisten design system).
- Error announce: `aria-invalid="true"` sinkron dengan `:user-invalid`; pesan error dirujuk via `aria-describedby` hanya saat invalid; submit gagal = focus pindah ke pesan error.
- `role="status"` (polite) untuk "menunggu moderasi"; `role="alert"` untuk error kritis (gagal upload).
- Animasi progress ≤ 300ms transition hanya warna; tanpa animasi spatial baru; `prefers-reduced-motion` dihormati.
- File input tetap native (`<input type="file">` visual-hidden di dalam dropzone-button yang berlabel) — jangan replace dengan custom picker penuh; `accent-color` untuk branding.

## Acceptance criteria (untuk QA/dev, selaras issue #8)

- [ ] Usable di viewport 360px tanpa zoom horizontal.
- [ ] Lighthouse a11y 0 error kritis (kontras, label, focus, lang).
- [ ] Touch target ≥ 44px.
- [ ] Preview muncul sebelum kirim; foto + video ter-preview; HEIC fallback placeholder.
- [ ] Progress bar determinate berdasarkan byte terkirim; indeterminate sebelum byte pertama.
- [ ] Validasi tipe/ukuran/durasi di client + server; angka batas dari config, bukan hardcode.
- [ ] Error jaringan → tombol "Coba lagi" muncul; file tidak hilang dari state.
- [ ] Setelah sukses: status `pending`, copy "menunggu moderasi" jelas, media TIDAK tampil di galeri publik.
- [ ] `prefers-reduced-motion` dihormati.
- [ ] Copy Bahasa Indonesia, tanpa emoji berlebihan.
- [ ] Batas uji 25 MB / 2 menit ditandai sebagai angka awal; hasil uji nyata (P1 test plan) yang mengunci nilai final.

## Open items (ke cofounder/founder)

1. `guest_name` di form upload — wajib atau opsional? Usul: wajib (owner perlu tahu siapa pengirim saat moderasi; tanpa login, nama adalah satu-satunya identitas).
2. Batas jumlah unggahan per tamu/link (mis. maks 10 file per token)? Perlu keputusan sebelum dev — berkaitan dengan rate limit (backlog item 3).
3. Konversi HEIC → JPEG di sisi klien/server: MVP skip (disimpan apa adanya, owner convert saat approve) atau wajib? Default usul: skip, catat sebagai riset lanjutan.
4. Format URL token upload: sama dengan keputusan format undangan MVP-4 (path vs query) — sebaiknya satu keputusan untuk keduanya.
5. Angka batas (25 MB / 2 menit) dikunci setelah P1 test plan; UI copy jangan hardcode.

## Implementation handoff — keputusan minimum

- `guest_name` wajib, `maxlength=100`; tampilkan nama pada antrean moderasi. Nama adalah label pengirim, bukan autentikasi.
- Satu token upload berlaku untuk satu event, bukan satu tamu. Usulan default untuk keputusan cofounder: rate limit per token + alamat jaringan, maksimum 10 file per 24 jam. Saat tercapai, tampilkan "Terlalu banyak unggahan. Coba lagi besok.".
- Server wajib menyimpan media di lokasi non-public dan hanya mengeluarkan URL melalui endpoint yang memeriksa status/event. Jangan percaya MIME, ekstensi, ukuran, atau durasi dari browser.
- Upload gagal sebagian, timeout, refresh, atau klik ulang tidak boleh membuat status `approved`; media hanya `pending` setelah respons sukses. Retry membuat unggahan baru dan tetap dibatasi rate limit.
- File HEIC boleh disimpan tanpa preview; video yang metadata/durasinya tidak dapat dibaca di browser tetap divalidasi server dan dapat ditolak dengan pesan umum.
- Token invalid/kedaluwarsa tidak menampilkan form, nama event, atau media.

## Acceptance edge cases

- [ ] MIME/ekstensi palsu, file kosong, ukuran/durasi melebihi config, dan payload tanpa file ditolak client/server.
- [ ] Nama kosong atau >100 karakter ditolak dengan pesan dekat field; fokus kembali ke field pertama yang invalid.
- [ ] Klik Kirim dua kali hanya menghasilkan satu request aktif; state uploading mencegah duplikasi UI.
- [ ] Putus jaringan setelah 100% sebelum respons tetap tampil sebagai gagal, bukan sukses; file tetap siap untuk "Coba lagi".
- [ ] Media pending tidak dapat diakses melalui URL langsung oleh tamu atau tanpa token event.
