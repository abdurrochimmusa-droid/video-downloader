<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Services\YtDlpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

class DownloadController extends Controller
{
    public function __construct(protected YtDlpService $ytdlp)
    {
    }

    /**
     * Ambil metadata (judul, thumbnail, daftar kualitas) dari sebuah URL.
     */
    public function info(Request $request)
    {
        $request->validate([
            'url' => ['required', 'string', 'max:2048'],
        ]);

        try {
            $url = $this->ytdlp->validateUrl($request->input('url'));
            $data = $this->ytdlp->probe($url);

            // Tambahkan opsi "kualitas terbaik" di depan daftar video.
            array_unshift($data['video_options'], [
                'value' => 'best',
                'height' => null,
                'label' => 'Terbaik (otomatis)',
            ]);

            return response()->json(['ok' => true, 'data' => $data]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal mengambil data dari sumber. Pastikan link valid dan publik.',
            ], 500);
        }
    }

    /**
     * Buat permintaan unduhan dan masukkan ke antrian.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'kind' => ['required', 'in:video,audio'],
            'quality' => ['nullable', 'string', 'max:50'],
            'format_id' => ['nullable', 'string', 'max:50'],
            'title' => ['nullable', 'string', 'max:500'],
            'thumbnail' => ['nullable', 'string', 'max:2048'],
            'duration' => ['nullable', 'integer', 'min:0'],
            'uploader' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $url = $this->ytdlp->validateUrl($validated['url']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $download = Download::create([
            'ip_address' => $request->ip(),
            'url' => $url,
            'platform' => $validated['platform'] ?? YtDlpService::detectPlatform($url),
            'title' => $validated['title'] ?? null,
            'thumbnail' => $validated['thumbnail'] ?? null,
            'duration' => $validated['duration'] ?? null,
            'uploader' => $validated['uploader'] ?? null,
            'kind' => $validated['kind'],
            'quality' => $validated['kind'] === 'audio'
                ? ($validated['quality'] ?? '192')
                : ($validated['quality'] ?? 'best'),
            'format_id' => $validated['format_id'] ?? null,
            'status' => Download::STATUS_QUEUED,
            'progress' => 0,
        ]);

        ProcessDownload::dispatch($download->id);

        return response()->json([
            'ok' => true,
            'data' => $download->fresh()->toArrayForApi(),
        ], 201);
    }

    /**
     * Status sebuah unduhan (dipakai untuk polling progres).
     */
    public function status(Request $request, Download $download)
    {
        $this->authorizeOwner($request, $download);

        return response()->json([
            'ok' => true,
            'data' => $download->toArrayForApi(),
        ]);
    }

    /**
     * Kirim daftar unduhan terbaru (untuk memperbarui tabel tanpa reload).
     */
    public function feed(Request $request)
    {
        $items = Download::forIp($request->ip())->latest()->take(15)->get()
            ->map(fn (Download $d) => $d->toArrayForApi());

        return response()->json(['ok' => true, 'data' => $items]);
    }

    /**
     * Streaming file hasil unduhan ke browser.
     */
    public function file(Request $request, Download $download)
    {
        $this->authorizeOwner($request, $download);

        if ($download->status !== Download::STATUS_COMPLETED) {
            abort(404, 'File belum tersedia.');
        }

        $path = $download->file_path;

        if (! $path || ! File::exists($path)) {
            abort(404, 'File sudah tidak tersedia.');
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = $this->safeName($download->title ?? 'download') . ($extension ? '.' . $extension : '');

        if ($request->boolean('inline')) {
            return response()->file($path, ['Content-Type' => $this->mimeFor($extension)]);
        }

        return response()->download($path, $name, [
            'Content-Type' => $this->mimeFor($extension),
        ]);
    }

    /**
     * Hapus data + file unduhan.
     */
    public function destroy(Request $request, Download $download)
    {
        $this->authorizeOwner($request, $download);

        $this->ytdlp->deleteFiles($download->id);
        $download->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('downloads.index')->with('status', 'Unduhan dihapus.');
    }

    /**
     * Pastikan unduhan milik IP pemanggil. Jika bukan, balas 404 agar
     * keberadaan berkas tidak bocor ke IP lain.
     */
    protected function authorizeOwner(Request $request, Download $download): void
    {
        if (! $download->isOwnedBy($request->ip())) {
            abort(404);
        }
    }

    protected function safeName(string $name): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        return mb_substr($name ?: 'download', 0, 150);
    }

    protected function mimeFor(?string $extension): string
    {
        return match (strtolower((string) $extension)) {
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mkv' => 'video/x-matroska',
            'mov' => 'video/quicktime',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'aac' => 'audio/aac',
            'opus', 'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'flac' => 'audio/flac',
            default => 'application/octet-stream',
        };
    }
}
