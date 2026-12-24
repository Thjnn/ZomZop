# Cài đặt Gmail để ZomZop gửi email thật (mã OTP, thư đơn hàng).
# Gửi thử thành công rồi mới ghi vào .env. Mật khẩu chỉ nằm trong .env trên máy này.

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$envFile = Join-Path $PSScriptRoot '.env'

$laragon = @((Split-Path (Split-Path $PSScriptRoot -Parent) -Parent), 'C:\laragon', 'D:\laragon', 'E:\laragon') |
    Where-Object { Test-Path (Join-Path $_ 'bin\php') } | Select-Object -First 1
$php = $null
if ($laragon) {
    $php = Get-ChildItem (Join-Path $laragon 'bin\php\php-*\php.exe') -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (-not $php) { $php = (Get-Command php -ErrorAction SilentlyContinue).Source }
if (-not $php) { throw 'Không tìm thấy php.exe (Laragon\bin\php hoặc PATH).' }

Write-Host '=== CÀI ĐẶT EMAIL CHO ZOMZOP ===' -ForegroundColor Cyan
Write-Host 'Trình duyệt sẽ mở trang "Mật khẩu ứng dụng" của Google:'
Write-Host '  1. Đăng nhập Gmail dùng để gửi thư.'
Write-Host '  2. Đặt tên ZomZop, bấm Tạo, chép mật khẩu 16 ký tự.'
Write-Host '  Nếu Google báo không dùng được: bật Xác minh 2 bước tại'
Write-Host '  https://myaccount.google.com/signinoptions/twosv rồi mở lại trang trên.'
Write-Host ''
Start-Process 'https://myaccount.google.com/apppasswords'

while ($true) {
    $gmail = ([string](Read-Host 'Gmail dùng để gửi thư')).Trim()
    if ($gmail -notmatch '^[^@\s"]+@[^@\s"]+\.[^@\s"]+$') { Write-Host 'Email chưa đúng, nhập lại.' -ForegroundColor Yellow; continue }

    $secure = Read-Host 'Dán mật khẩu ứng dụng 16 ký tự (bấm chuột phải để dán)' -AsSecureString
    $pass = (New-Object Net.NetworkCredential('', $secure)).Password -replace '\s', ''
    if ($pass -notmatch '^[A-Za-z]{16}$') { Write-Host 'Mật khẩu ứng dụng phải gồm đúng 16 chữ cái (không phải mật khẩu Gmail). Nhập lại.' -ForegroundColor Yellow; continue }

    $values = [ordered]@{
        MAIL_MAILER = 'smtp'; MAIL_SCHEME = 'null'; MAIL_HOST = 'smtp.gmail.com'; MAIL_PORT = '587'
        MAIL_USERNAME = $gmail; MAIL_PASSWORD = $pass; MAIL_FROM_ADDRESS = $gmail; MAIL_FROM_NAME = 'ZomZop'
    }
    # Biến môi trường được ưu tiên hơn .env nên gửi thử được trước khi ghi file
    foreach ($k in $values.Keys) { Set-Item "env:$k" $values[$k] }
    Write-Host "Đang gửi thư thử tới $gmail ..."
    & $php artisan zomzop:test-mail $gmail
    if ($LASTEXITCODE -eq 0) { break }
    Write-Host 'Gmail không nhận. Thường là do sai mật khẩu ứng dụng hoặc sai Gmail. Thử lại (Ctrl+C để thoát).' -ForegroundColor Yellow
}

# Sửa đúng các dòng MAIL_* có sẵn, giữ nguyên phần còn lại (UTF-8 không BOM)
$text = [IO.File]::ReadAllText($envFile)
foreach ($k in $values.Keys) {
    $line = if ($k -eq 'MAIL_SCHEME' -or $k -eq 'MAIL_PORT') { "$k=$($values[$k])" } else { "$k=`"$($values[$k])`"" }
    $pattern = "(?m)^$k=[^\r\n]*"
    if ([regex]::IsMatch($text, $pattern)) { $text = [regex]::Replace($text, $pattern, $line.Replace('$', '$$')) }
    else { $text = $text.TrimEnd() + "`r`n$line`r`n" }
}
[IO.File]::WriteAllText($envFile, $text, (New-Object Text.UTF8Encoding($false)))
& $php artisan config:clear | Out-Null

Write-Host ''
Write-Host 'XONG! Đã lưu vào .env. Kiểm tra hộp thư có "Thư thử từ ZomZop" (xem cả Spam).' -ForegroundColor Green
Write-Host 'Nếu đang chạy npm run dev thì Ctrl+C rồi chạy lại.'
