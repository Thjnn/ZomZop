# Cấu hình thanh toán online

Phương thức nào chưa đủ cấu hình trong `.env` thì tự ẩn ở trang đặt hàng. Admin → **Cài đặt** cho biết phương thức nào còn thiếu.
Sửa `.env` xong nhớ chạy `php artisan config:clear` và khởi động lại `php artisan serve`.

## MoMo
- `.env.example` có sẵn khoá **test công khai** của MoMo (repo `github.com/momo-wallet/payment`): chạy được ngay, không trừ tiền thật.
- Máy tính: chuyển sang trang MoMo có mã QR. Điện thoại: tự nhảy sang app MoMo.
- Giao dịch test phải trả bằng app **MoMo Test** (tải và tạo ví theo https://developers.momo.vn/v3/docs/payment/onboarding/test-instructions/). App MoMo thường không trả được giao dịch test.
- Thử trên điện thoại: chạy `share.bat` rồi mở link công khai.
- Bán thật: đăng ký MoMo Business để có khoá riêng, đổi `MOMO_ENDPOINT` sang máy chủ production. Không dùng khoá test trên web thật.

## VNPay
- **Quét QR ngân hàng** (chưa có khoá VNPay): điền `BANK_ID` (vd `bidv`, `vcb`, `mb`), `BANK_NAME`, `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_HOLDER`.
  Đây là tài khoản thật, tiền chuyển là tiền thật. Khách bấm "Tôi đã chuyển khoản xong" → quản lý mở đơn, kiểm tra tiền về rồi bấm "Đã nhận".
- **Cổng VNPay sandbox** (đơn tự chuyển "Đã thanh toán"): đăng ký tại https://sandbox.vnpayment.vn/devreg, điền `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`. Có khoá thì tự dùng cổng thay cho trang QR.

## PayPal
1. Đăng nhập https://developer.paypal.com → **Apps & Credentials** → tab **Sandbox** → **Create App**.
2. Chép **Client ID**, **Secret** vào `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET` (`PAYPAL_MODE=sandbox`).
3. Trả thử bằng tài khoản *Personal* trong **Testing Tools → Sandbox Accounts**.
