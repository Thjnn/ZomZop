# Cap nhat ZomZop len InfinityFree (zomzop.infinityfreeapp.com) - 24/12
$ErrorActionPreference = 'Stop'
$here   = Split-Path -Parent $MyInvocation.MyCommand.Path
$local  = Join-Path $here 'files\zz-up2412.php'
$user   = 'if0_43633678'
$remote = 'ftp://ftpupload.net/zomzop.infinityfreeapp.com/htdocs/public/zz-up2412.php'
$expect = 779524
$tmpCfg = Join-Path $env:TEMP 'zomzop-ftp.cfg'

Write-Host ''
Write-Host '=== CAP NHAT ZOMZOP LEN HOST ===' -ForegroundColor Green
Write-Host 'Nhap mat khau hosting InfinityFree (go se khong hien ky tu - binh thuong).'
$sec  = Read-Host 'Mat khau' -AsSecureString
$pass = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))
$esc = $pass.Replace('\', '\\').Replace('"', '\"')
[IO.File]::WriteAllText($tmpCfg, "user = `"$($user):$esc`"`n", (New-Object Text.UTF8Encoding($false)))

try {
    Write-Host 'Kiem tra dang nhap FTP...'
    $ok = $false
    for ($i = 1; $i -le 6; $i++) {
        & curl.exe -s -S --ftp-pasv --connect-timeout 30 -K $tmpCfg -l 'ftp://ftpupload.net/' | Out-Null
        if ($LASTEXITCODE -eq 0) { $ok = $true; break }
        if ($LASTEXITCODE -eq 67) { throw 'Sai mat khau hosting (ma loi 67). Chay lai va go lai mat khau.' }
        Write-Host "  May chu FTP ngat ket noi, thu lai ($i/6)..." -ForegroundColor Yellow
        Start-Sleep -Seconds 5
    }
    if (-not $ok) { throw 'Khong ket noi duoc FTP. Doi vai phut roi chay lai.' }
    Write-Host 'Dang nhap FTP thanh cong.' -ForegroundColor Green

    $done = $false
    for ($i = 1; $i -le 6; $i++) {
        Write-Host "Dang tai goi cap nhat (lan $i)..."
        & curl.exe -s -S --ftp-pasv --ftp-create-dirs --connect-timeout 30 -K $tmpCfg -T $local $remote
        if ($LASTEXITCODE -eq 0) {
            Start-Sleep -Seconds 2
            $head = & curl.exe -s -S --ftp-pasv --connect-timeout 30 -K $tmpCfg -I $remote
            $m = [regex]::Match(($head -join "`n"), 'Content-Length:\s*(\d+)')
            if ($m.Success -and [int64]$m.Groups[1].Value -eq $expect) { $done = $true; Write-Host "  OK ($expect byte)" -ForegroundColor Green; break }
            Write-Host "  Kich thuoc tren host chua dung, tai lai..." -ForegroundColor Yellow
        } else { Write-Host '  Loi ket noi, thu lai...' -ForegroundColor Yellow }
        Start-Sleep -Seconds 3
    }
    if (-not $done) { throw 'Khong tai len duoc goi cap nhat sau 6 lan.' }
    Write-Host ''
    Write-Host 'XONG! Quay lai Claude va nhan "xong".' -ForegroundColor Green
}
catch {
    Write-Host ''
    Write-Host ('LOI: ' + $_.Exception.Message) -ForegroundColor Red
    Write-Host 'Chup man hinh nay gui cho Claude.'
}
finally {
    Remove-Item $tmpCfg -ErrorAction SilentlyContinue
    $pass = $null; $esc = $null
}
Write-Host ''
Read-Host 'Nhan Enter de dong cua so'
