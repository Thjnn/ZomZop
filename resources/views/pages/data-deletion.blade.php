@extends('layouts.app')
@section('title', 'Hướng dẫn xoá dữ liệu - ZomZop')
@section('content')
<div class="max-w-3xl mx-auto py-8 px-4">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 space-y-5 text-gray-700 leading-relaxed">
        <h1 class="text-2xl font-bold text-gray-800">Hướng dẫn xoá dữ liệu người dùng</h1>
        <p>Khi bạn đăng nhập ZomZop bằng Google hoặc Facebook, hệ thống chỉ nhận <strong>họ tên, địa chỉ email và mã định danh tài khoản</strong> do Google/Facebook cung cấp để tạo và nhận diện tài khoản khách hàng của bạn. ZomZop không nhận mật khẩu, danh sách bạn bè hay bài đăng của bạn.</p>

        <h2 class="text-lg font-semibold text-gray-800">Cách 1: Tự xoá tài khoản trên ZomZop</h2>
        <ol class="list-decimal pl-6 space-y-1">
            <li>Đăng nhập ZomZop bằng chính tài khoản Google/Facebook đã dùng.</li>
            <li>Vào <a class="text-red-600 underline" href="{{ route('account.profile') }}">Hồ sơ của tôi</a>.</li>
            <li>Chọn <strong>Xoá tài khoản</strong> và xác nhận. Liên kết với Google/Facebook sẽ bị gỡ ngay.</li>
        </ol>

        <h2 class="text-lg font-semibold text-gray-800">Cách 2: Gỡ ứng dụng trên Facebook</h2>
        <ol class="list-decimal pl-6 space-y-1">
            <li>Mở Facebook, vào <strong>Cài đặt và quyền riêng tư</strong> &gt; <strong>Cài đặt</strong> &gt; <strong>Ứng dụng và trang web</strong>.</li>
            <li>Tìm ứng dụng ZomZop và chọn <strong>Gỡ</strong>.</li>
            <li>Sau đó gửi yêu cầu xoá dữ liệu qua trang <a class="text-red-600 underline" href="{{ route('support') }}">Hỗ trợ</a>, ghi rõ email đã dùng; nhóm phụ trách sẽ xoá tài khoản trong vòng 30 ngày.</li>
        </ol>

        <p class="text-sm text-gray-500">Xem thêm <a class="text-red-600 underline" href="{{ route('privacy-policy') }}">Chính sách bảo mật</a>.</p>
    </div>
</div>
@endsection
