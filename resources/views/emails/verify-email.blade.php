<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.6;max-width:520px">
    <p>Xin chào {{ $user->name }},</p>
    <p>Cảm ơn bạn đã đăng ký tài khoản ZomZop. Bấm nút dưới đây để xác thực email (link có hiệu lực trong 60 phút):</p>
    <p style="margin:24px 0">
        <a href="{{ $url }}" style="background:#ef4444;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold">Xác thực email</a>
    </p>
    <p style="font-size:13px;color:#6b7280">Nếu nút không bấm được, hãy chép đường dẫn sau vào trình duyệt:<br><span style="word-break:break-all">{{ $url }}</span></p>
    <p style="font-size:13px;color:#6b7280">Nếu bạn không đăng ký ZomZop, hãy bỏ qua thư này.</p>
</div>
