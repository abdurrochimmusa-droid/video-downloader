<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'YTDownloader — Pengunduh Media')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='5' fill='%23191712'/><path d='M16 7v12m0 0l-5-5m5 5l5-5M8 24h16' stroke='%23fff' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round' fill='none'/></svg>">
</head>
<body>
    <header class="topbar">
        <div class="container row">
            <a href="{{ route('home') }}" class="brand">
                <span class="mark"><i class="fa-solid fa-arrow-down"></i></span>
                <span>YT<em>DL</em> · Pengunduh Media</span>
            </a>
            <nav class="nav">
                <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'is-active' : '' }}">
                    <i class="fa-solid fa-house"></i>&nbsp; Beranda
                </a>
                <a href="{{ route('downloads.index') }}" class="{{ request()->routeIs('downloads.index') ? 'is-active' : '' }}">
                    <i class="fa-solid fa-clock-rotate-left"></i>&nbsp; Riwayat
                </a>
            </nav>
        </div>
    </header>

    <main>
        @if (session('status'))
            <div class="container" style="padding-top:24px">
                <div class="alert alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>{{ session('status') }}</span>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="footer">
        <div class="container row">
            <span>YTDownloader — Laravel 12 · yt-dlp · FFmpeg</span>
            <span>
                @if (! empty($ytdlpVersion))
                    <i class="fa-solid fa-circle dot"></i> engine yt-dlp {{ $ytdlpVersion }}
                @else
                    <i class="fa-solid fa-circle-exclamation" style="color:var(--danger)"></i>
                    <a href="{{ route('home') }}">engine belum terdeteksi</a>
                @endif
            </span>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
