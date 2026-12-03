@echo off
cd /d "%~dp0"

echo ============================================
echo   YTDownloader - menjalankan aplikasi
echo ============================================
echo.

REM Jalankan queue worker di jendela terpisah
echo [1/2] Menjalankan queue worker (jendela baru)...
start "YTDownloader Queue" cmd /k "php artisan queue:work --tries=1 --timeout=7500"

REM Jalankan web server di jendela ini
echo [2/2] Menjalankan web server di http://127.0.0.1:8000
echo.
echo Buka browser ke: http://127.0.0.1:8000
echo Tekan Ctrl+C untuk menghentikan web server.
echo.
php artisan serve --host=127.0.0.1 --port=8000
