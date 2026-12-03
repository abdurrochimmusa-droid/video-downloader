<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Download extends Model
{
    use HasFactory;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_DOWNLOADING = 'downloading';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'ip_address',
        'url', 'platform', 'media_id', 'title', 'thumbnail', 'duration', 'uploader',
        'kind', 'quality', 'format_id',
        'status', 'progress', 'downloaded_bytes', 'total_bytes', 'speed', 'eta',
        'file_name', 'file_path', 'file_size', 'error', 'log',
        'started_at', 'finished_at',
    ];

    protected $casts = [
        'duration' => 'integer',
        'progress' => 'integer',
        'downloaded_bytes' => 'integer',
        'total_bytes' => 'integer',
        'file_size' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    protected $hidden = ['log', 'ip_address'];

    /**
     * Batasi query hanya pada unduhan milik sebuah IP.
     */
    public function scopeForIp($query, ?string $ip)
    {
        return $query->where('ip_address', $ip);
    }

    public function isOwnedBy(?string $ip): bool
    {
        return $ip !== null && $this->ip_address === $ip;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_CANCELED,
        ], true);
    }

    public function humanFileSize(): ?string
    {
        $bytes = $this->file_size ?? $this->total_bytes;
        if (! $bytes) {
            return null;
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }

    public function durationLabel(): ?string
    {
        if (! $this->duration) {
            return null;
        }

        $h = intdiv($this->duration, 3600);
        $m = intdiv($this->duration % 3600, 60);
        $s = $this->duration % 60;

        return $h > 0
            ? sprintf('%d:%02d:%02d', $h, $m, $s)
            : sprintf('%d:%02d', $m, $s);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Menunggu',
            self::STATUS_DOWNLOADING => 'Mengunduh',
            self::STATUS_PROCESSING => 'Memproses',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_FAILED => 'Gagal',
            self::STATUS_CANCELED => 'Dibatalkan',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusIcon(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'fa-hourglass-half',
            self::STATUS_DOWNLOADING => 'fa-arrow-down',
            self::STATUS_PROCESSING => 'fa-gears',
            self::STATUS_COMPLETED => 'fa-circle-check',
            self::STATUS_FAILED => 'fa-triangle-exclamation',
            self::STATUS_CANCELED => 'fa-ban',
            default => 'fa-circle',
        };
    }

    public function toArrayForApi(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'platform' => $this->platform,
            'title' => $this->title,
            'thumbnail' => $this->thumbnail,
            'duration' => $this->duration,
            'duration_label' => $this->durationLabel(),
            'uploader' => $this->uploader,
            'kind' => $this->kind,
            'quality' => $this->quality,
            'status' => $this->status,
            'progress' => (int) $this->progress,
            'downloaded_bytes' => (int) $this->downloaded_bytes,
            'total_bytes' => (int) $this->total_bytes,
            'speed' => $this->speed,
            'eta' => $this->eta,
            'file_name' => $this->file_name,
            'file_size' => $this->file_size,
            'file_size_label' => $this->humanFileSize(),
            'error' => $this->error,
            'is_finished' => $this->isFinished(),
            'download_url' => $this->status === self::STATUS_COMPLETED
                ? route('downloads.file', $this->id)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
