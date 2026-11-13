# Power Gym API

Power Gym API adalah backend REST API untuk **Power Gym Calisthenic Management System**. Backend dibuat dengan Laravel dan MariaDB. Aplikasi desktop Flutter berada di repository terpisah dan mengakses backend melalui HTTP.

Repository ini hanya backend, bukan frontend dan tidak menyediakan antarmuka pengguna sistem. Route `/` hanya menampilkan halaman welcome bawaan Laravel.

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Teknologi](#teknologi)
- [Arsitektur](#arsitektur)
- [Persyaratan Sistem](#persyaratan-sistem)
- [Quick Start](#quick-start)
- [Instalasi Linux](#instalasi-linux)
- [Instalasi Windows](#instalasi-windows)
- [Instalasi macOS](#instalasi-macos)
- [Konfigurasi Environment](#konfigurasi-environment)
- [Konfigurasi Database](#konfigurasi-database)
- [Penyimpanan Dokumen](#penyimpanan-dokumen)
- [Menjalankan API](#menjalankan-api)
- [Integrasi Desktop](#integrasi-dengan-flutter-desktop)
- [Struktur Project](#struktur-project)
- [Deployment Production](#deployment-production)
- [Troubleshooting](#troubleshooting)
- [Catatan Keamanan](#catatan-keamanan)
- [Lisensi](#lisensi)

## Fitur Utama

- Autentikasi API dengan Laravel Sanctum dan pembatasan akses berbasis role Owner, Admin, dan Kasir.
- Pengelolaan pengguna, anggota, paket membership, pembayaran, kunjungan, dan check-in RFID.
- Pengelolaan produk, kategori, supplier, stok awal, permintaan dan pembelian stok.
- Dashboard, laporan, dan ekspor PDF/XLSX.
- Penyimpanan bukti pembayaran dan dokumen pembelian secara privat.

Health check tersedia di `GET /api/v1/health`. Daftar route dan middleware aktual ada di [`routes/api.php`](routes/api.php).

## Teknologi

| Komponen | Implementasi |
|---|---|
| Backend | Laravel `^13.17`, PHP `^8.3` |
| Database | MariaDB melalui driver PDO MySQL Laravel (`mysql`/`mariadb`) |
| Autentikasi API | Laravel Sanctum `^4.3` |
| Dokumen/laporan | Dompdf dan Laravel Excel |
| Frontend desktop | Flutter Desktop, repository terpisah |

Versi minimum PHP dan constraint Laravel dibaca dari `composer.json`; versi paket tepat mengikuti `composer.lock`. PHP harus 64-bit.

## Arsitektur

```text
Power Gym Desktop (Flutter; repository terpisah)
                 │ HTTP + JSON / Sanctum token
                 ▼
Power Gym API (Laravel; prefix /api/v1)
           │                  │
           ▼                  ▼
        MariaDB       Direktori dokumen privat
```

## Persyaratan Sistem

- PHP 8.3 atau lebih baru, build 64-bit.
- Composer 2 dan Git.
- MariaDB Server; PHP PDO MySQL (`pdo_mysql`) diperlukan untuk koneksi database.
- Extension inti Laravel: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `session`, `tokenizer`, dan `xml`.
- PHP `zip` untuk ekspor XLSX. `gd` diperlukan bila PDF yang dibuat menyertakan gambar.
- Izin baca/tulis untuk direktori penyimpanan dokumen.

Daftar extension inti mengikuti kebutuhan Laravel 13 dan dependency project. Setelah dependency terpasang, verifikasi platform dengan `composer check-platform-reqs`. Nama paket OS untuk extension dapat berbeda menurut versi distro.

## Quick Start

Siapkan MariaDB dan database terlebih dahulu (lihat [Konfigurasi Database](#konfigurasi-database)). `https://github.com/alhilalakbar/powergym-api.git` berarti URL repository yang diberikan pemilik project.

### Linux / macOS

```bash
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
cd powergym-api
composer install
cp .env.example .env
```

Edit `.env`: isi kredensial database serta lima lokasi dokumen. Lalu:

```bash
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

### Windows CMD

```bat
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
cd powergym-api
composer install
copy .env.example .env
```

Edit `.env`, lalu jalankan:

```bat
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

### Windows PowerShell

```powershell
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
Set-Location powergym-api
composer install
Copy-Item .env.example .env
```

Edit `.env`, lalu jalankan command Artisan yang sama seperti contoh CMD. Tinjau bagian seeder sebelum menjalankan `db:seed`.

## Instalasi Linux

Panduan APT di bawah ditujukan untuk Ubuntu, Debian, dan Linux Mint. Pastikan paket yang tersedia memberikan PHP 8.3 atau lebih baru.

### Ubuntu, Debian, dan Linux Mint

1. Pasang Git, PHP CLI, extension, Composer, dan MariaDB:

```bash
sudo apt update
sudo apt install -y git composer mariadb-server \
  php-cli php-mysql php-curl php-xml php-mbstring php-zip php-gd php-intl
```

Nama paket dan versi PHP bergantung pada rilis distro. Jika PHP bawaan lebih lama dari 8.3, gunakan sumber paket PHP yang didukung untuk distro tersebut. Periksa:

```bash
php -v
php -m
composer --version
git --version
```

2. Aktifkan service database:

```bash
sudo systemctl enable --now mariadb
sudo systemctl status mariadb
```

3. Buat database dan user khusus aplikasi. Jalankan `sudo mariadb`, lalu masukkan SQL berikut dengan password yang Anda pilih:

```sql
CREATE DATABASE power_gym CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'powergym_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON power_gym.* TO 'powergym_app'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

4. Clone project dan instal dependency:

```bash
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
cd powergym-api
composer install
cp .env.example .env
```

5. Atur `.env` seperti pada [Konfigurasi Environment](#konfigurasi-environment), buat folder dokumen, kemudian jalankan migration dan seeder:

```bash
mkdir -p "$HOME/dokumen_powergym"
php artisan key:generate
php artisan migrate
php artisan db:seed
```

6. Jalankan API dengan `php artisan serve`.

### Fedora

Nama paket mengikuti versi Fedora. Pasang paket setara dan pastikan PHP minimal 8.3:

```bash
sudo dnf install -y git composer mariadb-server php-cli php-mysqlnd \
  php-curl php-xml php-mbstring php-zip php-gd php-intl
sudo systemctl enable --now mariadb
sudo systemctl status mariadb
php -v
```

Lanjutkan pembuatan database dan langkah project seperti Ubuntu/Debian. Jika PHP Fedora belum 8.3, pilih sumber PHP yang kompatibel dan periksa extension dengan `php -m`.

## Instalasi Windows

Langkah ini berlaku untuk Windows 10 dan Windows 11 tanpa mewajibkan XAMPP atau Laragon.

1. Pasang [Git for Windows](https://git-scm.com/download/win).
2. Unduh PHP 8.3+ 64-bit dari [PHP for Windows](https://windows.php.net/download/) dan ekstrak, misalnya ke `C:\php`.
3. Tambahkan `C:\php` ke **Path** di Windows Environment Variables. Buka terminal baru dan periksa:

```powershell
php -v
where.exe php
```

4. Salin `php.ini-development` menjadi `php.ini`. Atur `extension_dir` sesuai lokasi folder extension:

```ini
extension_dir = "C:\php\ext"
```

Aktifkan extension yang disediakan build PHP dan diperlukan project, termasuk `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `gd`, `intl`, serta XML/DOM. Untuk mengaktifkan, hilangkan `;` di depan baris extension pada `php.ini`. Periksa file konfigurasi dengan `php --ini`, lalu extension aktif dengan `php -m`.

5. Instal Composer melalui [installer resmi Composer untuk Windows](https://getcomposer.org/download/). Pilih executable PHP yang sama. Buka terminal baru dan jalankan `composer --version`.
6. Unduh [MariaDB Server untuk Windows](https://mariadb.org/download/), catat port dan password administrator saat instalasi, lalu pastikan service MariaDB berjalan melalui Services Windows atau wizard MariaDB. Port template adalah `3306`.
7. Buka MariaDB Client sebagai administrator dan buat database serta user aplikasi:

```sql
CREATE DATABASE power_gym CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'powergym_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON power_gym.* TO 'powergym_app'@'localhost';
FLUSH PRIVILEGES;
```

8. Clone dan instal dependency dari PowerShell:

```powershell
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
Set-Location powergym-api
composer install
Copy-Item .env.example .env
```

Untuk CMD, gunakan `copy .env.example .env` sebagai pengganti `Copy-Item`.

9. Buat folder `D:\PowerGym\Documents`, lalu berikan akun Windows yang menjalankan PHP izin **Modify** (baca/tulis/ubah/hapus) pada folder tersebut. Atur path dengan garis miring di `.env` seperti contoh pada bagian [Penyimpanan Dokumen](#penyimpanan-dokumen). Isi juga variabel database.
10. Jalankan dari root project:

```powershell
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

## Instalasi macOS

1. Pasang [Homebrew](https://brew.sh/) bila belum ada. Instal Git, PHP, Composer, dan MariaDB:

```bash
brew install git php composer mariadb
php -v
php -m
composer --version
```

Pastikan PHP yang aktif 8.3 atau lebih baru.

2. Jalankan MariaDB sebagai service:

```bash
brew services start mariadb
brew services list
```

3. Buat database dan user aplikasi:

```bash
mariadb -u root
```

Masukkan SQL (ganti password contoh):

```sql
CREATE DATABASE power_gym CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'powergym_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON power_gym.* TO 'powergym_app'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

4. Clone project dan instal dependency:

```bash
git clone https://github.com/alhilalakbar/powergym-api.git powergym-api
cd powergym-api
composer install
cp .env.example .env
mkdir -p "$HOME/dokumen_powergym"
```

5. Atur `.env` menggunakan path absolut macOS (contoh `/Users/nama_pengguna/dokumen_powergym`), kredensial database, serta setting lain. Lalu jalankan:

```bash
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

## Konfigurasi Environment

Salin `.env.example` ke `.env` dan ubah nilainya untuk komputer Anda. Jangan membagikan `.env` yang berisi rahasia.

### Aplikasi

| Variabel | Fungsi | Nilai template |
|---|---|---|
| `APP_NAME` | Nama aplikasi. | `Laravel` |
| `APP_ENV` | Lingkungan aplikasi. | `local` |
| `APP_KEY` | Kunci enkripsi; dibuat oleh Artisan. | Kosong sebelum dibuat |
| `APP_DEBUG` | Detail error. Aktifkan hanya lokal. | `true` |
| `APP_URL` | URL dasar backend. | `http://localhost:8000` |

### Database

| Variabel | Fungsi | Nilai template |
|---|---|---|
| `DB_CONNECTION` | Driver Laravel (`mysql` atau `mariadb`). | `mysql` |
| `DB_HOST` | Host MariaDB. | `127.0.0.1` |
| `DB_PORT` | Port MariaDB. | `3306` |
| `DB_DATABASE` | Nama database. | `power_gym` |
| `DB_USERNAME` | User aplikasi database. | Kosong |
| `DB_PASSWORD` | Password user database. | Kosong |
| `DB_CHARSET` | Charset koneksi. | `utf8mb4` |
| `DB_COLLATION` | Collation koneksi. | `utf8mb4_unicode_ci` |
| `DB_ENGINE` | Engine tabel. | `InnoDB` |

### Seeder

`.env.example` mendeklarasikan `SEED_OWNER_PASSWORD`, `SEED_ADMIN_PASSWORD`, dan `SEED_KASIR_PASSWORD` untuk development. Namun `UserSeeder` aktual **tidak membaca** variabel tersebut; password pengguna seed ditetapkan di kode. Mengubah nilai variabel sekarang tidak mengubah password seed. Seeder juga berisi contoh pengguna dan anggota. Jangan menyebarkan kredensial atau data seed, jangan menganggapnya akun universal, dan jangan menjalankan seeder pada production tanpa meninjau implementasinya.

### Laravel Sanctum

| Variabel | Fungsi |
|---|---|
| `SANCTUM_STATEFUL_DOMAINS` | Domain stateful untuk autentikasi berbasis cookie. Template mencakup host loopback untuk development. Tambahkan host lokal yang sesuai bila menggunakan cookie. |
| `SANCTUM_TOKEN_PREFIX` | Prefix token opsional; kosong berarti tanpa prefix tambahan. |

### Variabel Lain di `.env.example`

Template juga berisi setting Laravel untuk locale, log, session, cache, queue, mail, Redis, filesystem, serta AWS/S3. Backend memakai konfigurasi session/cache/queue database dalam template. Ubah hanya bila Anda memang mengonfigurasi layanan tersebut.

## Konfigurasi Database

Template memakai koneksi `mysql`, yang dapat berkomunikasi dengan MariaDB menggunakan PDO MySQL. Untuk development lokal, isi host, port, nama database, user dan password sesuai database yang dibuat. Hindari memakai `root` untuk koneksi aplikasi.

Periksa status migration:

```bash
php artisan migrate:status
```

Jalankan migration dan seeder default:

```bash
php artisan migrate
php artisan db:seed
```

Migration membentuk tabel role/pengguna, anggota, membership/pembayaran, produk/kategori/supplier, pembelian/penerimaan stok, penjualan, RFID/check-in, kunjungan, counter kode, token Sanctum, ekspor laporan, idempotency key, dan flag perubahan password.

`DatabaseSeeder` memanggil seeder role, pengguna, kategori, supplier, produk, anggota, dan paket membership. Seeder fixture membership/pembelian tersedia terpisah dan tidak dipanggil oleh seeder utama. Seeder utama bukan hanya master data; ia menambahkan contoh pengguna dan anggota. Beberapa nilai seed dapat berbenturan dengan isi database. Periksa seluruh `database/seeders/` sebelum digunakan.

Jika migration gagal, simpan pesan error, pastikan service/database/user benar, cek `php artisan migrate:status`, dan periksa migration yang gagal serta skema sebelum mencoba lagi. Ambil backup sebelum tindakan pemulihan. Jangan sembarangan menjalankan `php artisan migrate:fresh` atau `php artisan db:wipe`: perintah tersebut dapat menghapus tabel dan data.

## Penyimpanan Dokumen

`config/filesystems.php` mendefinisikan disk privat lokal untuk dokumen pembelian dan bukti pembayaran. Direktori harus ada serta pengguna yang menjalankan PHP harus dapat membaca dan menulis (dan menghapus bila proses aplikasi memerlukannya). Jangan mengekspos folder ini sebagai direktori publik.

| Variabel | Kegunaan dan perilaku konfigurasi |
|---|---|
| `POWERGYM_DOCUMENT_ROOT` | Root dokumen umum; menjadi fallback untuk tiga jenis bukti pembayaran di bawah. |
| `PURCHASE_DOCUMENT_ROOT` | Root dokumen pembelian. Implementasi saat ini tidak memberi fallback ke root umum, jadi isi secara khusus. |
| `MEMBERSHIP_PAYMENT_PROOF_ROOT` | Root bukti membership; jika kosong, fallback ke `POWERGYM_DOCUMENT_ROOT`. |
| `SALES_PAYMENT_PROOF_ROOT` | Root bukti penjualan; jika kosong, fallback ke `POWERGYM_DOCUMENT_ROOT`. |
| `VISIT_PAYMENT_PROOF_ROOT` | Root bukti kunjungan; jika kosong, fallback ke `POWERGYM_DOCUMENT_ROOT`. |

Kelima variabel boleh diarahkan ke satu direktori yang sama apabila sesuai dengan kebijakan penyimpanan dan implementasi aplikasi. Contoh development Linux:

```env
POWERGYM_DOCUMENT_ROOT=~/dokumen_powergym
PURCHASE_DOCUMENT_ROOT=~/dokumen_powergym
MEMBERSHIP_PAYMENT_PROOF_ROOT=~/dokumen_powergym
SALES_PAYMENT_PROOF_ROOT=~/dokumen_powergym
VISIT_PAYMENT_PROOF_ROOT=~/dokumen_powergym
```

Jika `~` tidak dikembangkan menjadi direktori home oleh proses yang menjalankan PHP, pakai path absolut seperti `/home/nama_pengguna/dokumen_powergym`. Contoh Windows:

```env
POWERGYM_DOCUMENT_ROOT=D:/PowerGym/Documents
PURCHASE_DOCUMENT_ROOT=D:/PowerGym/Documents
MEMBERSHIP_PAYMENT_PROOF_ROOT=D:/PowerGym/Documents
SALES_PAYMENT_PROOF_ROOT=D:/PowerGym/Documents
VISIT_PAYMENT_PROOF_ROOT=D:/PowerGym/Documents
```

Semua nilai tersebut kosong pada `.env.example`; contoh ini bukan nilai default repository dan tidak menggunakan path pribadi developer.

## Menjalankan API

Dari root project:

```bash
php artisan serve
```

Server development default tersedia di `http://127.0.0.1:8000`. Prefix API `/api/v1`, jadi health check berada di `http://127.0.0.1:8000/api/v1/health`.

`localhost` adalah nama host loopback; `127.0.0.1` adalah alamat IPv4 loopback. Keduanya menunjuk ke komputer yang menjalankan klien. Untuk akses dari komputer lain, gunakan IP LAN komputer server (contoh `192.168.1.20`) setelah server menerima koneksi jaringan.

Jalankan untuk jaringan lokal tepercaya dengan:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Klien membuka `http://<IP-KOMPUTER-SERVER>:8000/api/v1`. `0.0.0.0` hanya alamat bind server, bukan alamat URL klien. Atur firewall agar port hanya terbuka di jaringan yang dibutuhkan; jangan mengekspos development server ke internet.

## Integrasi dengan Flutter Desktop

Power Gym Desktop dan Power Gym API adalah dua repository berbeda. `API_BASE_URL` dikonfigurasi pada aplikasi Flutter Desktop; nilai contoh lokal:

```text
http://127.0.0.1:8000/api/v1
```

Jika Desktop berjalan di komputer lain, gunakan `http://<IP-KOMPUTER-SERVER>:8000/api/v1`, jalankan API dengan bind `0.0.0.0`, dan pastikan jaringan serta firewall mengizinkan koneksi. `127.0.0.1` pada Desktop menunjuk ke komputer Desktop itu sendiri, bukan server API. Panduan build Flutter ada di README repository Desktop.

## Struktur Project

| Lokasi | Isi |
|---|---|
| `app/Http/Controllers/Api/V1/` | Controller API versi 1. |
| `app/Http/Middleware/` | Middleware role dan perubahan password. |
| `app/Models/` | Model Eloquent. |
| `app/Services/` | Logika bisnis aplikasi. |
| `app/Http/Resources/` | Format resource/respons API. |
| `database/migrations/` | Definisi skema database. |
| `database/seeders/` | Data awal dan fixture development. |
| `routes/api.php` | Route API dengan prefix versi `v1`. |
| `routes/console.php` | Pendaftaran command console. |
| `config/` | Konfigurasi Laravel, database, Sanctum, filesystem, dan lainnya. |
| `storage/` | Log dan file internal Laravel. |
| `bootstrap/` | Bootstrap aplikasi Laravel. |

## Deployment Production

Panduan berikut merupakan rekomendasi; repository ini tidak menyatakan bahwa deployment production tertentu telah diterapkan atau diuji.

1. Siapkan server Linux terkelola, domain/DNS, firewall, backup, pemantauan, dan prosedur pembaruan keamanan.
2. Pasang PHP 8.3+, seluruh extension yang dibutuhkan, Composer, MariaDB, Apache atau Nginx, dan PHP-FPM. Verifikasi PHP CLI/FPM dan `composer check-platform-reqs`.
3. Deploy source melalui proses rilis terkontrol dan instal dependency production:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
```

4. Buat user MariaDB khusus aplikasi dengan hak minimum pada database aplikasi. Batasi akses jaringan, gunakan password kuat, TLS bila koneksi lintas host, dan backup terenkripsi yang pemulihannya diuji.
5. Siapkan `.env` production secara aman: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda`, secret database, dan direktori dokumen privat. Jangan commit `.env`/`APP_KEY`. Pakai HTTPS untuk semua koneksi klien.
6. Atur Apache/Nginx agar document root mengarah ke folder `public/`, bukan root repository. Gunakan PHP-FPM, TLS, log, pembatasan upload dan timeout yang sesuai. Jangan sajikan dokumen privat sebagai file publik.
7. Berikan user PHP-FPM izin tulis terbatas pada `storage/`, `bootstrap/cache/`, dan direktori dokumen yang diperlukan. Hindari permission `777`.
8. Rencanakan backup dan migration sebelum rilis. Jalankan migration terencana dengan:

```bash
php artisan migrate --force
```

Jalankan seeder hanya setelah meninjau isinya; `DatabaseSeeder` membuat contoh pengguna dan anggota dan bukan prosedur provisioning akun production yang terverifikasi.

9. Lindungi endpoint dengan Sanctum, kontrol role, HTTPS, validasi input, pembatasan request yang sesuai, rotasi/pencabutan token, audit log, backup, dan pembatasan jaringan. Jangan menaruh token di log.
10. `php artisan serve` adalah server development, bukan server production. Gunakan Apache/Nginx dengan PHP-FPM atau arsitektur production yang dikelola.

Dokumentasi: [Laravel deployment](https://laravel.com/docs/13.x/deployment), [Laravel configuration](https://laravel.com/docs/13.x/configuration), [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum), [MariaDB](https://mariadb.com/kb/en/documentation/), [Composer](https://getcomposer.org/doc/).

## Troubleshooting

| Pesan/gejala | Penyebab umum | Solusi |
|---|---|---|
| `php: command not found` / `'php' is not recognized` | PHP belum terpasang atau tidak ada di `PATH`. | Pasang PHP CLI; tambahkan folder PHP ke Path Windows dan buka terminal baru. Cek `php -v`, `where.exe php` (Windows), atau `which php`. |
| `composer: command not found` / `'composer' is not recognized` | Composer belum terpasang atau Path belum dimuat ulang. | Instal Composer resmi, buka terminal baru, lalu cek `composer --version`. |
| `Your Composer dependencies require a PHP version >= 8.3` | CLI menggunakan PHP lama atau binary berbeda. | Pasang PHP 8.3+ dan pastikan lokasi PHP aktif benar (`php -v`, `where php`/`which php`). |
| `requires ext-pdo_mysql` atau `requires ext-zip` | Extension tidak terpasang/aktif. | Pasang/aktifkan `pdo_mysql` atau `zip`, periksa `php --ini` dan `php -m`, lalu jalankan `composer check-platform-reqs`. |
| `Composer install failed` / `requirements could not be resolved` | PHP/extension tidak cocok, jaringan, atau registry dependency bermasalah. | Periksa `php -v`, `composer diagnose`, dan `composer check-platform-reqs`; perbaiki masalah yang disebut. Jangan hapus `composer.lock` sebagai jalan pintas. |
| `SQLSTATE[HY000] [2002] Connection refused` | MariaDB berhenti atau host/port tidak tepat. | Pastikan service berjalan (`systemctl`, `brew services`, atau Windows Services) dan cocokkan `DB_HOST`/`DB_PORT`. |
| `SQLSTATE[HY000] [1045] Access denied for user` | Username/password, host grant, atau hak akses tidak tepat. | Cocokkan `.env`, user MariaDB dan grant pada database. Hindari root untuk aplikasi. |
| `No application encryption key has been specified` | `APP_KEY` kosong. | Jalankan `php artisan key:generate`; bila config cache lama, jalankan `php artisan config:clear`. |
| Migration gagal dengan SQL error | DB tidak tersedia, migration/skema konflik, atau hak akses kurang. | Simpan pesan error, cek koneksi dan `php artisan migrate:status`, periksa migration yang gagal, backup sebelum pemulihan. Jangan pakai `migrate:fresh`/`db:wipe` untuk memperbaikinya. |
| `Permission denied` saat menulis log/cache | User proses PHP tidak memiliki izin. | Beri hak tulis terbatas pada `storage/` dan `bootstrap/cache/`, serta dokumen jika perlu. Hindari `chmod 777`. |
| Upload: `Unable to write file` | Folder dokumen tidak ada, path salah, atau izin kurang. | Periksa lima variabel `*_ROOT`, buat folder, beri user PHP izin baca/tulis. `PURCHASE_DOCUMENT_ROOT` wajib diisi tersendiri pada implementasi sekarang. |
| API tidak bisa diakses dari komputer lain | Server hanya bind ke loopback, IP salah, firewall memblokir, atau jaringan terpisah. | Jalankan server dengan `--host=0.0.0.0`, gunakan IP LAN server, dan izinkan port hanya dari jaringan tepercaya. |
| `Address already in use` / gagal bind port 8000 | Port 8000 sedang dipakai. | Hentikan proses yang menggunakannya atau jalankan `php artisan serve --port=8001`; sesuaikan URL klien. |
| `.env` seolah tidak terbaca | File salah lokasi, format keliru, atau config cache lama. | Pastikan `.env` berada di root backend, gunakan `NAMA=nilai` tanpa spasi di sekitar `=`, lalu jalankan `php artisan config:clear`. |

## Catatan Keamanan

- Jangan commit atau membagikan `.env`, password, `APP_KEY`, maupun token. Gunakan `.env.example` sebagai template.
- `SEED_*` belum digunakan oleh `UserSeeder`; jangan mengira mengganti variabel itu memperbarui password akun seed.
- Jangan memakai akun/data seed untuk production. Tinjau seeder dan rencanakan provisioning akun secara aman.
- Gunakan user database khusus, `APP_DEBUG=false`, HTTPS, token Sanctum yang dapat dicabut, dan backup terenkripsi.
- Simpan dokumen privat dengan permission terbatas; jangan sajikan folder dokumen langsung dari web server.
- `migrate:fresh` dan `db:wipe` dapat menghapus data.

## Lisensi

`composer.json` mencantumkan lisensi `MIT`. Periksa kembali kewajiban lisensi project dan dependency sebelum redistribusi.