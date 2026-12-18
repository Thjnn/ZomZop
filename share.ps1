# Tạo link công khai tạm thời cho ZomZop bằng Cloudflare Quick Tunnel.
# Cách dùng: nhấp đúp share.bat (hoặc chạy: powershell -ExecutionPolicy Bypass -File share.ps1)
# Hướng dẫn chi tiết: docs/huong-dan-chia-se-link-tam-thoi.md
# Đăng nhập Google/Facebook qua link này: docs/huong-dan-dang-nhap-google-facebook.md

param(
    [int]$Port = 8000
)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

# Tìm thư mục Laragon: ưu tiên Laragon chứa chính dự án này (...\laragon\www\ZomZop), sau đó các ổ thường gặp
$laragonRoots = @((Split-Path (Split-Path $PSScriptRoot -Parent) -Parent), 'C:\laragon', 'D:\laragon', 'E:\laragon') |
    Where-Object { Test-Path (Join-Path $_ 'bin\php') }
$laragon = $laragonRoots | Select-Object -First 1

$php = $null
if ($laragon) {
    $php = Get-ChildItem (Join-Path $laragon 'bin\php\php-*\php.exe') -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (-not $php) { $php = (Get-Command php -ErrorAction SilentlyContinue).Source }
if (-not $php) { throw 'Không tìm thấy php.exe (Laragon\bin\php hoặc PATH).' }

$cloudflared = $null
if ($laragon -and (Test-Path (Join-Path $laragon 'bin\cloudflared\cloudflared.exe'))) {
    $cloudflared = Join-Path $laragon 'bin\cloudflared\cloudflared.exe'
}
if (-not $cloudflared) { $cloudflared = (Get-Command cloudflared -ErrorAction SilentlyContinue).Source }
if (-not $cloudflared) { throw 'Không tìm thấy cloudflared.exe (xem mục Cài đặt trong docs/huong-dan-chia-se-link-tam-thoi.md)' }

if (Test-Path 'public\hot') { throw 'Đang chạy "npm run dev". Hãy tắt nó rồi chạy "npm run build" trước khi chia sẻ.' }
if (-not (Test-Path 'public\build\manifest.json')) { throw 'Chưa có public\build. Hãy chạy "npm run build" trước.' }
if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) { throw "Cổng $Port đang bị chiếm. Thử: share.bat -Port 8001" }

# 1. Mở tunnel trước để biết link công khai
$log = Join-Path $env:TEMP "zomzop-tunnel-$Port.log"
Remove-Item $log -ErrorAction SilentlyContinue
$tunnel = Start-Process -FilePath $cloudflared `
    -ArgumentList 'tunnel', '--no-autoupdate', '--url', "http://127.0.0.1:$Port" `
    -RedirectStandardError $log -WindowStyle Hidden -PassThru
$server = $null

try {
    Write-Host 'Đang tạo link công khai...' -ForegroundColor Cyan
    $publicUrl = $null
    for ($i = 0; $i -lt 60 -and -not $publicUrl; $i++) {
        Start-Sleep -Seconds 1
        if ($tunnel.HasExited) { throw "cloudflared đã dừng. Xem log: $log" }
        $m = Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($m) { $publicUrl = $m.Matches[0].Value }
    }
    if (-not $publicUrl) { throw "Không lấy được link sau 60 giây. Xem log: $log" }

    # 2. Chạy web với APP_URL = link công khai: mọi link, ảnh, URL trả về của Google/Facebook đều theo link này
    # Người lạ sẽ truy cập được trang, nên tắt trang lỗi chi tiết (không lộ .env, đường dẫn, SQL).
    $env:APP_URL = $publicUrl
    $env:APP_DEBUG = 'false'
    $server = Start-Process -FilePath $php `
        -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', "--port=$Port", '--no-reload' `
        -WindowStyle Hidden -PassThru

    Write-Host ''
    Write-Host "Link công khai: $publicUrl" -ForegroundColor Green
    Write-Host ''
    Write-Host 'Muốn đăng nhập Google/Facebook qua link này, thêm 2 địa chỉ sau rồi bấm Lưu:' -ForegroundColor Yellow
    Write-Host "  Google Cloud Console > Credentials > OAuth client > Authorized redirect URIs:"
    Write-Host "      $publicUrl/auth/google/callback" -ForegroundColor White
    Write-Host "  Meta for Developers > Facebook Login > Settings > Valid OAuth Redirect URIs:"
    Write-Host "      $publicUrl/auth/facebook/callback" -ForegroundColor White
    Write-Host '  (Link đổi sau mỗi lần chạy share.bat, nên mỗi lần phải thêm lại.)'
    Write-Host ''
    Write-Host 'Nhấn Ctrl+C để tắt link.' -ForegroundColor Yellow

    Wait-Process -Id $tunnel.Id
}
finally {
    # artisan serve sinh thêm tiến trình php con, nên phải tắt cả cây tiến trình.
    if ($server) { cmd /c "taskkill /PID $($server.Id) /T /F >nul 2>&1" }
    if (-not $tunnel.HasExited) { cmd /c "taskkill /PID $($tunnel.Id) /T /F >nul 2>&1" }
    Write-Host 'Đã tắt link chia sẻ.' -ForegroundColor Yellow
}
