<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.6;max-width:520px">
    <p>Xin chào {{ $user->name }},</p>
    <p>Bạn (hoặc ai đó) vừa yêu cầu đặt lại mật khẩu tài khoản ZomZop. Mã của bạn là:</p>
    <p style="margin:20px 0;padding:16px;background:#fef2f2;border-radius:8px;text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;color:#dc2626">{{ $code }}</p>
    <p>Mã có hiệu lực trong <strong>{{ \App\Support\EmailOtp::MINUTES }} phút</strong>. Không đưa mã này cho bất kỳ ai, kể cả người tự nhận là nhân viên ZomZop.</p>
    <p style="font-size:13px;color:#6b7280">Nếu bạn không yêu cầu, hãy bỏ qua thư này — mật khẩu hiện tại vẫn giữ nguyên.</p>
</div>
