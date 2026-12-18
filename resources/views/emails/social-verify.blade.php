<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.6;max-width:520px">
    <p>Xin chào{{ $name ? ' ' . $name : '' }},</p>
    <p>Bạn vừa đăng ký ZomZop bằng tài khoản {{ $providerName }} và dùng email này để nhận thông tin đơn hàng.
       Bấm nút dưới đây để xác nhận email và hoàn tất đăng ký (link có hiệu lực trong 60 phút):</p>
    <p style="margin:24px 0">
        <a href="{{ $url }}" style="background:#ef4444;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold">Xác nhận email</a>
    </p>
    <p style="font-size:13px;color:#6b7280">Nếu bạn không thực hiện đăng ký này, hãy bỏ qua thư; sẽ không có tài khoản nào được tạo.</p>
</div>
