# Handoff design MVP-6–8

Spec siap implementasi:

- `docs/design/mvp-6-checkin-spec.md`
- `docs/design/mvp-7-upload-spec.md`
- `docs/design/mvp-8-gallery-spec.md`
- `docs/design/design-system.md`
- `docs/design/guides-referenced.txt`

## Acceptance ringkas

| MVP | Lulus bila |
|---|---|
| MVP-6 QR check-in | QR valid menandai hadir; scan ulang/idempotensi tidak membuat record kedua; QR invalid, kamera gagal, dan jaringan lambat punya fallback/error jelas; manual search berfungsi; operator/event terisolasi; 360px dan keyboard usable. |
| MVP-7 Upload | Nama pengirim wajib; satu file per kirim; preview foto/video atau fallback HEIC; validasi client + server dari config; progress nyata; retry tidak mengklaim sukses sebelum 2xx; media tersimpan `pending`, tidak publik; token/rate limit/URL aman. |
| MVP-8 Galeri/moderasi | Tamu hanya melihat `approved`; owner melihat dan mengubah status media event miliknya; delete memakai dialog dan permanen di MVP; download melalui endpoint terotorisasi; pagination 12; loading/empty/error/per-item failure lengkap; 50+ foto tetap usable; keyboard, alt text, touch target lulus. |

## Keputusan siap dipakai dev

- QR memakai `invitation_code`, bukan ID internal.
- Upload `guest_name` wajib. Batas 10 file/token/24 jam adalah **usulan default menunggu konfirmasi cofounder**.
- Storage media non-public; akses selalu lewat endpoint otorisasi.
- Hapus media permanen tanpa undo untuk MVP.
- Pagination server-side 12 item; ZIP batch di luar MVP.
- HEIC boleh disimpan tanpa preview; konversi bukan MVP.

## Keputusan masih perlu cofounder

1. Setujui rate limit upload 10 file/token/24 jam dan aturan per alamat jaringan.
2. Setujui batas final 25 MB/file dan video 2 menit setelah uji nyata.
3. Pilih library thumbnail (`GD` native atau dependency yang sudah tersedia); bukan keputusan UX.
4. Pastikan format URL token konsisten dengan MVP-4.

Audit tidak menyentuh `app/`, `routes/`, `database/`, atau implementasi aplikasi.
