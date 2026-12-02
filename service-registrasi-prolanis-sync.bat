@echo off
setlocal
title Service Sinkron Prolanis PRB
set "BPJS_WORKER_PROJECT="
set "BPJS_WORKER_EXIT=1"
if defined BPJS_WORKER_PROJECT_DIR call :try_project "%BPJS_WORKER_PROJECT_DIR%"
call :try_project "%~dp0"
call :try_project "%~dp0.."
call :try_project "%CD%"
call :try_project "C:\laragon\www\simrs-web"
if not defined BPJS_WORKER_PROJECT (
    echo [ERROR] Folder proyek Sinkron Prolanis PRB belum ditemukan.
    echo Lokasi BAT: "%~dp0"
    echo Letakkan BAT di folder proyek yang berisi artisan.
    echo Atau set BPJS_WORKER_PROJECT_DIR ke lokasi proyek Laravel tersebut.
    goto :finish
)
pushd "%BPJS_WORKER_PROJECT%"
if errorlevel 1 (
    echo [ERROR] Folder proyek tidak dapat dibuka: "%BPJS_WORKER_PROJECT%"
    goto :finish
)
set "BPJS_WORKER_PROJECT_OPENED=1"
echo Folder proyek: "%CD%"

if not exist ".env" (
    echo [ERROR] File .env tidak ditemukan.
    echo Konfigurasi Laravel harus disiapkan terlebih dahulu.
    goto :finish
)

set "PHP_OVERRIDE=%PHP_BIN%"
set "PHP_BIN="

if defined PHP_OVERRIDE call :try_php "%PHP_OVERRIDE%"
if defined PHP_BIN goto :php_found

call :try_php "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe"
if defined PHP_BIN goto :php_found

for /f "delims=" %%I in ('where php 2^>nul') do call :try_php "%%I"
if defined PHP_BIN goto :php_found

for /d %%D in ("C:\laragon\bin\php\php-*") do (
    call :try_php "%%~fD\php.exe"
)
if defined PHP_BIN goto :php_found

call :try_php "C:\xampp\php\php.exe"
if defined PHP_BIN goto :php_found

echo [ERROR] PHP 8.3 atau lebih baru dengan driver pdo_mysql tidak ditemukan.
echo Aktifkan extension pdo_mysql pada php.ini atau set PHP_BIN
echo ke lokasi php.exe yang memiliki driver MySQL.
goto :finish

:php_found
echo ==============================================
echo SERVICE SINKRON PROLANIS PRB
echo Folder : %CD%
echo PHP    : %PHP_BIN%
"%PHP_BIN%" --ini
"%PHP_BIN%" -r "echo 'PDO Drivers: '.implode(',', PDO::getAvailableDrivers()).PHP_EOL;"
echo ==============================================
echo.

rem Jangan hapus lock jika worker yang sama memang masih aktif.
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ^
    "try { $running = Get-CimInstance Win32_Process -ErrorAction Stop | Where-Object { $_.Name -eq 'php.exe' -and $_.CommandLine -match 'artisan\s+service:registrasi-prolanis-sync(?:\s|$)' }; if ($running) { exit 10 } } catch { exit 5 }"

if errorlevel 10 (
    echo [INFO] Service Sinkron Prolanis PRB sudah berjalan.
    echo Tidak ada service baru yang dijalankan.
    set "BPJS_WORKER_EXIT=0"
    goto :finish
)

if errorlevel 5 echo [INFO] Daftar proses tidak tersedia. Worker akan memeriksa file lock.

rem Lock Sinkron Prolanis PRB dikelola worker; cache global tidak perlu dibersihkan.
echo Menjalankan service Sinkron Prolanis PRB...
echo.
"%PHP_BIN%" artisan service:registrasi-prolanis-sync %*
set "BPJS_WORKER_EXIT=%ERRORLEVEL%"

if not "%BPJS_WORKER_EXIT%"=="0" (
    echo.
    echo [ERROR] Service berhenti karena terjadi kesalahan.
)

:finish
echo.
echo Service berhenti. Tekan tombol apa saja untuk menutup.
pause >nul
if defined BPJS_WORKER_PROJECT_OPENED popd
endlocal & exit /b %BPJS_WORKER_EXIT%

:try_project
if defined BPJS_WORKER_PROJECT exit /b
if not exist "%~1\artisan" exit /b
if not exist "%~1\app\Console\Commands\RegistrasiProlanisSyncCommand.php" exit /b
for %%D in ("%~1") do set "BPJS_WORKER_PROJECT=%%~fD"
exit /b

:try_php
if defined PHP_BIN exit /b
if not exist "%~1" exit /b
"%~1" -r "exit(PHP_VERSION_ID >= 80300 && in_array('mysql', PDO::getAvailableDrivers(), true) ? 0 : 1);" >nul 2>&1
if not errorlevel 1 set "PHP_BIN=%~1"
exit /b
