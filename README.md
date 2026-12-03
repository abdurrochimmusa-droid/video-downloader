# YTDownloader

Aplikasi web berbabasis **Laravel 12** untuk mengunduh video dari **YouTube, TikTok, dan Instagram**, serta **mengonversi ke MP3**, dengan **banyak pilihan kualitas** (hingga 4K / 2160p) dan bitrate MP3 (128 / 192 / 320 kbps).

Mesin unduh memakai **yt-dlp** dan **FFmpeg** yang dibundel di folder `bin/`. Unduhan diproses lewat **queue** sehingga UI bisa menampilkan progres secara real-time dan tidak timeout untuk file besar.

## Fitur

- 🔎 Ambil metadata otomatis: judul, thumbnail, durasi, channel/uploader.
- 🎬 Unduh video dengan pilihan kualitas dinamis sesuai yang tersedia (144p, 240p, ..., 2160p) atau "Terbaik (otomatis)".
- 🎧 Konversi ke MP3 dengan pilihan bitrate 128 / 192 / 320 kbps.
- 📊 Progres unduhan real-time (persen, kecepatan, sisa waktu).
- 🗂️ Halaman riwayat unduhan dengan filter status, tombol simpan, dan hapus.
- ⚙️ Pemrosesan background via queue + monitoring status.
- 🌐 API internal (JSON) yang dipakai front-end.
- 🔒 **Isolasi per IP**: setiap pengunjung hanya bisa melihat, mengunduh, dan menghapus berkas miliknya sendiri.

## Kebutuhan

- PHP **8.2+** (ekstensi: `sqlite3`, `pdo_sqlite`, `zip`, `curl`, `mbstring`, `openssl`)
- Composer 2
- Node/npm **tidak wajib** (styling memakai CSS kustom, tanpa build step)
- Koneksi internet (untuk mengunduh binary dan konten)

Binary `yt-dlp.exe` + `ffmpeg.exe` + `ffprobe.exe` sudah tersedia di folder `bin/`. Jika folder `bin/` kosong, jalankan `php artisan ytdlp:install --ffmpeg`.

## Instalasi

Cara cepat (Windows):

```bat
install.bat
```

Atau manual:

```bash
composer install
copy .env.example .env      # lalu: cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan ytdlp:install --ffmpeg   # unduh yt-dlp + ffmpeg ke bin/
```

## Menjalankan

Aplikasi butuh **dua proses** berjalan bersamaan:

1. **Web server**
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
2. **Queue worker** (di terminal terpisah) — wajib, karena unduhan diproses di background
   ```bash
   php artisan queue:work --tries=1 --timeout=7500
   ```

Di Windows cukup jalankan `run.bat` (otomatis membuka dua jendela).

Lalu buka `http://127.0.0.1:8000`, tempel link, pilih kualitas, dan unduh.

> Tanpa queue worker, status unduhan akan tetap "Menunggu" (queued).

## Konfigurasi

Semua pengaturan ada di `config/ytdlp.php` dan bisa diubah lewat `.env`:

| Variabel | Default | Keterangan |
|---|---|---|
| `YTDLP_PATH` | `bin/yt-dlp.exe` | Lokasi binary yt-dlp |
| `FFMPEG_DIR` | `bin` | Folder ffmpeg (diberikan lewat `--ffmpeg-location`) |
| `FFMPEG_PATH` | `bin/ffmpeg.exe` | Lokasi binary ffmpeg |
| `YTDLP_PROBE_TIMEOUT` | `120` | Timeout (detik) saat mengambil metadata |
| `YTDLP_DOWNLOAD_TIMEOUT` | `7200` | Timeout (detik) saat mengunduh |
| `YTDLP_COOKIES` | *(kosong)* | Path file `cookies.txt` (lihat di bawah) |
| `QUEUE_CONNECTION` | `database` | Driver queue |

### Cookies (penting untuk Instagram / TikTok tertentu)

Sebagian konten Instagram/TikTok memerlukan login. Ekspor cookies dari browser (ekstensi "Get cookies.txt") ke file `cookies.txt`, lalu set:

