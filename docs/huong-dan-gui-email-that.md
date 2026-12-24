# Gửi email thật

Các thư ZomZop gửi:

| Thư | Gửi khi | Qua queue? |
|---|---|---|
| Mã OTP xác thực email (6 số, hiệu lực 10 phút) | Khách đăng ký bằng email, đổi email, bấm "Gửi lại mã" | Không (gửi ngay) |
| Mã OTP đặt lại mật khẩu (6 số, hiệu lực 10 phút) | Bấm "Quên mật khẩu?" ở trang đăng nhập | Không |
| Xác nhận đặt hàng | Khách đặt đơn online | Có |
| Cập nhật trạng thái đơn | Quản lý xác nhận / nấu / sẵn sàng / hoàn thành / huỷ | Có |
| Đã thanh toán | MoMo, VNPay, PayPal trả xong hoặc quản lý xác nhận chuyển khoản | Có |
| Mã giảm giá | Admin gửi mã | Có |

Thư "Có" queue chỉ đi khi đang chạy `npm run dev`, `composer dev` hoặc `php artisan queue:work`. Thư đơn hàng chỉ gửi cho khách đã xác thực email; đơn POS tại quầy không gửi.

Mặc định `.env` để `MAIL_MAILER=log`: thư **không gửi đi** mà chỉ ghi vào `storage/logs/laravel.log`.
Khi chạy trên máy mình (`APP_ENV=local`, mở bằng `http://localhost:8000`) trang "Xác thực email" sẽ hiện sẵn link để bấm, nên vẫn thử đăng ký được.

Muốn khách nhận thư thật trong hộp thư:

**Cách nhanh:** nhấp đúp `cai-dat-email.bat`, nhập Gmail + mật khẩu ứng dụng; script gửi thư thử rồi tự ghi `.env`. Làm tay thì theo các bước dưới.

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
Thư xác thực / đặt lại mật khẩu gửi ngay. Thư đơn hàng và mã giảm giá đi qua queue nên cần `npm run dev`, `composer dev` hoặc `php artisan queue:work`.

## Kiểm tra
Đăng ký một tài khoản bằng email thật → hộp thư nhận "Mã xác thực tài khoản ZomZop" có mã 6 số; nhập mã vào trang web là xong (xem cả mục Spam).
Không nhận được: xem `storage/logs/laravel.log`, dòng "Không gửi được thư xác thực email" ghi rõ lỗi (sai mật khẩu ứng dụng, chưa bật 2 bước...).
