# Sistem Absensi Sekolah

Aplikasi absensi guru dan staf MI Lantaburo. Guru absen dari HP dengan kamera dan lokasi, mengajukan izin, lalu mencari pengganti sendiri. Admin mengatur jadwal, bendahara menghitung gaji dari data yang sama.

## Yang bisa dilakukan

- Guru absen masuk dan pulang per sesi dengan foto muka, dan harus berada di sekitar sekolah.
- Ada dua cara absen yang dipilih lewat `.env`: paket lengkap (wajah dicocokkan dan ada arahan gerakan) atau paket biasa (foto muka saja).
- Di paket lengkap, wajah didaftarkan sekali lewat empat gerakan kepala. Data wajah disimpan terenkripsi.
- Izin, sakit, cuti, tugas luar, dan izin sementara diajukan dari aplikasi. Guru pengganti menjawab sendiri bersedia atau tidak.
- Gaji bulanan dihitung dari absen dan izin, lengkap dengan slip dan rekap PDF. Gaji yang sudah dikunci hanya bisa dibuka lagi oleh super admin, dan alasannya tercatat.
- Rekap absensi dan guru pengganti bisa diunduh sebagai Excel atau PDF.
- Aplikasi bisa dipasang di HP dan mengirim pengingat absen.
- Guru yang tercatat alfa padahal hadir bisa mengajukan koreksi. Jatahnya diatur admin, bawaannya 3 kali sebulan.
- Absen yang hilang karena aplikasi mati bisa diisi lewat Excel. Isinya diperiksa dulu, dan bisa dibatalkan lagi.
- Admin bisa menutup aplikasi sementara untuk maintenance. Batas absen yang lewat saat itu tidak otomatis jadi alfa.
- Pengumuman muncul saat aplikasi dibuka dan harus ditandai sudah dibaca.
- Admin mengelola guru, sesi, lokasi sekolah, jadwal kerja, piket, dan hari libur.

Ada lima peran: super admin, guru, bendahara, kepala sekolah, dan tenaga kependidikan.

## Dibuat dengan

| Bagian | Teknologi |
|---|---|
| Backend | Laravel 12, PHP 8.2+ |
| Database | MySQL atau MariaDB |
| Tampilan | Blade, CSS dan JavaScript biasa di `public/`, Service Worker |
| PDF dan Excel | DomPDF 3.1, Maatwebsite Excel 3.1 |
| Notifikasi | laravel-notification-channels/webpush 12 |
| Pengenal wajah | FastAPI, InsightFace `buffalo_l`, ONNX Runtime, OpenCV |
| Tes | PHPUnit 11, Pytest |

## Yang perlu disiapkan

- PHP 8.2 atau lebih baru, dengan ekstensi yang diminta Laravel dan GD.
- Composer dan MySQL atau MariaDB.
- Docker Compose untuk menjalankan pengenal wajah. Tidak perlu kalau memakai paket biasa.
- HTTPS di server. Tanpa itu browser tidak mengizinkan kamera, lokasi, dan notifikasi.

## Memasang di komputer sendiri

```bash
git clone https://github.com/tarothejungle/sistem-absensi-sekolah.git
cd sistem-absensi-sekolah
cp .env.example .env
composer install
php artisan key:generate
```

Isi dulu `DB_*` dan `FACE_SERVICE_API_KEY` di `.env`. Container pengenal wajah memakai `FACE_SERVICE_API_KEY` yang sama.

```bash
docker compose up --build -d
php artisan migrate
php artisan admin:create-super
php artisan serve
```

Mau langsung mencoba dengan data contoh? Jalankan `php artisan db:seed` di database yang masih kosong, sebagai ganti `admin:create-super`. Akunnya `ADM001`, `KS001`, dan `GURU001`, semuanya dengan kata sandi `password`. Perintah ini ditolak di server.

## Pengaturan

### Wajib di server

Isi `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `FORCE_HTTPS=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, lalu aktifkan Turnstile dengan site key, secret key, dan hostname yang benar. Aplikasi menolak jalan kalau ada yang kurang.

`TRUSTED_PROXIES` diisi CIDR reverse proxy yang benar. Jangan pakai `*`.

### Cara absen

Pilih lewat `FACE_VERIFICATION_ENABLED` di `.env`. Lokasi dan foto muka selalu wajib.

| | `true`, paket lengkap (bawaan) | `false`, paket biasa |
|---|---|---|
| Lokasi (GPS) | Ya | Ya |
| Foto muka | Ya | Ya |
| Wajah dicocokkan | Ya | Tidak |
| Arahan gerakan (liveness) | Setiap absen | Tidak |
| Daftar wajah dulu | Wajib | Tidak ada |
| Pengenal wajah di Docker | Harus jalan | Tidak dipakai |

