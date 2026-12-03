<?php

namespace App\Http\Controllers;

use App\Models\Download;
use App\Services\YtDlpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function index(YtDlpService $ytdlp)
    {
        return view('home', [
            'ytdlpVersion' => Cache::remember(
                'ytdlp.version',
                now()->addMinutes(10),
                fn () => $ytdlp->version()
            ),
            'ffmpegOk' => Cache::remember(
                'ytdlp.ffmpeg_ok',
                now()->addMinutes(10),
                fn () => $ytdlp->hasFfmpeg()
            ),
            'recent' => Download::latest()->take(8)->get(),
            'stats' => [
                'total' => Download::count(),
                'completed' => Download::where('status', Download::STATUS_COMPLETED)->count(),
                'active' => Download::whereIn('status', [
                    Download::STATUS_QUEUED,
                    Download::STATUS_DOWNLOADING,
                    Download::STATUS_PROCESSING,
                ])->count(),
            ],
        ]);
    }

    public function downloads(Request $request)
    {
        $query = Download::latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return view('downloads', [
            'downloads' => $query->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }
}
