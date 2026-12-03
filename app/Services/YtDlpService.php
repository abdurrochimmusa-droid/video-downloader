<?php

namespace App\Services;

use App\Models\Download;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

class YtDlpService
{
    /**
     * Ekstensi media yang dianggap sebagai hasil unduhan.
     */
    protected const MEDIA_EXTENSIONS = [
        'mp4', 'mkv', 'webm', 'mov', 'flv', 'avi',
        'mp3', 'm4a', 'aac', 'opus', 'ogg', 'wav', 'flac',
    ];

    public function binary(): string
    {
        return (string) config('ytdlp.binary');
    }

    public function ffmpegDir(): ?string
    {
        return config('ytdlp.ffmpeg_dir') ?: null;
    }

    public function version(): ?string
    {
        try {
            $process = $this->newProcess([$this->binary(), '--version'], 30);
            $process->run();

            return $process->isSuccessful() ? trim($process->getOutput()) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Cek ketersediaan FFmpeg (untuk merge & konversi MP3).
     */
    public function hasFfmpeg(): bool
    {
        $binary = (string) config('ytdlp.ffmpeg_binary');

        if ($binary === '') {
            return false;
        }

        if (str_contains($binary, DIRECTORY_SEPARATOR)) {
            return File::exists($binary);
        }

        // Nama perintah murni (Linux/macOS): anggap tersedia bila bisa dijalankan.
        try {
            $process = $this->newProcess([$binary, '-version'], 20);
            $process->run();

            return $process->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Pastikan binary tersedia.
     */
    public function ensureInstalled(): void
    {
        $binary = $this->binary();

        if ($binary && str_contains($binary, DIRECTORY_SEPARATOR) && ! File::exists($binary)) {
            throw new RuntimeException(
                'Binary yt-dlp tidak ditemukan di: ' . $binary .
                '. Jalankan "php artisan ytdlp:install" atau letakkan yt-dlp di folder bin/.'
            );
        }
    }

    /* ---------------------------------------------------------------------
     | URL helpers
     --------------------------------------------------------------------- */

    public static function detectPlatform(?string $url): string
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'youtu') => 'youtube',
            str_contains($host, 'tiktok') => 'tiktok',
            str_contains($host, 'instagram') => 'instagram',
            default => 'unknown',
        };
    }

    /**
     * Validasi dan normalisasi URL. Mengembalikan URL yang sudah dibersihkan.
     *
     * @throws InvalidArgumentException
     */
    public function validateUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            throw new InvalidArgumentException('URL tidak boleh kosong.');
        }

        if (! preg_match('~^https?://~i', $url)) {
            if (! preg_match('~^[\w.-]+\.[a-z]{2,}~i', $url)) {
                throw new InvalidArgumentException('Format URL tidak valid.');
            }
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        if (empty($parts['host'])) {
            throw new InvalidArgumentException('URL tidak valid (host tidak ditemukan).');
        }

        $host = strtolower($parts['host']);
        $allowed = config('ytdlp.allowed_hosts', []);

        $ok = false;
        foreach ($allowed as $candidate) {
            if ($host === $candidate || str_ends_with($host, '.' . $candidate)) {
                $ok = true;
                break;
            }
        }

        if (! $ok) {
            throw new InvalidArgumentException(
                'Domain tidak didukung. Hanya YouTube, TikTok, dan Instagram yang diizinkan.'
            );
        }

        if (self::detectPlatform($url) === 'unknown') {
            throw new InvalidArgumentException('Platform tidak dikenali.');
        }

        return $url;
    }

    /* ---------------------------------------------------------------------
     | Metadata (probe)
     --------------------------------------------------------------------- */

    /**
     * Ambil metadata video tanpa mengunduh.
     */
    public function probe(string $url): array
    {
        $this->ensureInstalled();

        $process = $this->newProcess(
            array_merge($this->baseArgs(), ['-J', '--no-download', $url]),
            (int) config('ytdlp.probe_timeout', 120)
        );

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException($this->cleanError($process->getErrorOutput() ?: $process->getOutput()));
        }

