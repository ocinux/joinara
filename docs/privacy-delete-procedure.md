# Prosedur hapus data tamu / event (manual)

Owner pemegang akses dashboard Joinara yang mengeksekusi penghapusan. Semua
operasi manual — belum ada jalur penghapusan via undangan.

Permintaan tamu masuk melalui kontak owner di halaman undangan (lihat
`/privasi`). Owner menerima permintaan, lalu ikuti salah satu prosedur di bawah.

## Hapus satu event (semua tamu + RSVP + check-in ikut terhapus)

1. Dashboard → buka event → **Hapus event**.
2. Jika event punya foto yang sudah disalin ke Google Drive, Joinara menghapus
   salinan Drive lebih dulu. Untuk foto approved yang belum sempat menyimpan
   `drive_file_id` karena timeout, Joinara mencari dan menghapus salinan Drive
   berdasarkan `joinara_upload_key` + `joinara_event_id` di folder Drive. Bila
   Google Drive terputus atau penghapusan Drive gagal, event tidak dihapus dan
   pesan error ditampilkan; hubungkan kembali Drive lalu ulangi. Ini mencegah
   salinan Drive yatim tanpa catatan aplikasi.
3. Setelah salinan Drive beres, Joinara menghapus file lokal di
   `media/event-{id}/` dan memeriksa hasilnya. Jika penyimpanan lokal menolak
   menghapus file, event dan seluruh metadata media tetap disimpan, Joinara
   menampilkan pesan error, dan operasi tidak dilaporkan sukses. Ulangi setelah
   storage lokal sehat. Jika semua file lokal berhasil dihapus, baris `events`,
   `guests`, `rsvps`, `check_ins`, `media` terhapus kaskade.
4. Khusus pemulihan manual jika aplikasi tidak bisa dijalankan, periksa dulu
   Drive dan hapus file yang tercatat di kolom `media.drive_file_id` sebelum
   menjalankan `rm -rf storage/app/private/media/event-{id}`.

## Hapus satu tamu saja

Untuk foto tamu yang masih ada di antrean media, hapus lewat dashboard:
Event → **Foto Event** → **Hapus**. Jalur ini menghapus salinan lokal dan
Drive sekaligus dengan aman. Setelah itu hapus tamu lewat dashboard atau
tinker:

```bash
php artisan tinker
```

```php
$guest = App\Models\Guest::where('event_id', 1)->where('name', '<Nama tamu>')->first();
$guest->delete(); // RSVP & check-in ikut kaskade; media lama menjadi tanpa guest_id
```

Jangan menghapus baris `media` langsung lewat SQL/tinker bila `drive_file_id`
masih terisi. Salinan Drive harus dihapus lebih dulu lewat dashboard atau
Google Drive agar tidak meninggalkan file yatim.

## Hapus hanya RSVP (tamunya tetap)

```php
App\Models\Rsvp::where('guest_id', $guest->id)->delete();
```

## Retensi

Data disimpan sampai owner menghapusnya — tidak ada retensi otomatis di MVP.
Backup berkala: salin file database SQLite + folder `storage/app/private`.
File Google Drive yang dibuat lewat integrasi mengikuti retensi di akun Drive
pemilik acara; Joinara tidak menghapus file Drive saat koneksi diputus.
