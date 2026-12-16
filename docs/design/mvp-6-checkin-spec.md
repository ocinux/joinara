# Spesifikasi Halaman QR Check-in (online + fallback manual) — MVP-6 (issue #7)

Sumber: ocinux/joinara#7. Halaman check-in **owner/operator** (bukan tamu), dipakai di lokasi acara, mobile-first, online-only (Q7).
Design system: lihat `design-system.md`. Guide referensi: `guides-referenced.txt` (bagian MVP-6).

## Tujuan halaman

Operator menandai tamu hadir dengan cepat: scan QR undangan tamu → tandai hadir + waktu. Bila kamera/QR gagal, fallback pencarian nama + tombol tandai manual. Check-in ganda harus idempoten: hasil sama, tidak ada entri baru.

## Prinsip halaman ini (beda dari halaman tamu)

- **Kecepatan > keanggunan**: satu aksi per layar, feedback instan, tanpa dekorasi.
- Panel hasil scan selalu terlihat (bukan toast yang hilang) — operator sering scan berturut-turut dan harus bisa melihat hasil scan terakhir sebelum lanjut.
- Semua tombol ≥ 44px, tersedia keyboard-friendly (operator bisa pakai HP + keyboard eksternal).

## Struktur konten (urutan vertical, 1 kolom, viewport 360px)

1. **Header status koneksi** — badge kecil: `● Online` (teks `--success`) atau `● Koneksi lemah` (teks `--error`). Bukan klaim offline; issue #7 online-only. Update via event `online`/`offline`; jangan pakai deteksi heuristik lain (out of scope).
2. **Kamera scan** — `<video>` preview kamera belakang (hanya mulai setelah user tap tombol "Mulai Scan" — izin kamera butuh user gesture; jangan autoplay tanpa gesture).
   - Overlay bingkai QR di tengah (square `1:1`, garis `--terracotta` 2px, sudut membulat `--radius`).
   - Tombol "Mulai Scan" (default) → berubah jadi "Jeda" saat kamera aktif.
   - Catatan error kamera: `NotReadableError` / `NotAllowedError` → panel error inline + tombol fallback.
3. **Tombol fallback** — di bawah kamera: "Cari Nama (manual)" (secondary button, outline). Selalu terlihat, tidak disembunyikan.
4. **Panel hasil scan** — muncul setelah scan, menggantikan isi kamera sementara (kamera tetap jalan di belakang, bisa "Scan Lagi").
5. **Panel pencarian manual** — terpisah (di bawah, collapsible `<details>` atau tab; pilih: **selalu tampil sebagai section kedua** supaya tidak butuh JS toggling dan tetap ada di DOM).
6. **Daftar hadir live sederhana** — counter "Hadir: 42 dari 120" + daftar 5 check-in terakhir (nama + jam). Refresh otomatis ringan (polling 10s, hanya saat online).

## Komponen

### 1. Kamera scan
- `<video autoplay playsinline muted>` — `muted` wajib (Chrome blok autoplay tanpa mute).
- Constraint: `facingMode: "environment"` (kamera belakang).
- Permission denied → panel error: "Kamera tidak bisa diakses. Gunakan pencarian nama di bawah." (bukan blank screen).
- Ukuran preview: full-width, `aspect-ratio: 1/1` (menghindari CLS; guide `responsive-design`).

### 2. Tombol "Mulai Scan" / "Jeda"
- Primary button, min-height 48px, full-width pada mobile.
- State: default → `Mulai Scan`; loading izin → "Meminta izin kamera…"; aktif → `Jeda` (outline button).
- Disabled saat jaringan offline TIDAK diperlukan — kamera lokal tetap jalan; yang di-disable hanya aksi "Tandai Hadir" yang butuh server.

### 3. Panel hasil scan (4 kemungkinan)
Selalu satu panel yang berubah isi, `role="status"` + `aria-live="polite"`:

