<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.6;max-width:520px">
    <p>Xin chào {{ $user->name }},</p>
    <p>Mã xác thực email của bạn trên ZomZop là:</p>
    <p style="margin:20px 0;padding:16px;background:#fef2f2;border-radius:8px;text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;color:#dc2626">{{ $code }}</p>
    <p>Mã có hiệu lực trong <strong>{{ \App\Support\EmailOtp::MINUTES }} phút</strong>. Không đưa mã này cho bất kỳ ai, kể cả người tự nhận là nhân viên ZomZop.</p>
    <p>Hoặc bấm nút dưới đây, không cần nhập mã (link có hiệu lực trong 60 phút):</p>
    <p style="margin:24px 0">
        <a href="{{ $url }}" style="background:#ef4444;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold">Xác thực email</a>
    </p>
    <p style="font-size:13px;color:#6b7280">Nếu nút không bấm được, hãy chép đường dẫn sau vào trình duyệt:<br><span style="word-break:break-all">{{ $url }}</span></p>
    <p style="font-size:13px;color:#6b7280">Nếu bạn không yêu cầu mã này, hãy bỏ qua thư này.</p>
</div>
