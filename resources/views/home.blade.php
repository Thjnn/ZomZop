@extends('layouts.app')

@section('title', 'ZomZop - Trang Chủ')

@section('content')

@if (session('info'))
    <div class="mb-4 px-4 py-3 rounded-xl bg-amber-50 text-amber-700 text-sm">{{ session('info') }}</div>
@endif

{{-- ===================== BANNER + CATEGORIES ===================== --}}
<section class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:items-stretch">

    {{-- Banner Swiper --}}
    <div class="lg:col-span-2 relative w-full overflow-hidden rounded-2xl shadow-xl aspect-[2/1] lg:self-start">
        <div class="swiper mySwiper h-full w-full">
            <div class="swiper-wrapper">
                @forelse ($banners as $banner)
                    <div class="swiper-slide h-full">
                        @if ($banner->link)
                            <a href="{{ $banner->link }}" class="block h-full">
                                <img src="{{ $banner->image_url }}" class="h-full w-full object-cover object-center" alt="{{ $banner->title }}">
                            </a>
                        @else
                            <img src="{{ $banner->image_url }}" class="h-full w-full object-cover object-center" alt="{{ $banner->title }}">
                        @endif
                    </div>
                @empty
                    @foreach (['banner-1.jpeg', 'banner-2.jpeg', 'banner-3.jpg'] as $i => $file)
                        <div class="swiper-slide h-full">
                            <img src="{{ asset('images/banners/' . $file) }}" class="h-full w-full object-cover object-center" alt="Banner khuyến mãi {{ $i + 1 }}">
                        </div>
                    @endforeach
                @endforelse
            </div>
        </div>
    </div>

    {{-- Categories từ DB --}}
    <div class="bg-slate-100/60 rounded-2xl p-6 border border-slate-200/50">
        <h3 class="font-bold text-slate-700 mb-4 text-center">Khám Phá Thực Đơn</h3>
        <div class="grid grid-cols-3 gap-3">

            {{-- Nút "Bán Chạy" cố định --}}
            <a href="{{ route('bestsellers') }}"
                class="bg-white p-3 rounded-xl flex flex-col items-center justify-center text-center shadow-xs border border-slate-100 hover:scale-105 transition cursor-pointer no-underline">
                <span class="text-2xl mb-1">🔥</span>
                <span class="text-xs font-medium text-slate-600">Bán Chạy</span>
            </a>

            @foreach ($categories as $category)
            <a href="{{ route('category.show', $category->slug) }}"
                class="bg-white p-3 rounded-xl flex flex-col items-center justify-center text-center shadow-xs border border-slate-100 hover:scale-105 transition cursor-pointer no-underline">
                @if ($category->icon)
                <img src="{{ asset('images/categories/' . $category->icon) }}" alt="{{ $category->name }}" class="w-10 h-auto mb-1">
                @else
                <span class="text-2xl mb-1">🍽️</span>
                @endif
                <span class="text-xs font-medium text-slate-700">{{ $category->name }}</span>
            </a>
            @endforeach

        </div>
    </div>
</section>

{{-- ===================== MÓN NGON YÊU THÍCH ===================== --}}
<section class="space-y-4">
    <div class="flex justify-between items-end">
        <h2 class="text-xl font-bold text-slate-800">Món Ngon Được Yêu Thích</h2>
        <a href="{{ route('menu.all', ['sort' => 'rating']) }}" class="text-xs font-semibold text-red-500 hover:underline">Xem Tất Cả</a>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
        @forelse ($popularItems as $item)
        <x-menu-item-card :item="$item" />
        @empty
        <p class="col-span-5 text-center text-slate-400 py-8">Chưa có món ăn nào.</p>
        @endforelse
    </div>
</section>