| Kondisi | Judul | Isi | Warna | Aksi |
|---|---|---|---|---|
| **Sukses** | "Hadir tercatat" | Nama tamu, jam check-in, jumlah tamu | `--success` | Tombol "Scan Lagi" |
| **Sudah check-in (idempoten)** | "Sudah tercatat hadir" | Nama tamu, jam check-in **pertama**, tulisan "Tidak ada perubahan" | `--sage` (netral, bukan error) | Tombol "Scan Lagi" |
| **Tamu tidak ditemukan** | "QR tidak dikenali" | QR/pesan tidak cocok dengan data tamu; saran: "Coba cari nama manual di bawah" | `--error` | Tombol "Cari Nama" (fokus ke input search) + "Scan Lagi" |
| **Gagal jaringan** | "Gagal mengirim" | "Jaringan lambat atau terputus." | `--error` | Tombol "Coba Lagi" + "Cari Nama" |

- Warna bukan satu-satunya penanda: tiap kondisi punya judul teks berbeda + ikon (✓ / ↻ / ✕, dengan `aria-label`).
- Idempotensi: scan ulang QR tamu yang sudah hadir = state "Sudah check-in", TIDAK menambah record. Dev note (saran, bukan scope design): endpoint check-in harus aman dipanggil ulang — `INSERT ... ON CONFLICT` atau unique constraint pada `guest_id + event_id`, server balas status existing.

### 4. Panel pencarian manual
Form `<form>` biasa, submit eksplisit (tanpa auto-submit per keystroke — sesuai guide `forms`):

| Field | Element | `name` | Validasi | Catatan |
|---|---|---|---|---|
| Nama tamu | `<input type="search">` | `guest_name` | `required`, `maxlength=100` | Label: "Cari nama tamu". `enterkeyhint="search"` |
| (hidden) event | `<input type="hidden">` | `event_id` | — | Dari sesi owner |

- Submit → tampilkan daftar hasil maks 10 (nama + status RSVP + status hadir).
- Tiap hasil = baris dengan tombol "Tandai Hadir" (min 44×44px, padding label).
- Hasil kosong → teks "Tidak ada tamu dengan nama itu." (state empty, bukan error).
- Tamu sudah hadir → tombol berubah jadi badge "Sudah hadir" (disabled, bukan hilang) supaya konsisten idempoten.
- Validasi `:user-invalid` pada input kosong setelah submit; `aria-invalid` disinkronkan via JS (guide `required-field-feedback`).

### 5. Daftar hadir live
- Counter + 5 entri terakhir. Polling 10 detik, hanya saat tab aktif (`document.visibilityState === 'visible'`) dan online.
- Bukan tujuan utama halaman — taruh di bawah, ringan, tanpa animasi masuk per item (menghindari noise visual saat polling).

## States halaman (ringkas)

| State | Perilaku | Visual |
|---|---|---|
| default | Kamera belum aktif; tombol "Mulai Scan" terlihat; panel manual siap | Sesuai desain |
| loading (kamera) | Teks "Meminta izin kamera…" | Button disabled + spinner CSS ringan |
| loading (submit check-in) | Tombol "Tandai Hadir"/"Scan Lagi" disabled, spinner inline | Spinner CSS (guide `spinner`: `<progress class="loading-spinner">` indeterminate) |
| success | Panel hijau "Hadir tercatat" | Sesuai tabel hasil scan |
| sudah check-in | Panel netral "Sudah tercatat hadir" | Sesuai tabel |
| error kamera | Panel error inline + fallback manual otomatis ditonjolkan | `--error` |
| error jaringan | Panel error + tombol "Coba Lagi"; status header jadi "Koneksi lemah" | `--error` |
| empty (search) | "Tidak ada tamu dengan nama itu." | Netral |

## UX jaringan lambat (wajib)

