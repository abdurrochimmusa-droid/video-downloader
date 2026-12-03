<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ZipArchive;

class InstallYtDlp extends Command
{
    protected $signature = 'ytdlp:install
                            {--ffmpeg : Sekaligus unduh FFmpeg (untuk merge & konversi MP3)}
                            {--force : Timpa binary yang sudah ada}';

    protected $description = 'Unduh binary yt-dlp (dan opsional FFmpeg) ke folder bin/';

    public function handle(): int
    {
        $bin = base_path('bin');
        File::ensureDirectoryExists($bin);

        $isWindows = PHP_OS_FAMILY === 'Windows';

        if (! $this->installYtDlp($bin, $isWindows)) {
            return self::FAILURE;
        }

        if ($this->option('ffmpeg')) {
            $this->installFfmpeg($bin, $isWindows);
        }

        $version = trim((string) (new \App\Services\YtDlpService())->version());
        $this->newLine();
        $this->info('Selesai. Versi yt-dlp terdeteksi: ' . ($version ?: 'tidak diketahui'));

        return self::SUCCESS;
    }

    protected function installYtDlp(string $bin, bool $isWindows): bool
    {
        $target = $bin . DIRECTORY_SEPARATOR . ($isWindows ? 'yt-dlp.exe' : 'yt-dlp');

        if (File::exists($target) && ! $this->option('force')) {
            $this->line('yt-dlp sudah ada, dilewati. Gunakan --force untuk menimpa.');

            return true;
        }

        $url = $isWindows
            ? 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp.exe'
            : 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp';

        $this->info('Mengunduh yt-dlp…');

        try {
            $this->download($url, $target);

            if (! $isWindows) {
                @chmod($target, 0755);
            }
        } catch (\Throwable $e) {
            $this->error('Gagal mengunduh yt-dlp: ' . $e->getMessage());

            return false;
        }

        $this->info('yt-dlp tersimpan di ' . $target);

        return true;
    }

    protected function installFfmpeg(string $bin, bool $isWindows): void
    {
        if (! $isWindows) {
            $this->warn('Untuk Linux/macOS, pasang FFmpeg lewat package manager (apt install ffmpeg / brew install ffmpeg).');

            return;
        }

        $ffmpeg = $bin . DIRECTORY_SEPARATOR . 'ffmpeg.exe';
        if (File::exists($ffmpeg) && ! $this->option('force')) {
            $this->line('FFmpeg sudah ada, dilewati.');

            return;
        }

        $zip = storage_path('app/ffmpeg.zip');
        $url = 'https://github.com/yt-dlp/FFmpeg-Builds/releases/download/latest/ffmpeg-master-latest-win64-gpl.zip';

        $this->info('Mengunduh FFmpeg (file besar ± 200 MB)…');

        try {
            $this->download($url, $zip);

            $extractDir = storage_path('app/ffmpeg-tmp');
            File::ensureDirectoryExists($extractDir);

            $archive = new ZipArchive();
            if ($archive->open($zip) !== true) {
                throw new \RuntimeException('Gagal membuka arsip FFmpeg.');
            }
            $archive->extractTo($extractDir);
            $archive->close();

            $found = File::allFiles($extractDir);
            foreach ($found as $file) {
                if (in_array($file->getFilename(), ['ffmpeg.exe', 'ffprobe.exe'], true)) {
                    File::copy($file->getPathname(), $bin . DIRECTORY_SEPARATOR . $file->getFilename());
                }
            }

            File::delete($zip);
            File::deleteDirectory($extractDir);

            $this->info('FFmpeg & FFprobe tersimpan di ' . $bin);
        } catch (\Throwable $e) {
            $this->error('Gagal memasang FFmpeg: ' . $e->getMessage());
        }
    }

    protected function download(string $url, string $destination): void
    {
        $response = Http::timeout(1800)
            ->withOptions(['sink' => $destination, 'stream' => true])
            ->get($url);

        if (! $response->successful() || ! File::exists($destination) || File::size($destination) === 0) {
            throw new \RuntimeException('HTTP ' . $response->status());
        }
    }
}