{{-- ===================== COMBO NGON MÊ LY ===================== --}}
@if ($comboItems->isNotEmpty())
<section class="mt-10">
    <div class="flex items-center justify-between mb-5">
        <h3 class="text-2xl font-extrabold text-slate-900">Combo Ngon Mê Ly</h3>
        <a href="{{ route('category.show', 'combo') }}" class="text-red-500 font-semibold hover:underline">Xem Tất Cả</a>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
        @foreach ($comboItems as $item)
        @php
        $image = $item->images->first();
        $imgSrc = $image ? $image->image_url : $item->image_url;
        @endphp

        {{-- data-item-id: bấm vào thẻ mở modal món (resources/js/item-modal.js), giống thẻ món thường --}}
        <article data-item-id="{{ $item->id }}" class="group bg-white rounded-3xl p-4 shadow-sm border border-slate-100 flex items-center gap-4 hover:shadow-md transition cursor-pointer">
            <div class="relative w-44 h-32 overflow-hidden rounded-2xl flex-shrink-0">
                <img src="{{ $imgSrc }}" alt="{{ $item->name }}" class="w-full h-full object-cover transition duration-300 group-hover:scale-105">
                @if ($item->is_on_sale)
                <span class="absolute left-2 top-2 rounded-full bg-[#ff6a61] px-2.5 py-0.5 text-[10px] font-bold text-white">GIẢM {{ $item->discount_percent }}%</span>
                @endif
                <button class="btn-favorite absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-full bg-white text-slate-500 shadow-sm transition hover:text-red-500 cursor-pointer" aria-label="Yêu thích {{ $item->name }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 21-1.45-1.32C5.4 15.36 2 12.28 2 8.5A4.5 4.5 0 0 1 6.5 4C8.24 4 9.91 4.81 11 6.09 12.09 4.81 13.76 4 15.5 4A4.5 4.5 0 0 1 20 8.5c0 3.78-3.4 6.86-8.55 11.18Z" />
                    </svg>
                </button>
            </div>
            <div class="flex-1 min-w-0">
                <h4 class="text-xl font-extrabold text-slate-900 group-hover:text-red-500 transition">{{ $item->name }}</h4>
                @if ($item->description)
                <p class="text-slate-500 mt-1 text-sm line-clamp-2">{{ $item->description }}</p>
                @endif
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        @if ($item->is_on_sale)
                        <span class="block text-xs text-slate-400 line-through">{{ $item->display_base_price }}</span>
                        @endif
                        <span class="text-red-500 text-xl font-extrabold">{{ $item->display_price }}</span>
                    </div>
                    <button data-id="{{ $item->id }}" data-name="{{ $item->name }}" data-price="{{ $item->discounted_price }}"
                        @if ($item->has_toppings) data-has-toppings="1" @endif
                        class="btn-add-cart inline-flex items-center gap-1.5 rounded-full bg-red-500 hover:bg-red-600 px-3 py-1.5 text-sm font-semibold text-white transition cursor-pointer">
                        <span aria-hidden="true">+</span> Thêm
                    </button>
                </div>
            </div>
        </article>
        @endforeach
    </div>
</section>
@endif

{{-- ===================== ƯU ĐÃI ĐẶC BIỆT ===================== --}}
@if ($specialOffers->isNotEmpty())
<section class="space-y-4">
    <div class="text-center">
        <h2 class="text-2xl font-bold text-[#5b2d2d]">Ưu Đãi Đặc Biệt Từ Đầu Bếp</h2>
        <p class="mt-1 text-sm text-slate-500">Đề xuất nổi bật trong hôm nay</p>
    </div>

    <div class="relative overflow-hidden rounded-[2rem] bg-gradient-to-r from-[#fff1f1] via-[#fff7f5] to-[#fff1f1] px-5 pb-10 pt-8 shadow-sm ring-1 ring-rose-100 sm:px-8 lg:px-20">
        <button class="special-offers-prev absolute left-4 top-1/2 z-10 hidden h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full border-2 border-[#ff7b76] bg-white/70 text-[#ff7b76] transition hover:bg-[#ff7b76] hover:text-white lg:flex" aria-label="Ưu đãi trước">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6" />
            </svg>
        </button>
        <button class="special-offers-next absolute right-4 top-1/2 z-10 hidden h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full border-2 border-[#ff7b76] bg-white/70 text-[#ff7b76] transition hover:bg-[#ff7b76] hover:text-white lg:flex" aria-label="Ưu đãi tiếp theo">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m9 18 6-6-6-6" />
            </svg>
        </button>

        <div class="swiper specialOffersSwiper pb-4">
            <div class="swiper-wrapper">
                @foreach ($specialOffers as $item)
                <x-special-offer-card :item="$item" />
                @endforeach
            </div>
        </div>
    </div>
</section>
@endif

{{-- ===================== CHI NHÁNH ===================== --}}
<section class="space-y-4">
    <div class="flex justify-between items-end">
        <h2 class="text-lg font-bold text-slate-800">Tìm món ăn từ các Chi nhánh</h2>
        <a href="{{ route('branches.select') }}" class="text-xs font-semibold text-red-500 hover:underline">Xem Tất Cả</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse ($branches as $branch)
        <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden flex flex-col hover:shadow-md transition">
            <div class="h-32 bg-cover bg-center bg-slate-200"
                @if ($branch->image) style="background-image: url('{{ asset('images/branches/' . $branch->image) }}')" @endif>
            </div>
            <div class="p-4 flex items-center gap-3">
                <img src="{{ asset('images/branches/logo.png') }}"
                    class="w-12 h-12 rounded-xl object-cover border border-slate-100 shadow-2xs" alt="{{ $branch->name }}">
                <div>
                    <h4 class="font-bold text-sm text-slate-800">{{ $branch->name }}</h4>
                    <p class="text-xs text-slate-400 mt-0.5">📍 {{ $branch->address }}</p>
                </div>
            </div>
        </div>
        @empty
        <p class="col-span-3 text-center text-slate-400 py-8">Chưa có chi nhánh nào.</p>
        @endforelse
    </div>
</section>

{{-- ===================== MÓN MỚI NHẤT ===================== --}}
<section class="space-y-4">
    <div class="flex justify-between items-end">
        <h2 class="text-lg font-bold text-slate-800">Món Ăn Mới Nhất</h2>
        <a href="{{ route('menu.all', ['sort' => 'newest']) }}" class="text-xs font-semibold text-red-500 hover:underline">Xem Tất Cả</a>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
        @forelse ($newArrivals as $item)
        <x-menu-item-card :item="$item" />
        @empty
        <p class="col-span-5 text-center text-slate-400 py-8">Chưa có món mới.</p>
        @endforelse
    </div>
