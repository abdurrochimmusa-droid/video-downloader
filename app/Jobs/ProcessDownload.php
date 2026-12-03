<?php

namespace App\Jobs;

use App\Models\Download;
use App\Services\YtDlpService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessDownload implements ShouldQueue
{
    use Queueable;

    /**
     * Batas waktu job (detik). Harus lebih besar dari timeout yt-dlp.
     */
    public int $timeout = 7500;

    /**
     * Jangan pernah menandai job gagal karena timeout queue default.
     */
    public bool $failOnTimeout = true;

    public int $tries = 1;

    public function __construct(public int $downloadId)
    {
    }

    public function handle(YtDlpService $ytdlp): void
    {
        $download = Download::find($this->downloadId);

        if (! $download || $download->isFinished()) {
            return;
        }

        $download->update([
            'status' => Download::STATUS_DOWNLOADING,
            'progress' => 0,
            'error' => null,
            'started_at' => now(),
        ]);

        $lastWrite = 0.0;
        $lastProgress = -1;

        try {
            $result = $ytdlp->download($download, function (array $payload) use ($download, &$lastWrite, &$lastProgress) {
                $data = [];

                foreach (['status', 'progress', 'downloaded_bytes', 'total_bytes', 'speed', 'eta'] as $key) {
                    if (array_key_exists($key, $payload) && $payload[$key] !== null) {
                        $data[$key] = $payload[$key];
                    }
                }

                if (! $data) {
                    return;
                }

                // Throttle: tulis ke DB maksimal tiap 700ms atau saat persentase berubah.
                $now = microtime(true);
                $progressChanged = isset($data['progress']) && $data['progress'] !== $lastProgress;

                if (! $progressChanged && ($now - $lastWrite) < 0.7) {
                    return;
                }

                $lastWrite = $now;
                $lastProgress = $data['progress'] ?? $lastProgress;

                Download::whereKey($download->id)->update($data + ['updated_at' => now()]);
            });

            $download->refresh()->update([
                'status' => Download::STATUS_COMPLETED,
                'progress' => 100,
                'file_path' => $result['path'],
                'file_name' => $result['name'],
                'file_size' => $result['size'],
                'log' => $result['log'],
                'speed' => null,
                'eta' => null,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Download gagal', [
                'download_id' => $download->id,
                'error' => $e->getMessage(),
            ]);

            $download->refresh()->update([
                'status' => Download::STATUS_FAILED,
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        Download::whereKey($this->downloadId)
            ->whereNotIn('status', [Download::STATUS_COMPLETED, Download::STATUS_CANCELED])
            ->update([
                'status' => Download::STATUS_FAILED,
                'error' => $e?->getMessage() ?? 'Job gagal tanpa pesan.',
                'finished_at' => now(),
            ]);
    }
}