        $data = json_decode($process->getOutput(), true);

        if (! is_array($data)) {
            throw new RuntimeException('Gagal membaca metadata dari sumber.');
        }

        return $this->normalize($data, $url);
    }

    /**
     * Ubah keluaran mentah yt-dlp menjadi struktur yang dipakai UI.
     */
    protected function normalize(array $data, string $url): array
    {
        $formats = is_array($data['formats'] ?? null) ? $data['formats'] : [];

        $heights = [];
        $availableFormats = [];

        foreach ($formats as $format) {
            $vcodec = $format['vcodec'] ?? 'none';
            $acodec = $format['acodec'] ?? 'none';
            $hasVideo = $vcodec && $vcodec !== 'none';
            $hasAudio = $acodec && $acodec !== 'none';

            if ($hasVideo) {
                $height = (int) ($format['height'] ?? 0);
                if ($height > 0) {
                    $heights[$height] = true;
                }
            }

            $availableFormats[] = [
                'format_id' => (string) ($format['format_id'] ?? ''),
                'ext' => $format['ext'] ?? null,
                'resolution' => $format['resolution'] ?? null,
                'height' => isset($format['height']) ? (int) $format['height'] : null,
                'fps' => $format['fps'] ?? null,
                'vcodec' => $hasVideo ? $vcodec : null,
                'acodec' => $hasAudio ? $acodec : null,
                'filesize' => $format['filesize'] ?? $format['filesize_approx'] ?? null,
                'tbr' => $format['tbr'] ?? null,
                'note' => $format['format_note'] ?? null,
                'has_video' => $hasVideo,
                'has_audio' => $hasAudio,
            ];
        }

        // Kadang hanya ada satu format gabungan tanpa daftar heights.
        $topHeight = (int) ($data['height'] ?? 0);
        if ($topHeight > 0) {
            $heights[$topHeight] = true;
        }

        // Balik sebuah resolusi "1080p" dari string resolution bila perlu.
        if (empty($heights) && ! empty($data['resolution']) && preg_match('/(\d{3,4})/', (string) $data['resolution'], $m)) {
            $heights[(int) $m[1]] = true;
        }

        $videoOptions = [];
        if (! empty($heights)) {
            krsort($heights);
            foreach (array_keys($heights) as $height) {
                $videoOptions[] = [
                    'value' => $height . 'p',
                    'height' => $height,
                    'label' => $height . 'p',
                ];
            }
        }

        $audioOptions = [
            ['value' => '320', 'label' => 'MP3 320 kbps'],
            ['value' => '192', 'label' => 'MP3 192 kbps'],
            ['value' => '128', 'label' => 'MP3 128 kbps'],
        ];

        return [
            'media_id' => (string) ($data['id'] ?? ''),
            'title' => $data['title'] ?? ($data['description'] ?? 'Tanpa judul'),
            'description' => mb_strimwidth((string) ($data['description'] ?? ''), 0, 300, '…'),
            'thumbnail' => $data['thumbnail'] ?? null,
            'duration' => isset($data['duration']) ? (int) round($data['duration']) : null,
            'uploader' => $data['uploader'] ?? $data['channel'] ?? $data['uploader_id'] ?? null,
            'platform' => self::detectPlatform($data['webpage_url'] ?? $url) ?: self::detectPlatform($url),
            'webpage_url' => $data['webpage_url'] ?? $url,
            'video_options' => $videoOptions,
            'audio_options' => $audioOptions,
            'formats' => array_slice($availableFormats, 0, 100),
        ];
    }

    /* ---------------------------------------------------------------------
     | Download
     --------------------------------------------------------------------- */

    /**
     * Unduh media ke penyimpanan lokal.
     *
     * @param  callable(array):void  $onProgress
     * @return array{path:string,name:string,size:int,log:string}
     */
    public function download(Download $download, callable $onProgress): array
    {
        $this->ensureInstalled();

        $dir = $this->downloadDir($download->id);
        File::ensureDirectoryExists($dir);
        File::cleanDirectory($dir);

        $args = $this->baseArgs();
        $args[] = '--newline';
        $args[] = '--progress';
        $args[] = '--progress-template';
        $args[] = 'download:__PROGRESS__|%(progress.downloaded_bytes)s|%(progress.total_bytes)s|%(progress.total_bytes_estimate)s|%(progress._percent_str)s|%(progress._speed_str)s|%(progress._eta_str)s';
        $args[] = '--progress-template';
        $args[] = 'postprocess:__POSTPROCESS__|%(progress.status)s';

        if ($download->kind === 'audio') {
            $bitrate = (int) filter_var((string) $download->quality, FILTER_SANITIZE_NUMBER_INT) ?: 192;

            $args[] = '-f';
            $args[] = 'ba/b';
            $args[] = '-x';
            $args[] = '--audio-format';
            $args[] = 'mp3';
            $args[] = '--audio-quality';
            $args[] = $bitrate . 'K';
        } else {
            $args[] = '--merge-output-format';
            $args[] = 'mp4';
            $args[] = '-f';
            $args[] = $this->videoSelector($download->quality, $download->format_id);
        }

        $args[] = '--retries';
        $args[] = '10';
        $args[] = '--fragment-retries';
        $args[] = '10';

        $args[] = '-o';
        $args[] = $dir . DIRECTORY_SEPARATOR . '%(title).120B [%(id)s].%(ext)s';
        $args[] = $download->url;

        $log = [];

        $process = $this->newProcess($args, (int) config('ytdlp.download_timeout', 7200));

        $process->run(function (string $type, string $buffer) use (&$log, $onProgress) {
            foreach (preg_split('/\r\n|\r|\n/', $buffer) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $log[] = $line;

                if (str_starts_with($line, '__PROGRESS__|')) {
                    $payload = $this->parseProgress($line);
                    if ($payload) {
                        $onProgress($payload);
                    }
                } elseif (str_starts_with($line, '__POSTPROCESS__')) {
                    $onProgress(['status' => Download::STATUS_PROCESSING]);
                }
            }

            if (count($log) > 800) {
                $log = array_slice($log, -800);
            }
        });

        $logText = implode("\n", $log);

        if (! $process->isSuccessful()) {
            throw new RuntimeException($this->cleanError($process->getErrorOutput() ?: $logText));
        }

        $file = $this->findMediaFile($dir);

        if (! $file) {
            throw new RuntimeException('Unduhan selesai tetapi file hasil tidak ditemukan.');
        }

        return [
            'path' => $file,
            'name' => basename($file),
            'size' => (int) @filesize($file),
            'log' => $logText,
        ];
    }

    protected function videoSelector(?string $quality, ?string $formatId): string
    {
        if ($formatId) {
            return $formatId . '+ba/' . $formatId . '/b';
        }

        if (! $quality || $quality === 'best') {
            return 'bv*+ba/b';
        }

        $height = (int) filter_var($quality, FILTER_SANITIZE_NUMBER_INT);

        if ($height > 0) {
            return "bv*[height<=$height]+ba/b[height<=$height]/b";
        }

        return 'bv*+ba/b';
    }

    protected function parseProgress(string $line): ?array
    {
        $parts = explode('|', $line);
        // __PROGRESS__ | downloaded | total | estimate | percent | speed | eta
        $downloaded = $this->toBytes($parts[1] ?? null);
        $total = $this->toBytes($parts[2] ?? null);
        $estimate = $this->toBytes($parts[3] ?? null);
        $percentRaw = $parts[4] ?? null;
        $speed = $this->nullIfNa($parts[5] ?? null);
        $eta = $this->nullIfNa($parts[6] ?? null);

        $total = $total ?: $estimate;

        $percent = null;
        if ($total > 0) {
            $percent = (int) round($downloaded / $total * 100);
        } elseif ($percentRaw) {
            $percent = (int) round((float) filter_var($percentRaw, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION));
        }

        return [
            'status' => Download::STATUS_DOWNLOADING,
            'downloaded_bytes' => $downloaded,
            'total_bytes' => $total,
            'progress' => $percent !== null ? max(0, min(100, $percent)) : null,
            'speed' => $speed,
            'eta' => $eta,
        ];
    }

    protected function toBytes(?string $value): int
    {
        if ($value === null || $value === '' || $value === 'NA' || $value === 'None') {
            return 0;
        }

        return (int) round((float) $value);
    }

    protected function nullIfNa(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        if ($value === null || $value === '' || strcasecmp($value, 'NA') === 0 || strcasecmp($value, 'None') === 0) {
            return null;
        }

        return $value;
    }

    /* ---------------------------------------------------------------------
     | Filesystem helpers
     --------------------------------------------------------------------- */

    public function downloadDir(int $id): string
    {
        return rtrim((string) config('ytdlp.storage_path'), '/\\') . DIRECTORY_SEPARATOR . $id;
    }

    public function findMediaFile(string $dir): ?string
    {
        if (! File::isDirectory($dir)) {
            return null;
        }

        $candidates = [];
        foreach (File::files($dir) as $file) {
            $ext = strtolower($file->getExtension());
            if (in_array($ext, self::MEDIA_EXTENSIONS, true)) {
                $candidates[$file->getPathname()] = $file->getSize();
            }
        }

        if (empty($candidates)) {
            return null;
        }

        arsort($candidates);

        return array_key_first($candidates);
    }

    public function deleteFiles(int $id): void
    {
        $dir = $this->downloadDir($id);
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }

    /* ---------------------------------------------------------------------
     | Process helpers
     --------------------------------------------------------------------- */

    protected function baseArgs(): array
    {
        $args = [
            $this->binary(),
            '--no-playlist',
            '--no-warnings',
            '--no-call-home',
            '--ignore-config',
            '--no-check-certificates',
            '--socket-timeout',
            '30',
        ];

        if ($dir = $this->ffmpegDir()) {
            $args[] = '--ffmpeg-location';
            $args[] = $dir;
        }

        if ($cookies = env('YTDLP_COOKIES')) {
            $args[] = '--cookies';
            $args[] = $cookies;
        }

        return $args;
    }

    protected function newProcess(array $args, int $timeout): Process
    {
        // PyInstaller (yt-dlp.exe) butuh TEMP/TMP yang writable. Saat dijalankan
        // dari web server, variabel ini bisa tidak ada / tidak bisa ditulis.
        $tmp = $this->tempDir();
        File::ensureDirectoryExists($tmp);

        $env = [
            'TEMP' => $tmp,
            'TMP' => $tmp,
            'TMPDIR' => $tmp,
        ];

        // PyInstaller/Python butuh variabel sistem (mis. SystemRoot) agar Winsock
        // bisa diinisialisasi. Saat berjalan dari web server variabel ini bisa
        // hilang dari environment anak.
        foreach ([
            'SystemRoot', 'windir', 'SystemDrive', 'COMSPEC', 'PATHEXT',
            'PATH', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'HOME',
            'NUMBER_OF_PROCESSORS', 'PROCESSOR_ARCHITECTURE', 'TEMP', 'TMP',
        ] as $key) {
            if (array_key_exists($key, $env) && $env[$key] !== null) {
                continue;
            }
            $value = getenv($key);
            if ($value !== false && $value !== '') {
                $env[$key] = $value;
            }
        }

        $process = new Process($args, $tmp, $env, null, $timeout);
        $process->setIdleTimeout($timeout);

        return $process;
    }

    protected function tempDir(): string
    {
        return storage_path('app/ytdlp-tmp');
    }

    protected function cleanError(string $output): string
    {
        // Buang kode warna ANSI.
        $output = preg_replace('/\x1b\[[0-9;]*m/', '', $output) ?? $output;

        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $output))));

        if (empty($lines)) {
            return 'Terjadi kesalahan saat memproses unduhan.';
        }

        // Ambil pesan ERROR utama bila ada.
        foreach ($lines as $line) {
            if (str_starts_with($line, 'ERROR:')) {
                return trim(substr($line, 6));
            }
        }

        return $lines[count($lines) - 1];
    }
}
