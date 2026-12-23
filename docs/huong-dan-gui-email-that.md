# Gửi email thật (xác thực đăng ký, mã giảm giá)

Mặc định `.env` để `MAIL_MAILER=log`: thư **không gửi đi** mà chỉ ghi vào `storage/logs/laravel.log`.
Khi chạy trên máy mình (`APP_ENV=local`, mở bằng `http://localhost:8000`) trang "Xác thực email" sẽ hiện sẵn link để bấm, nên vẫn thử đăng ký được.

Muốn khách nhận thư thật trong hộp thư:

## 1. Tạo mật khẩu ứng dụng Gmail
1. Dùng một tài khoản Gmail riêng cho cửa hàng, bật **Xác minh 2 bước** (myaccount.google.com → Bảo mật).
2. Vào myaccount.google.com/apppasswords → đặt tên "ZomZop" → Google cho một mật khẩu 16 ký tự.
   Đây **không phải** mật khẩu Gmail; không đưa lên GitHub.

## 2. Sửa `.env` (không sửa `.env.example`)
```
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=email-cua-hang@gmail.com
MAIL_PASSWORD="mat khau ung dung 16 ky tu"
MAIL_FROM_ADDRESS="email-cua-hang@gmail.com"
MAIL_FROM_NAME="ZomZop"
```
`APP_URL` phải là địa chỉ khách mở được (vd link host), vì link trong thư lấy theo `APP_URL`.

## 3. Áp dụng
```
php artisan config:clear
```
Thư xác thực gửi ngay khi đăng ký (không qua queue). Thư mã giảm giá đi qua queue nên cần `php artisan queue:work` (hoặc `composer dev`).

## Kiểm tra
Đăng ký một tài khoản bằng email thật → hộp thư nhận "Xác thực email tài khoản ZomZop" (xem cả mục Spam).
Không nhận được: xem `storage/logs/laravel.log`, dòng "Không gửi được thư xác thực email" ghi rõ lỗi (sai mật khẩu ứng dụng, chưa bật 2 bước...).