1. **Loading state eksplisit**: spinner + teks "Memproses…" — jangan biarkan tombol diam tanpa feedback.
2. **Timeout**: request check-in timeout 8 detik → state "Gagal mengirim" + tombol "Coba Lagi". Jangan biarkan hang tanpa jawaban.
3. **Idempoten di retry**: "Coba Lagi" boleh dipencet berulang — server tidak membuat entri ganda (keputusan idempotensi di atas).
4. **Status koneksi terlihat**: header badge online/lemah. Jangan klaim "offline mode" — issue #7 online-only.
5. **Feedback haptik/visual scan sukses**: border flash `--success` 0.2s di panel hasil (compositor-safe, opacity/box-shadow ringan). Tidak ada animasi rotasi/spatial.

## Copy Bahasa Indonesia (contoh; finalisasi cofounder)

- Header badge: `● Online` / `● Koneksi lemah`
- Tombol kamera: `Mulai Scan` / `Jeda` / `Meminta izin kamera…`
- Fallback: `Cari Nama (manual)`
- Label search: `Cari nama tamu`
- Placeholder: `Ketik nama tamu…`
- Tombol hasil: `Tandai Hadir` / badge `Sudah hadir`
- Panel sukses: `Hadir tercatat` — `[Nama tamu], pukul [HH.MM]. Total [N] tamu.`
- Panel idempoten: `Sudah tercatat hadir` — `[Nama tamu] sudah check-in pukul [HH.MM]. Tidak ada perubahan.`
- Panel tidak ditemukan: `QR tidak dikenali` — `Coba cari nama manual di bawah.`
- Panel gagal: `Gagal mengirim` — `Jaringan lambat atau terputus. Coba lagi.`
- Empty search: `Tidak ada tamu dengan nama itu.`
- Counter: `Hadir: [N] dari [M] tamu`
- Tombol aksi: `Scan Lagi`, `Cari Nama`, `Tandai Hadir`, `Coba Lagi`

Catatan tone: singkat, imperatif netral, tanpa emoji. Format jam konsisten `HH.MM` (standar Indonesia, bukan `HH:MM`).

## Wireframe ASCII (mobile 360px)

```
┌────────────────────────────┐
│ ● Online          [Keluar] │
├────────────────────────────┤
│  ┌──────────────────────┐  │
│  │                      │  │
│  │    ┌ ─ ─ ─ ┐         │  │
│  │    │  QR   │         │  │
│  │    └ ─ ─ ─ ┘         │  │
│  │                      │  │
│  └──────────────────────┘  │
│  [     Mulai Scan      ]   │
│  [  Cari Nama (manual)  ]  │
├────────────────────────────┤
│  ✓ Hadir tercatat          │
│  Raka Pratama, 10.32       │
│  2 tamu                    │
│  [ Scan Lagi ]             │
├────────────────────────────┤
│  Cari nama tamu            │
│  ┌──────────────────────┐  │
│  │ 🔍 Ketik nama…       │  │
│  └──────────────────────┘  │
│  ────────────────────────  │
│  Rina Kusuma  (Hadir ✓)    │
│  [ Sudah hadir ]           │
│  ────────────────────────  │
│  Andi W.      (RSVP ya)    │
│  [ Tandai Hadir ]          │
├────────────────────────────┤
│  Hadir: 42 dari 120        │
│  10.32 Raka P.             │
│  10.29 Budi S.             │
└────────────────────────────┘
```

## Aksesibilitas

- `lang="id"`; satu `<main>`; heading `h1 "Check-in Tamu"` → `h2` per seksi (Kamera, Cari Nama, Daftar Hadir).
- Semua tombol ≥ 44px; `@media (pointer: coarse)` bump ke 48px.
- `:focus-visible` outline 3px `--terracotta`, offset 3px (dari design system).
- Live region: `role="status"` polite untuk hasil scan & counter; `role="alert"` hanya untuk gagal submit check-in.
- Ikon punya `aria-label`; teks status tetap ada (warna bukan satu-satunya indikator).
- Safe-area: `padding-bottom: env(safe-area-inset-bottom)` pada container bawah (guide `form-factor-adaptation`).