```
YTDLP_COOKIES=D:\path\ke\cookies.txt
```

Jalankan `php artisan config:clear` setelah mengubah `.env`.

### Isolasi per IP

Setiap unduhan menyimpan IP pembuatnya (`downloads.ip_address`). Semua query daftar, statistik,
dan feed difilter per IP, sedangkan route `status`, `file`, dan `destroy` menolak (404) bila IP
pemanggil berbeda. Unduhan lama yang tidak memiliki IP tidak akan tampil ke siapa pun.

Jika aplikasi berjalan di belakang reverse proxy / Cloudflare, atur *trusted proxies* pada
middleware `TrustProxies` (lihat `bootstrap/app.php`) agar `$request->ip()` membaca IP asli
pengunjung. Tanpa itu, semua pengunjung akan dianggap berasal dari IP proxy yang sama.

## Struktur Penting

```
app/
  Services/YtDlpService.php        # pembungkus perintah yt-dlp (probe + download)
  Jobs/ProcessDownload.php         # job queue yang menjalankan unduhan
  Http/Controllers/DownloadController.php
  Http/Controllers/HomeController.php
  Console/Commands/InstallYtDlp.php
config/ytdlp.php                   # konfigurasi binary & batas waktu
database/migrations/*_create_downloads_table.php
resources/views/                   # home, downloads, layout
public/css/app.css  public/js/app.js
bin/                               # yt-dlp, ffmpeg, ffprobe
storage/app/downloads/             # hasil unduhan (per id)
```

## Desain & Aset

Antarmuka memakai gaya editorial/utilitarian: latar kertas dengan grid halus, tipografi tinta gelap,
satu aksen oranye, tanpa gradien, glassmorphism, maupun emoji. Ikon memakai **Font Awesome 6 Free**
yang disimpan **lokal** di `public/vendor/fontawesome/` (tidak memanggil CDN). Font
Inter / Space Grotesk / JetBrains Mono dimuat dari Google Fonts dengan fallback ke font sistem.

Atribusi Font Awesome Free: ikon berlisensi CC BY 4.0, font SIL OFL 1.1, kode MIT
(<https://fontawesome.com/license/free>).

## API Internal
| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/api/info` | Ambil metadata + daftar kualitas dari `url` |
| POST | `/api/downloads` | Buat unduhan (`url`, `kind`=video/audio, `quality`) |
| GET | `/api/downloads/feed` | Daftar unduhan terbaru |
| GET | `/api/downloads/{id}/status` | Status & progres |
| GET | `/downloads/{id}/file` | Streaming / simpan file hasil |

Contoh:

```bash
curl -X POST http://127.0.0.1:8000/api/info \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d "{\"url\":\"https://youtu.be/dQw4w9WgXcQ\"}"
```

> Endpoint non-GET memerlukan CSRF token (dipakai otomatis oleh front-end).

## Troubleshooting

- **`Could not create temporary directory` / `WinError 10106`** — terjadi saat binary dijalankan dari web server tanpa variabel environment. Sudah ditangani di `YtDlpService::newProcess()` (menyuntikkan `TEMP`/`TMP`/`SystemRoot`). Pastikan `storage/app/ytdlp-tmp` dapat ditulis.
- **Status terus "Menunggu"** — queue worker belum berjalan. Jalankan `php artisan queue:work`.
- **`ffmpeg not found`** — pastikan `bin/ffmpeg.exe` ada, atau jalankan `php artisan ytdlp:install --ffmpeg`.
- **yt-dlp versi lama / gagal ambil data** — perbarui dengan `php artisan ytdlp:install --force`.
- **Video YouTube gagal** — yt-dlp cukup sering mengikuti perubahan YouTube; perbarui binary secara berkala.

## Catatan Hukum

Aplikasi ini disediakan untuk penggunaan pribadi (mis. mengunduh konten milik sendiri atau konten berlisensi bebas). Hormati hak cipta dan Ketentuan Layanan masing-masing platform. Pengguna bertanggung jawab penuh atas penggunaan.
