# Chạy ZomZop tại http://localhost:8000 để dùng được đăng nhập Google/Facebook trên máy này.
# (zomzop.test của Laragon không dùng được: Google/Facebook không chấp nhận tên miền .test)
# Cần bật MySQL trong Laragon trước.

param([int]$Port = 8000)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$laragon = @((Split-Path (Split-Path $PSScriptRoot -Parent) -Parent), 'C:\laragon', 'D:\laragon', 'E:\laragon') |
    Where-Object { Test-Path (Join-Path $_ 'bin\php') } | Select-Object -First 1
$php = $null
if ($laragon) {
    $php = Get-ChildItem (Join-Path $laragon 'bin\php\php-*\php.exe') -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (-not $php) { $php = (Get-Command php -ErrorAction SilentlyContinue).Source }
if (-not $php) { throw 'Không tìm thấy php.exe (Laragon\bin\php hoặc PATH).' }
if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) { throw "Cổng $Port đang bị chiếm." }

$env:APP_URL = "http://localhost:$Port"
Write-Host "Mở trình duyệt tại: http://localhost:$Port   (Ctrl+C để tắt)" -ForegroundColor Green
Start-Process "http://localhost:$Port"
& $php artisan serve --host=127.0.0.1 --port=$Port --no-reload