</section>

{{-- ===================== LIÊN HỆ ===================== --}}
@php
    $contactErrors = $errors->getBag('contact');
    $field = 'w-full bg-slate-50 px-4 py-2.5 rounded-xl text-sm border focus:bg-white focus:border-red-400 focus:outline-hidden transition';
@endphp
<section id="lien-he" class="scroll-mt-24 grid lg:grid-cols-5 gap-6 rounded-[2rem] bg-white p-6 sm:p-8 shadow-sm ring-1 ring-slate-100">
    <div class="lg:col-span-2 rounded-[1.5rem] bg-linear-to-br from-red-500 to-orange-500 p-6 text-white flex flex-col justify-between gap-6">
        <div>
            <h2 class="text-2xl font-bold">Liên hệ với ZomZop</h2>
            <p class="mt-2 text-sm text-white/85">Góp ý món ăn, hỏi về đơn hàng hay hợp tác, cứ nhắn cho chúng mình nhé.</p>
        </div>
        {{-- Logo trên nền trắng: chữ logo màu đỏ sẽ chìm nếu đặt thẳng lên nền đỏ --}}
        <div class="self-center flex items-center gap-3 rounded-2xl bg-white px-5 py-3 shadow-lg">
            <img src="{{ asset('images/avatar-logo.png') }}" alt="" class="h-12 w-auto object-contain">
            <img src="{{ asset('images/text-logo.png') }}" alt="ZomZop Fast Food" class="h-9 w-auto object-contain">
        </div>
        <ul class="space-y-3 text-sm">
            <li>📞 Hotline: <span class="font-semibold">{{ \App\Models\Setting::get('hotline', '1900 1234') }}</span></li>
            <li>✉️ Email: <span class="font-semibold">{{ \App\Models\Setting::get('email', 'contact@zomzop.vn') }}</span></li>
            <li>🕘 Giờ mở cửa: <span class="font-semibold">{{ \App\Models\Setting::get('open_hours', '09:00 - 22:00') }}</span></li>
        </ul>
    </div>

    <form method="POST" action="{{ route('contact.store') }}" class="lg:col-span-3 grid sm:grid-cols-2 gap-4" novalidate>
        @csrf
        @if (session('contact_sent'))
            <p role="status" class="sm:col-span-2 rounded-xl bg-green-50 text-green-700 text-sm px-4 py-3">{{ session('contact_sent') }}</p>
        @endif

        <label class="grid gap-1 text-sm">
            <span class="font-medium text-slate-700">Họ tên <span class="text-red-500">*</span></span>
            <input name="name" value="{{ old('name', auth()->user()?->name) }}" maxlength="100" required autocomplete="name"
                   class="{{ $field }} {{ $contactErrors->has('name') ? 'border-red-400' : 'border-slate-200' }}">
            @if ($contactErrors->has('name'))<span class="text-xs text-red-500">{{ $contactErrors->first('name') }}</span>@endif
        </label>
        <label class="grid gap-1 text-sm">
            <span class="font-medium text-slate-700">Email <span class="text-red-500">*</span></span>
            <input type="email" name="email" value="{{ old('email', auth()->user()?->email) }}" maxlength="150" required autocomplete="email"
                   class="{{ $field }} {{ $contactErrors->has('email') ? 'border-red-400' : 'border-slate-200' }}">
            @if ($contactErrors->has('email'))<span class="text-xs text-red-500">{{ $contactErrors->first('email') }}</span>@endif
        </label>
        <label class="grid gap-1 text-sm sm:col-span-2">
            <span class="font-medium text-slate-700">Số điện thoại</span>
            <input type="tel" name="phone" value="{{ old('phone', auth()->user()?->phone) }}" maxlength="20" autocomplete="tel" placeholder="Không bắt buộc"
                   class="{{ $field }} {{ $contactErrors->has('phone') ? 'border-red-400' : 'border-slate-200' }}">
            @if ($contactErrors->has('phone'))<span class="text-xs text-red-500">{{ $contactErrors->first('phone') }}</span>@endif
        </label>
        <label class="grid gap-1 text-sm sm:col-span-2">
            <span class="font-medium text-slate-700">Nội dung <span class="text-red-500">*</span></span>
            <textarea name="message" rows="4" maxlength="2000" required
                      class="{{ $field }} resize-y {{ $contactErrors->has('message') ? 'border-red-400' : 'border-slate-200' }}">{{ old('message') }}</textarea>
            @if ($contactErrors->has('message'))<span class="text-xs text-red-500">{{ $contactErrors->first('message') }}</span>@endif
        </label>
        <div class="sm:col-span-2 flex justify-end">
            <button class="px-6 py-2.5 rounded-xl bg-red-500 hover:bg-red-600 text-white text-sm font-semibold shadow-sm cursor-pointer">Gửi liên hệ</button>
        </div>
    </form>
</section>

@endsection