Setelah diubah, jalankan `php artisan optimize:clear`. Kalau memakai `config:cache`, jalankan lagi perintah itu. Data wajah yang sudah terdaftar tidak terhapus saat pindah ke paket biasa.

### Identitas sekolah

`SCHOOL_NAME`, `SCHOOL_CITY`, dan `SCHOOL_HEAD_TITLE` muncul di laporan dan data integrasi.

### Email

Isi `MAIL_*` supaya guru yang lupa kata sandi bisa menerima tautannya lewat email.

### Aplikasi di HP dan notifikasi

Isi `PWA_ENABLED=true` supaya aplikasinya bisa dipasang di HP. Untuk notifikasi, buat dulu kuncinya:

```bash
php artisan webpush:vapid
```

Perintah ini menulis `VAPID_PUBLIC_KEY` dan `VAPID_PRIVATE_KEY` ke `.env`. Jangan dijalankan ulang di server yang sudah dipakai, karena semua perangkat harus menyalakan notifikasi lagi.

Isi juga `VAPID_SUBJECT` dengan alamat HTTPS aplikasi atau `mailto:`, lalu `PUSH_ENABLED=true`. Kalau variabel lama `PUSH_VAPID_*` masih terisi, nilai itulah yang dipakai. `PUSH_ALLOWED_HOSTS` membatasi layanan notifikasi yang boleh dihubungi server. Di server, pakai queue database dan jalankan worker-nya.

Setelah mengubah `.env`, jalankan `php artisan optimize:clear`, `php artisan migrate --force`, lalu `php artisan queue:restart`.

Untuk mencoba notifikasi, tutup aplikasinya lalu kirim ke semua perangkat milik satu akun:

```bash
php artisan push:test 123 --url=/attendance
```

`--url` harus alamat di dalam aplikasi. Notifikasinya masuk antrean dulu, jadi `php artisan queue:work` harus sedang jalan.

### Integrasi AIO

AIO mengambil laporan absensi dari:

```text
GET /api/v1/integrations/aio/attendance-report
```

Kuncinya `AIO_INTEGRATION_API_KEY`. Selama mengganti kunci, isi yang lama di `AIO_INTEGRATION_PREVIOUS_API_KEY`, lalu kosongkan lagi. Di server wajib HTTPS.

## Pengenal wajah

Bagian ini hanya untuk paket lengkap.

Cek apakah sudah siap:

```bash
curl http://127.0.0.1:8001/health
```

Kalau siap, jawabannya memuat `status`, `model_loaded`, `model_version`, `liveness_ready`, `liveness_method`, `quality_ready`, dan `quality_method`.

Batas kemiripan bawaan:

- Saat absen: `0.40`.
- Saat mendaftar, lihat lurus: `0.45`.
- Saat mendaftar, menoleh: `0.55`.

Pengenal wajah cukup bisa diakses dari server itu sendiri atau jaringan privat. Jangan dibuka ke internet.

## Tugas terjadwal

Pasang cron ini supaya jadwalnya jalan:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

| Perintah | Kapan | Untuk apa |
|---|---|---|
| `attendance:sync-status` | Tiap 15 menit dan 23:55 | Memperbarui status alfa, izin, dan hadir |
| (tanpa perintah) | Tiap 15 menit | Membatalkan koreksi alfa yang catatan absennya sudah berubah |
| `notifications:send-attendance-reminders` | Tiap 5 menit | Mengirim pengingat absen |
| `attendance:prune-photos` | 02:15 | Menghapus foto absen yang sudah lama |
| `biometrics:prune-liveness-challenges` | Tiap 5 menit | Membersihkan sisa arahan gerakan wajah |
| `login-activities:prune` | Tiap jam | Menghapus catatan masuk yang lama |
| `auth:clear-resets` | 02:30 | Menghapus tautan kata sandi yang sudah tidak berlaku |

Kalau notifikasi aktif di server, worker ini harus terus jalan:

```bash
php artisan queue:work --tries=3
```

## Menjalankan tes

Buat database MySQL khusus tes dengan nama yang ada di `phpunit.xml`, lalu jalankan:

```bash
php artisan test
(cd face-service && python -m pytest tests)
composer audit --locked
```

Jangan arahkan tes ke database yang dipakai sehari-hari, karena isinya akan terhapus.

## Lisensi

[GNU General Public License v3.0-or-later](LICENSE).

## Kalau ada masalah

Laporkan bug atau saran lewat [GitHub Issues](https://github.com/tarothejungle/sistem-absensi-sekolah/issues).
