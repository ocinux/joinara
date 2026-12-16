# Spesifikasi Galeri Privat + Moderasi — MVP-8 (issue #9)

Sumber: ocinux/joinara#9. Galeri privat ber-token: hanya media `approved` yang tampil; pemegang tautan tidak melihat `pending` (Q6). Owner moderasi (approve/hide/hapus) + download per file. Mobile-first, tanpa login tamu.

Design system: lihat `design-system.md`. Guide referensi: `guides-referenced.txt` (bagian "MVP-8").

## Tujuan halaman (2 permukaan, bukan 1)

1. **Dashboard owner** — bagian "Galeri & Moderasi" dalam dashboard event (satu halaman baru, link dari nav dashboard). Owner melihat SEMUA media (pending/approved/hidden), memoderasi, dan mengunduh.
2. **Galeri tamu** — halaman publik ber-token `/{slug}/galeri?token=...` (token sama dengan token undangan; tanpa login). Tamu melihat HANYA media `approved`.

Tidak ada tab/switch dinamis di halaman tamu — hanya satu grid. Kesederhanaan > fitur.

---

## Sisi owner: antrean moderasi

### Struktur konten

1. **Header seksi** (H2): "Galeri & Moderasi" + ringkasan jumlah: "3 menunggu persetujuan · 24 disetujui · 1 disembunyikan".
2. **Filter status** — 3 tab-url-driven (bukan tab JS custom): "Menunggu" (default jika ada pending, selain itu "Semua") / "Disetujui" / "Disembunyikan". State via query param `?status=pending|approved|hidden|all` (server-side filter, bukan client-side — simpel, bisa di-bookmark, tidak perlu JS).
3. **Grid media** — `<ul>` of `<li class="media-card">`, grid 2 kolom mobile (gap `--space-2`), 3–4 kolom ≥ 768px. Setiap card:
   - **Thumbnail** — `<img>` thumbnail 320px (lihat Performa), `aspect-ratio: 1/1` + `object-fit: cover` (reserved, tanpa CLS).
   - **Badge status** — di pojok kiri atas thumbnail (overlay, bukan di bawah — hemat ruang vertikal):
     - `pending` → chip "Menunggu" background `#F7F0E6` (--sand) + border `--terracotta`; teks `--ink`.
     - `approved` → chip "Disetujui" background `--success` (#3E6F4F), teks putih (5.9:1 ✓).
     - `hidden` → chip "Disembunyikan" background `#767676`, teks putih (4.5:1 ✓).
     - Semua chip: teks `0.75rem`, padding `0.25rem 0.5rem`, radius `--radius-sm`, `aria-hidden` TIDAK dipakai — chip harus terbaca screen reader (badge state).
   - **Ikon jenis** — overlay pojok kanan atas jika video: ikon play (`aria-hidden="true"`, dekoratif) + `<span class="visually-hidden">Video</span>`.
   - **Preview** — klik thumbnail → native `<dialog>` fullscreen overlay: media ukuran penuh + tombol close + (jika video) `<video controls>`. Fokus pindah ke dialog, `Esc` tutup, focus kembali ke thumbnail asal. Bukan lightbox JS custom — `<dialog>` native.
   - **Aksi moderasi** — baris tombol di bawah thumbnail (untuk pending): `[ Setujui ]` (primary, `--accent`) `[ Sembunyikan ]` (secondary, outline sage) `[ Hapus ]` (destructive, `--error` outline).
     - Untuk approved: tampil `[ Sembunyikan ]` `[ Hapus ]` saja (tanpa Setujui, sudah approved).
     - Untuk hidden: tampil `[ Setujui ]` `[ Hapus ]` saja.
     - Maksimal 3 tombol per card; tinggi ≥ 44px; layout 2 kolom (Setujui + Sembunyikan di satu baris, Hapus full-width di bawah) — Hapus dibedakan visual (warna error) + selalu di posisi paling bawah agar tidak salah-tap di mobile.
   - **Uploader + waktu** — teks kecil (0.875rem, `--ink` dengan opacity 0.7): "Dari: Budi · 2 menit lalu".

### Interaksi moderasi

- **Approve / Hide**: POST via `fetch`, tombol jadi disabled + label "Memproses…" selama request (cegah double-click), lalu card berpindah kategori (DOM di-update; jika user sedang di tab "Menunggu", card hilang dari daftar + toast "Foto disetujui" `role="status"` polite).
- **Hapus** — WAJIB konfirmasi. Gunakan native `<dialog>` (bukan `confirm()` browser): "Hapus foto ini? Tindakan ini tidak bisa dibatalkan." + tombol `[ Batal ]` (default, fokus awal) dan `[ Ya, hapus ]` (warna `--error`). Fokus masuk dialog, `Esc` = batal, fokus kembali ke tombol Hapus asal.
- **Undo tidak di scope MVP** (deleted = permanent di DB); flag ke cofounder apakah butuh soft-delete + undo 30 detik. Default usulan: tanpa undo di MVP (konfirmasi dialog sudah cukup).
- Setelah aksi sukses: live region announce. Setelah aksi gagal: toast `role="alert"` "Gagal memproses, coba lagi" + tombol kembali enabled.

### Empty state (owner)

Teks: "Belum ada media pada status ini." + hint "Media tamu yang baru diunggah akan muncul di sini untuk disetujui." Tanpa ilustrasi — cukup ikon foto netral (SVG inline `aria-hidden="true"`).

---

## Galeri tamu ber-token

### Struktur konten

1. **Header kecil** — nama pasangan (H1, reuse style hero MVP-4, tapi versi ringkas tanpa foto) + sub-teks "Galeri foto & video dari acara".
2. **Grid media** — `<ul class="gallery-grid">` of `<li>`: `<figure>` berisi `<img>` (thumbnail) + `<figcaption class="visually-hidden">` alt-text deskriptif (lihat Aksesibilitas).
3. **Aksi per item** — hanya 1 tombol per kartu: ikon download (SVG inline `aria-hidden="true"` + `<span class="visually-hidden">Unduh foto</span>`), target ≥ 44px. Klik = download thumbnail-resolusi asli (bukan thumbnail). Bukan zip di MVP.
4. **Footer** — "Dibuat dengan ❤ oleh Joinara" (konsisten MVP-4).

HANYA media `status='approved'` yang di-render. Query param `token` invalid → halaman error (lihat state di bawah), bukan grid kosong (bedakan: kosong = belum ada foto; invalid = salah link).

### States

| State | Perilaku | Visual |
|---|---|---|
| **loading (page)** | Skeleton grid ditampilkan sebelum data tiba (atau saat server-rendering delay) | 8 placeholder `<li class="skeleton-card">` dengan `aspect-ratio: 1/1`, animasi CSS `opacity` pulse 1.5s infinite (compositor-only), warna `--sand`; `aria-busy="true"` pada container + `<progress class="loading-spinner" aria-label="Memuat galeri">` visually-hidden untuk screen reader; skeleton diganti konten nyata saat fetch selesai. Tanpa layout shift — skeleton dan konten nyata pakai grid + aspect-ratio sama. |
| **default** | Grid media approved tampil | Sesuai desain di atas |
| **empty** | Belum ada media approved | Teks: "Belum ada foto yang dibagikan." + hint: "Foto akan muncul di sini setelah disetujui pengantin." Tanpa tombol/CTA (tamu tidak bisa apa-apa). |
| **error (page)** | Token invalid / event tidak ada / network gagal | Pesan tengah: "Galeri tidak dapat ditampilkan." + sub-teks: "Tautan mungkin tidak valid atau sudah berakhir." + tombol "Coba lagi" (reload). Warna `--error` untuk ikon, teks tetap `--ink`. |
| **gambar gagal load (per-item)** | `onerror` pada `<img>` individual | Ganti `<img>` dengan placeholder div: ikon gambar rusak (SVG inline `aria-hidden="true"`) + teks "Tidak dapat dimuat" (`0.875rem`, `--error`), ukuran sama dengan thumbnail (`aspect-ratio: 1/1`). Grid tetap utuh, item lain tidak terpengaruh. Tanpa retry otomatis (bisa menumpuk request); user reload manual jika perlu. |
| **video** | Item video pakai `<video preload="none" controls poster="[thumbnail]">` sebagai ganti `<img>` di grid; hanya load saat di-klik (fullscreen dialog) atau saat masuk viewport dengan `poster` tampil | `preload="none"` + `poster` menghindari download video 25MB di grid. |

### Copy Bahasa Indonesia (placeholder, finalisasi cofounder/founder)

- Judul galeri tamu: "Galeri"
- Sub-teks: "Foto dan video dari acara {nama pasangan}"
- Empty: "Belum ada foto yang dibagikan."
- Loading (visually hidden): "Memuat galeri…"
- Error: "Galeri tidak dapat ditampilkan."
- Tombol download: "Unduh foto" / "Unduh video"
- Owner, tombol moderasi: "Setujui" / "Sembunyikan" / "Hapus"
- Owner, dialog hapus: "Hapus foto ini? Tindakan ini tidak bisa dibatalkan."
- Owner, toast sukses: "Foto disetujui." / "Foto disembunyikan." / "Foto dihapus."
- Owner, toast gagal: "Terjadi gangguan. Silakan coba lagi."

---

## Performa (50+ foto, ponsel mid-range)

- **Thumbnail server-side**: generate thumbnail ≤ 320px lebar (WebP, target < 40KB/foto). Grid HANYA load thumbnail, bukan full-res. Full-res hanya saat download / preview dialog. (Saran implementasi, bukan scope design: Laravel `Intervention Image` atau `gd` — dev pilih.)
- **`loading="lazy"`** pada semua `<img>` grid TANPA `fetchpriority="low"` (guide `optimize-image-priority`: "Do not use fetchpriority=low on standard below-the-fold images that are already using loading=lazy"). Tidak ada LCP image di halaman galeri (heading text = LCP), jadi tidak perlu `fetchpriority="high"` di mana pun.
- **`width` & `height` eksplisit** pada setiap `<img>` (320×320) — menghindari CLS sebelum thumbnail load.
- **`content-visibility: auto`** pada setiap `<li>` grid, dengan `contain-intrinsic-size: auto 320px;` (wajib — tanpa ini scrollbar jumping). HANYA untuk item di bawah fold; item pertama (visible viewport) TIDAK diberi class ini. Fallback: property diabaikan browser lama, tetap render normal (Baseline 2025, tidak perlu polyfill).
  - Wajib verifikasi keyboard nav (accessibility guide: content-visibility bisa exclude dari a11y tree di beberapa konfigurasi AT sampai fokus dipindah ke dalam).
- **Pagination / incremental load**: batasi 12 item per halaman via query param `?page=2` (server-side pagination, link "Selanjutnya" / "Sebelumnya"), BUKAN infinite scroll. Alasan: MVP 7 hari, infinite scroll = JS tambahan + aksesibilitas rumit (focus management); pagination native `<a>` lebih murah dan accessible. Flag ke cofounder: jika founder minta infinite scroll, jadi scope tambahan.
- **Grid CSS**: `display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.5rem;` mobile. `@media (min-width: 48rem) { grid-template-columns: repeat(4, 1fr); }` desktop. Tanpa masonry (masonry = custom layout + JS); square grid seragam (object-fit: cover) lebih tenang.
- **Video**: `preload="none"` + poster thumbnail. Tidak ada autoplay.

### Ukuran thumbnail (budget 50 foto di 3G lambat)
- 50 foto × 40KB (thumbnail WebP) ≈ 2MB total — tapi karena lazy-load, yang terdownload di first view hanya ~4-6 foto (~200KB). Full page HTML < 50KB.
- AC: TTI di ponsel mid-range (misal Redmi/realme 3-4 tahun) di jaringan 3G-ish ≤ 3 detik untuk first visible content. Diukur saat QA.

---

## Aksesibilitas

- **Alt text**: setiap foto tamu punya `alt` deskriptif. Karena tamu tidak mengisi caption, default: `"Foto dari acara {nama pasangan}"` + nomor urut ("Foto 1 dari 27"). Jika upload MVP-7 sudah ada field caption (opsional), gunakan itu sebagai alt. Video: pakai `<track>` jika ada caption; jika tidak, minimal poster img + `aria-label` di tombol unduh "Unduh video".
- **Focus order**: urutan logis = urutan DOM (grid → tombol download masing-masing item). Tanpa `tabindex` positif. `:focus-visible` mengikuti design system (outline 3px `--terracotta`, offset 3px).
- **Keyboard nav moderasi (owner)**: tombol Setujui/Sembunyikan/Hapus adalah native `<button>` — Enter/Space aktif by default. Tab melintasi: thumbnail (bukan focusable — `<img>` bukan interactive) → tombol-tombol aksi per card. Thumbnail preview di buka via tombol terpisah `<button class="preview-trigger">` (bukan img onclick), sehingga keyboard user punya akses preview yang sama dengan mouse/touch. Dialog konfirmasi hapus: fokus awal ke `[ Batal ]`, `Esc` close, fokus kembali ke trigger.
- **Live region**: 1 polite region global per halaman (toast sukses moderasi); 1 assertive untuk error kritis (gagal fetch daftar). Tidak lebih — hindari spam screen reader.
- **`lang="id"`**, satu `<main>`, heading hierarkis (`h1` nama pasangan di galeri tamu; `h2` "Galeri & Moderasi" di dashboard owner, di bawah `h1` dashboard).
- **Target size**: semua tombol ≥ 44px (koarse pointer bump via `@media (pointer: coarse)` ke 48px).
- **`prefers-reduced-motion`**: skeleton animation (opacity pulse) tetap jalan tapi diperlambat / dihentikan — sesuai guide `spinner` (slow down, jangan stop, supaya user tahu masih loading).

---

## Wireframe ASCII

### Galeri tamu (mobile 360px)

```
┌────────────────────────────┐
│   Raka & Amira             │
│   Galeri                   │
│  Foto & video dari acara   │
├────────────────────────────┤
│  ┌─────────┐ ┌─────────┐   │
│  │ [foto]  │ │ [foto]  │   │
│  │         │ │         │   │
│  │    [⬇]  │ │    [⬇]  │   │
│  └─────────┘ └─────────┘   │
│  ┌─────────┐ ┌─────────┐   │
│  │ [video] │ │ [foto]  │   │
│  │   ▶    │ │         │   │
│  │    [⬇]  │ │    [⬇]  │   │
│  └─────────┘ └─────────┘   │
│  ┌─────────┐ ┌─────────┐   │
│  │ [foto]  │ │ [foto]  │   │
│  │    [⬇]  │ │    [⬇]  │   │
│  └─────────┘ └─────────┘   │
├────────────────────────────┤
│  ‹ Sebelumnya   1/5  Lanjut›│
├────────────────────────────┤
│  Dibuat oleh Joinara       │
└────────────────────────────┘
```

### Owner — antrean moderasi (mobile 360px)

```
┌────────────────────────────┐
│  ← Dashboard               │
│  Galeri & Moderasi         │
│  3 menunggu · 24 ok · 1    │
├────────────────────────────┤
│ [Menunggu] [Disetujui]     │
│ [Disembunyikan]            │
├────────────────────────────┤
│ ┌────────────────────────┐ │
│ │ [thumbnail]   Menunggu │ │
│ │               (chip)   │ │
│ ├────────────────────────┤ │
│ │ Dari: Budi · 2 mnt     │ │
│ │ [Preview]              │ │
│ │ [Setujui] [Sembunyikan]│ │
│ │ [      Hapus        ]  │ │
│ └────────────────────────┘ │
│ ┌────────────────────────┐ │
│ │ [thumbnail]   Menunggu │ │
│ │ ...                    │ │
│ └────────────────────────┘ │
└────────────────────────────┘
```

---

## Acceptance criteria (selaras issue #9, untuk QA/dev)

- [ ] Pemegang tautan galeri TIDAK melihat media pending/hidden — hanya `approved` (Q6).
- [ ] 50+ foto tetap usable di ponsel mid-range: lazy-load aktif (cek Network tab: hanya thumbnail viewport yang di-fetch), thumbnail ≤ 320px WebP, `content-visibility: auto` di item bawah fold.
- [ ] Grid 2 kolom mobile (360px) tanpa zoom horizontal; 4 kolom desktop.
- [ ] Download per file berfungsi (bukan hanya thumbnail yang terunduh).
- [ ] Owner bisa approve/hide/hapus per media; hapus selalu lewat dialog konfirmasi.
- [ ] Badge status (Menunggu/Disetujui/Disembunyikan) tampil di kartu owner.
- [ ] State lengkap: empty, loading (skeleton), error (halaman), gambar gagal load (per-item).
- [ ] Alt text semua `<img>` deskriptif (default "Foto N dari acara …").
- [ ] Keyboard-only: preview dialog, approve, hide, hapus semuanya bisa dioperasikan tanpa mouse.
- [ ] Touch target ≥ 44px semua tombol.
- [ ] `prefers-reduced-motion` dihormati (skeleton diperlambat, bukan hilang).
- [ ] Copy Bahasa Indonesia, tone hangat, tanpa emoji berlebihan.

## Open items (ke cofounder/founder)

1. Soft-delete + undo 30 detik untuk hapus media — perlu atau cukup dialog konfirmasi? (Default usul: cukup dialog, tanpa undo di MVP.)
2. Pagination vs infinite scroll — usul server-side pagination (12/halaman) untuk MVP; konfirmasi sebelum dev.
3. Download ZIP batch — issue menyebut "per file / zip". Usul: per file saja di MVP-8; ZIP jadi follow-up issue terpisah jika founder mau (perlu lib backend + memori server untuk 50 foto).
4. Ukuran thumbnail final (usul 320px WebP) — butuh keputusan dev soal library image processing (Intervention vs GD native).
5. Preview foto di owner — pakai `<dialog>` native fullscreen atau cukup thumbnail besar inline? Usul: dialog native (lebih sedikit JS, aksesibilitas lebih baik).

## Implementation handoff — keputusan minimum

- Galeri tamu hanya membaca `approved`; endpoint publik wajib memfilter status di server. `pending` dan `hidden` memberi 404/403 generik, tanpa membocorkan keberadaan media.
- Dashboard owner hanya memuat media dari event milik user terautentikasi. Semua aksi approve/hide/delete POST dengan CSRF dan otorisasi event.
- Hapus bersifat permanen untuk MVP setelah dialog konfirmasi. Tidak ada undo; owner melihat toast sukses dan card hilang. Soft-delete/undo bukan syarat implementasi saat ini.
- Pagination server-side 12 item per halaman dipakai untuk owner dan tamu; navigasi native tersedia, posisi/filter query dipertahankan.
- Download memakai endpoint otorisasi yang mengirim file asli; jangan mengekspos storage path atau public directory. Nama file download harus disanitasi.
- Moderation action gagal tidak mengubah status lokal; tombol aktif kembali dan error terlihat. Refresh harus menampilkan status server sebenarnya.
- Thumbnail gagal/metadata rusak tidak menggagalkan card lain; placeholder mempertahankan ukuran grid.

## Acceptance edge cases

- [ ] Token galeri invalid, event tidak ada, dan token valid tanpa media memakai state berbeda sesuai tabel; tidak ada PII/event detail pada error invalid.
- [ ] URL langsung ke pending/hidden dan URL media lintas event tidak mengembalikan file.
- [ ] Dua klik approve/hide/delete menghasilkan satu perubahan efektif; status akhir konsisten setelah refresh.
- [ ] Owner tanpa media melihat empty state; tamu melihat empty approved state, bukan daftar pending.
- [ ] Download file yang sudah hidden/deleted ditolak server; download approved lintas owner ditolak.
- [ ] Pagination halaman terakhir kosong setelah moderasi/deletion mengarah ke halaman valid atau empty state, bukan error.
