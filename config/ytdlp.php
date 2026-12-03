<?php

$isWindows = PHP_OS_FAMILY === 'Windows';

return [

    /*
    |--------------------------------------------------------------------------
    | Path ke binary yt-dlp
    |--------------------------------------------------------------------------
    | Secara default aplikasi memakai binary yang dibundel di folder bin/.
    | Jika Anda ingin memakai instalasi sistem, ubah lewat variabel YTDLP_PATH.
    */
    'binary' => env('YTDLP_PATH', $isWindows ? base_path('bin/yt-dlp.exe') : 'yt-dlp'),

    /*
    |--------------------------------------------------------------------------
    | Lokasi folder ffmpeg
    |--------------------------------------------------------------------------
    | Diberikan ke yt-dlp lewat flag --ffmpeg-location. Harus berisi ffmpeg
    | (dan ffprobe) untuk merge video/audio serta konversi ke MP3.
    */
    'ffmpeg_dir' => env('FFMPEG_DIR', $isWindows ? base_path('bin') : null),

    'ffmpeg_binary' => env('FFMPEG_PATH', $isWindows ? base_path('bin/ffmpeg.exe') : 'ffmpeg'),

    /*
    |--------------------------------------------------------------------------
    | Batas waktu (detik) tiap proses yt-dlp
    |--------------------------------------------------------------------------
    */
    'probe_timeout' => (int) env('YTDLP_PROBE_TIMEOUT', 120),
    'download_timeout' => (int) env('YTDLP_DOWNLOAD_TIMEOUT', 7200),

    /*
    |--------------------------------------------------------------------------
    | Domain yang diizinkan
    |--------------------------------------------------------------------------
    */
    'allowed_hosts' => [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
        'youtu.be',
        'tiktok.com',
        'www.tiktok.com',
        'vt.tiktok.com',
        'vm.tiktok.com',
        'instagram.com',
        'www.instagram.com',
        'instagr.am',
    ],

    /*
    |--------------------------------------------------------------------------
    | Folder penyimpanan hasil unduhan
    |--------------------------------------------------------------------------
    */
    'storage_path' => storage_path('app/downloads'),

];
