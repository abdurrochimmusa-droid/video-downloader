@echo off
cd /d "%~dp0"

echo ============================================
echo   YTDownloader - instalasi / setup awal
echo ============================================
echo.

if not exist ".env" (
    echo [*] Menyalin .env.example -^> .env
    copy /Y .env.example .env >nul
    php artisan key:generate
)

echo [*] Mengunduh dependency composer...
call composer install --no-interaction --prefer-dist

echo.
echo [*] Menjalankan migrasi database (SQLite)...
php artisan migrate --force

echo.
echo [*] Mengunduh yt-dlp + FFmpeg ke folder bin/ ...
php artisan ytdlp:install --ffmpeg

echo.
echo [*] Membuat symlink storage...
php artisan storage:link

echo.
echo ============================================
echo   Selesai! Jalankan aplikasi dengan: run.bat
echo ============================================
pause
