# Đăng nhập / đăng ký bằng Google và Facebook

Khách hàng bấm **Đăng nhập bằng Google** hoặc **Đăng nhập bằng Facebook** ở trang đăng nhập hoặc đăng ký.
Lần đầu, hệ thống tự tạo tài khoản khách hàng (nếu email đã có tài khoản khách thì nối vào tài khoản đó).
Tài khoản nhân viên, quản lý, quản trị không dùng được cách này.
Nếu tài khoản Facebook không có email (đăng ký bằng số điện thoại), web hỏi email và gửi một **thư xác nhận**;
tài khoản chỉ được tạo khi khách bấm link trong thư (hiệu lực 60 phút). Việc này chặn trường hợp gõ email của người khác để chiếm tài khoản.
Muốn thư được gửi thật, cấu hình `MAIL_MAILER=smtp` cùng `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` trong `.env`
(với `MAIL_MAILER=log`, thư chỉ được ghi vào `storage/logs/laravel.log`).

## 1. Khoá trong tệp .env

```
GOOGLE_CLIENT_ID=...
GOOGLE_CLIENT_SECRET=...
FACEBOOK_CLIENT_ID=...
FACEBOOK_CLIENT_SECRET=...
GOOGLE_REDIRECT_URI=        # để trống: tự lấy theo địa chỉ đang mở web
FACEBOOK_REDIRECT_URI=
```

Không đưa các khoá này vào `.env.example` hay lên GitHub.

## 2. Mở web đúng địa chỉ

Google và Facebook chỉ trả người dùng về những địa chỉ đã khai báo trước. **Không dùng được `http://zomzop.test`**
(Google không chấp nhận tên miền `.test`).

| Cách chạy | Địa chỉ mở web | URL trả về cần khai báo |
|---|---|---|
| Trên máy mình: nhấp đúp `localhost.bat` (bật MySQL trong Laragon trước) | http://localhost:8000 | http://localhost:8000/auth/google/callback và http://localhost:8000/auth/facebook/callback |
| Cho người ngoài truy cập: nhấp đúp `share.bat` | https://<tên-ngẫu-nhiên>.trycloudflare.com | `share.bat` in sẵn 2 địa chỉ cần thêm; link đổi mỗi lần chạy nên mỗi lần phải thêm lại |

Mở `http://127.0.0.1:8000` cũng được, web tự chuyển sang `localhost:8000` trước khi sang Google.

## 3. Cấu hình Google (Google Cloud Console)

1. Vào https://console.cloud.google.com > chọn project của nhóm > **APIs & Services** > **Credentials**.
2. Mở OAuth client (loại *Web application*) có Client ID trùng `GOOGLE_CLIENT_ID`.
3. Mục **Authorized redirect URIs**: thêm các URL trả về ở bảng trên (hiện đã có `http://localhost:8000/auth/google/callback`). Bấm **Save**, đợi vài phút.
4. **Cho mọi tài khoản Google đăng nhập được:** vào **OAuth consent screen** (Google Auth Platform > Audience).
   - Nếu *Publishing status* là **Testing**: chỉ các email trong danh sách *Test users* đăng nhập được, người khác bị báo lỗi 403 access_denied.
   - Bấm **Publish app** để chuyển sang **In production**. Web chỉ xin quyền tên, email, ảnh (openid, email, profile) nên Google không bắt xác minh.

## 4. Cấu hình Facebook (Meta for Developers)

1. Vào https://developers.facebook.com/apps > chọn app có App ID trùng `FACEBOOK_CLIENT_ID`.
2. **Use cases** > *Authentication and account creation* (Facebook Login) > **Customize**: bật quyền **email** (Add).
3. **Facebook Login** > **Settings** > **Valid OAuth Redirect URIs**: thêm URL trả về https của link chia sẻ. Bấm **Save changes**.
   - Khi app đang ở chế độ *Development*, Facebook tự cho phép địa chỉ `http://localhost`, nhưng **chỉ người có vai trò trong app** (Admin, Developer, Tester) đăng nhập được. Thêm thành viên nhóm ở **App roles** > **Roles**.
4. **Cho mọi tài khoản Facebook đăng nhập được** (chế độ *Live*):
   - **App settings** > **Basic**: điền *Privacy Policy URL* = `<link web>/privacy-policy`, *User data deletion* chọn *Data deletion instructions URL* = `<link web>/xoa-du-lieu`, chọn *Category*, tải biểu tượng app, bấm **Save changes**.
   - Bật công tắc **App Mode: Live** (hoặc **Publish** ở trang tổng quan).
   - Ở chế độ Live, Facebook bắt buộc https, nên người ngoài đăng nhập qua link `share.bat` (https), không qua `http://localhost`.

## 5. Khi đăng nhập không được

| Thông báo / hiện tượng | Nguyên nhân | Cách sửa |
|---|---|---|
| "Đăng nhập bằng ... chưa được cấu hình" | Thiếu khoá trong `.env` | Điền khoá (mục 1), chạy `php artisan config:clear` |
| Trang Google báo **Error 400: redirect_uri_mismatch** | URL trả về chưa khai báo | Thêm đúng URL ở mục 3 (khớp từng ký tự, cả `http`/`https` và cổng) |
| Trang Google báo **403 access_denied** | Consent screen đang Testing | Publish app hoặc thêm Test user |
| Trang Facebook báo **URL bị chặn / URL Blocked** | URL trả về chưa khai báo | Thêm ở mục 4 bước 3 |
| Facebook báo **ứng dụng không hoạt động / App not active** | App đang Development, người dùng không có vai trò | Thêm vai trò hoặc chuyển Live |
| "... không chấp nhận địa chỉ zomzop.test" | Mở web bằng zomzop.test | Dùng `localhost.bat` hoặc `share.bat` |
| "Phiên đăng nhập ... đã hết hạn" | Đổi địa chỉ giữa chừng, để lâu, bấm Back | Bấm lại nút đăng nhập |
| "Không đăng nhập được bằng ..., vui lòng thử lại" | Sai client secret, mất mạng... | Xem chi tiết trong `storage/logs/laravel.log` (dòng "Đăng nhập Google thất bại") |
