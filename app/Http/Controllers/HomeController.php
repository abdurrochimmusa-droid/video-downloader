<?php

namespace App\Http\Controllers;

use App\Models\Download;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $ip = $request->ip();

        return view('home', [
            'recent' => Download::forIp($ip)->latest()->take(8)->get(),
            'stats' => [
                'total' => Download::forIp($ip)->count(),
                'completed' => Download::forIp($ip)->where('status', Download::STATUS_COMPLETED)->count(),
                'active' => Download::forIp($ip)->whereIn('status', [
                    Download::STATUS_QUEUED,
                    Download::STATUS_DOWNLOADING,
                    Download::STATUS_PROCESSING,
                ])->count(),
            ],
        ]);
    }

    public function downloads(Request $request)
    {
        $query = Download::forIp($request->ip())->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return view('downloads', [
            'downloads' => $query->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }
}