## Animasi (≤ 300ms, `prefers-reduced-motion`)

- Flash border sukses/error: `box-shadow` + `border-color` 0.2s ease-out. Hanya warna (compositor-safe).
- Spinner: pakai pola guide `spinner` — `<progress>` indeterminate; di `prefers-reduced-motion` animasi dash dimatikan, jadi indikator statis + teks "Memproses…".
- Tidak ada slide/fade per entry daftar hadir (mengganggu polling); langsung tampil.
- `@media (prefers-reduced-motion: no-preference)` membungkus animasi dash spinner; warna transition tetap aktif (non-spatial, sesuai guide `motion`).

## Acceptance criteria (untuk QA/dev, selaras issue #7)

- [ ] Scan QR terdaftar → hadir tercatat < 2 detik di jaringan normal.
- [ ] Scan QR tamu yang sudah hadir → panel "Sudah tercatat hadir", tidak ada record baru (idempoten).
- [ ] QR tidak dikenal → panel error + tombol fallback pencarian nama, fokus pindah ke input search.
- [ ] Pencarian nama → hasil list + tombol "Tandai Hadir" berfungsi; tamu sudah hadir = badge disabled.
- [ ] Kamera ditolak/gagal → pesan error jelas, fallback manual tetap bisa diakses.
- [ ] Jaringan lambat → spinner + timeout 8 detik + retry yang aman (idempoten).
- [ ] Badge status koneksi online/lemah selalu terlihat.
- [ ] Viewport 360px tanpa zoom horizontal; touch target ≥ 44px.
- [ ] `prefers-reduced-motion` dihormati; animasi ≤ 300ms.
- [ ] Copy Bahasa Indonesia natural, tanpa emoji berlebihan.

## Open items (ke cofounder/founder)

1. Keputusan teknis idempotensi check-in (unique constraint DB vs logic app) — flag ke dev; design tidak memaksakan.
2. QR tamu berisi apa: `invitation_code` (dari MVP-4) vs `guest_id`? Rekomendasi: pakai `invitation_code` yang sudah ada agar konsisten dan tidak bocor ID internal.
3. Apakah operator bisa membuka halaman check-in di 2 perangkat sekaligus ( concurrency)? Untuk MVP asumsi 1 perangkat; kalau lebih, polling daftar hadir harus pakai ETag/last-id.
4. Auto-focus behavior setelah scan sukses: kembali ke kamera otomatis atau butuh tap "Scan Lagi"? Default usulan: butuh tap (operator sadar hasil), bukan auto-scan beruntun yang bisa salah baca.

## Implementation handoff — keputusan minimum

- QR membawa `invitation_code`, bukan ID database; server validasi code terhadap event milik operator.
- Check-in hanya boleh untuk operator yang terautentikasi dan event miliknya; tamu/event tidak ditemukan memakai pesan generik, tanpa membocorkan data.
- Retry, scan ulang, dan dua tab harus aman: satu tamu memiliki paling banyak satu check-in; respons kedua tetap state "Sudah tercatat hadir" dengan waktu pertama.
- Kamera berhenti saat halaman ditinggalkan atau operator menekan "Jeda"; stream ditutup (`track.stop()`), tanpa meminta izin ulang pada setiap scan.
- Jika polling gagal, pertahankan counter/daftar terakhir dan tampilkan status koneksi; jangan kosongkan data seolah tidak ada tamu.

## Acceptance edge cases

- [ ] QR valid milik event lain tidak menandai hadir dan memakai state "QR tidak dikenali".
- [ ] QR kosong/rusak, izin kamera ditolak, dan kamera tidak tersedia tetap menyediakan pencarian manual.
- [ ] Klik ganda pada "Tandai Hadir" atau retry bersamaan menghasilkan satu record.
- [ ] Navigasi keluar saat kamera aktif menghentikan stream; kembali ke halaman mulai dari state aman.
- [ ] Polling gagal tidak menghapus hasil terakhir; retry berikutnya memuat data terbaru.
