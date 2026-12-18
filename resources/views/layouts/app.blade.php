<!DOCTYPE html>
<html lang="vi" style="scroll-behavior: smooth;">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="auth-check" content="{{ auth()->check() ? 'true' : 'false' }}">
    <meta name="login-url" content="{{ route('login') }}">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'ZomZop - Fast Food')</title>

    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>

<body class="bg-slate-50 text-slate-800 ">
    @php
    $_cart = session('cart', ['items' => []]);
    $_cartCount = collect($_cart['items'])->sum('quantity');
    @endphp

    <header class="sticky top-0 z-50 bg-white shadow-xs border-b border-slate-100 relative">
        <div class="max-w-7xl mx-auto px-4 h-16 flex items-center justify-between gap-2 sm:gap-4">
            <div class="flex items-center gap-6 flex-shrink-0">
                <a href="{{ url('/') }}" class="flex items-center gap-2 hover:opacity-90 transition">
                    <img src="{{ asset('images/avatar-logo.png') }}" alt="ZomZop Avatar" class="h-10 w-auto object-contain">
                    {{-- Điện thoại: ẩn chữ logo để đủ chỗ cho nút 3 gạch --}}
                    <img src="{{ asset('images/text-logo.png') }}" alt="ZomZop Fast Food" class="hidden sm:block h-8 w-auto object-contain">
                </a>
            </div>

            <nav class="hidden lg:flex items-center gap-6 text-sm font-medium text-slate-600">
                <a href="{{ url('/') }}" class="{{ Request::is('/') ? 'text-red-500' : 'hover:text-red-500 transition' }}">Trang Chủ</a>

                <div class="relative group">
                    <a href="#" class="hover:text-red-500 transition flex items-center gap-1 cursor-pointer">
                        Danh Mục
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </a>

                    @php $_navBanner = \App\Models\Banner::active()->first(); @endphp
                    {{-- pt-2 thay cho mt-2: giữ vùng hover liền mạch, chuột đi xuống không bị tắt menu --}}
                    <div class="absolute top-full left-0 pt-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 z-50">
                        <div class="flex w-[820px] bg-white border border-slate-100 shadow-xl rounded-xl overflow-hidden">
                            {{-- Phần 1: danh mục chia 2 cột --}}
                            <ul class="grid grid-cols-2 gap-1 p-3 flex-1 content-start">
                                @foreach(\App\Models\Category::orderBy('sort_order')->get() as $category)
                                <li>
                                    <a href="{{ url('/category/' . $category->slug) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-red-50 hover:text-red-500 transition">
                                        @if ($category->icon)
                                        <img src="{{ asset('images/categories/' . $category->icon) }}" alt="" class="w-7 h-7 object-contain">
                                        @endif
                                        {{ $category->name }}
                                    </a>
                                </li>
                                @endforeach
                            </ul>

                            {{-- Phần 2: banner quảng cáo (banner đang chạy đầu tiên) --}}
                            @if ($_navBanner)
                            <a href="{{ $_navBanner->link ?: '#' }}" class="w-[440px] flex-shrink-0 self-center p-3">
                                {{-- Banner là ảnh ngang: để h-auto cho hiện đủ ảnh, không cắt --}}
                                <img src="{{ $_navBanner->image_url }}" alt="{{ $_navBanner->title }}" class="w-full h-auto rounded-lg">
                            </a>
                            @endif
                        </div>
                    </div>
                </div>
            </nav>

            {{-- min-w-0: cho phép ô tìm kiếm co lại, không đẩy nút 3 gạch ra khỏi màn hình --}}
            <div class="flex-1 min-w-0 max-w-md mx-0 sm:mx-4">
                <form id="live-search-form" action="{{ route('search') }}" method="GET" role="search" class="relative">
                    <input type="search" name="q" autocomplete="off" value="{{ request()->routeIs('search') ? request('q') : '' }}" maxlength="50" aria-label="Tìm món ăn" placeholder="Bạn đang đói bụng cồn cào?" class="w-full min-w-0 bg-slate-100 pl-10 pr-4 py-2 rounded-full text-sm border border-transparent focus:bg-white focus:border-red-400 focus:outline-hidden transition shadow-inner">

                    <span class="absolute left-3 top-2 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                    </span>
                </form>
            </div>

            <div class="flex items-center gap-1 sm:gap-4 flex-shrink-0">
                <div class="hidden sm:block text-right">
                    <p class="text-[10px] text-slate-400">Chi nhánh</p>
                    <a href="{{ route('branches.select') }}"
                        class="text-xs font-semibold text-slate-700 hover:text-red-500 transition flex items-center gap-1 cursor-pointer">
                        {{ session('selected_branch_name', 'Chọn chi nhánh') }}
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </a>
                </div>
                <a href="{{ route('favorites.index') }}" class="relative p-2 hover:bg-slate-100 rounded-full transition cursor-pointer group">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="text-slate-600 group-hover:text-red-500 transition">
                        <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                    </svg>
                    @auth
                    <span id="fav-count" class="absolute top-1 right-0.5 bg-red-500 text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-white">
                        {{ auth()->user()->favoriteItems()->count() }}
                    </span>
                    @endauth
                </a>

                <a href="{{ route('cart.index') }}" class="relative p-2 hover:bg-slate-100 rounded-full transition cursor-pointer group">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="text-slate-600 group-hover:text-red-500 transition">
                        <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" />
                        <path d="M3 6h18" />
                        <path d="M16 10a4 4 0 0 1-8 0" />
                    </svg>
                    <span id="cart-badge" class="absolute top-1 right-0.5 bg-red-500 text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-white">{{ $_cartCount }}</span>
                </a>
                @auth
                <div class="relative group">
                    <button class="p-2 hover:bg-slate-100 rounded-full transition cursor-pointer hidden sm:flex items-center gap-2">
                        <div class="w-8 h-8 rounded-full bg-red-500 flex items-center justify-center text-white text-sm font-bold overflow-hidden">
                            @if (auth()->user()->avatar)
                            <img src="{{ asset(auth()->user()->avatar) }}" class="w-full h-full object-cover" alt="">
                            @else
                            {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                            @endif
                        </div>
                    </button>

                    <div class="absolute right-0 top-full mt-2 w-48 bg-white border border-slate-100 shadow-xl rounded-xl opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50 py-2">
                        <div class="px-4 py-2 border-b border-slate-100">
                            <p class="text-sm font-semibold text-slate-800 truncate">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-slate-400 truncate">{{ auth()->user()->email }}</p>
                        </div>
                        <a href="{{ url('/profile') }}" class="block px-4 py-2 text-sm text-slate-600 hover:bg-slate-50 hover:text-red-500">👤 Tài khoản</a>
                        <a href="{{ url('/orders') }}" class="block px-4 py-2 text-sm text-slate-600 hover:bg-slate-50 hover:text-red-500">📦 Đơn hàng</a>
                        <a href="{{ url('/addresses') }}" class="block px-4 py-2 text-sm text-slate-600 hover:bg-slate-50 hover:text-red-500">📍 Địa chỉ</a>
                        <div class="border-t border-slate-100 mt-1 pt-1">
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="w-full text-left px-4 py-2 text-sm text-red-500 hover:bg-red-50 cursor-pointer">
                                    🚪 Đăng xuất
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                @else
                <a href="{{ route('login') }}"
                    class="hidden sm:flex items-center gap-1.5 bg-red-500 hover:bg-red-600 text-white text-xs font-semibold px-4 py-2 rounded-full transition cursor-pointer">
                    Đăng nhập
                </a>
                @endauth

                {{-- NÚT 3 GẠCH: luôn hiện (cả điện thoại), bấm vào mở trang Menu tài khoản --}}
                <a href="{{ url('/menu') }}" class="flex-shrink-0 p-2 hover:bg-slate-100 rounded-full transition cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-600">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </a>
            </div>
        </div>
        {{-- Kết quả tìm kiếm tức thời (resources/js/live-search.js đổ HTML vào) --}}
        <div id="live-search-panel" class="hidden absolute left-0 right-0 top-full bg-white border-b border-slate-200 shadow-lg">
            <div class="max-w-7xl mx-auto px-4 py-6 max-h-[70vh] overflow-y-auto"></div>
        </div>
    </header>
    {{-- Làm mờ trang phía sau khi đang hiện kết quả tìm kiếm tức thời --}}
    <div id="live-search-backdrop" class="hidden fixed inset-0 z-40 bg-slate-900/30 backdrop-blur-sm"></div>

    <div class="relative">
        @include('partials.page-skeleton')
        <main class="max-w-7xl mx-auto px-4 py-6 space-y-10">
            @yield('content')
        </main>
    </div>
    <script>
        // Ẩn khung xương khi trang (kể cả ảnh) tải xong; tối đa 4s để không che trang nếu một ảnh treo
        (function() {
            const sk = document.getElementById('page-skeleton');
            let done = false;

            function hide() {
                if (done) return;
                done = true;
                if (performance.now() < 150) return sk.remove(); // chưa kịp hiện → bỏ luôn, không nháy
                sk.classList.add('sk-done');
                setTimeout(() => sk.remove(), 300);
            }
            if (document.readyState === 'complete') hide();
            window.addEventListener('load', hide);
            setTimeout(hide, 4000);
        })();
    </script>

    @php
        // Danh mục đang hiện, link đúng /category/{slug}; đổi tên/thêm danh mục ở admin là footer tự theo
        $_footerCats = \App\Models\Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['name', 'slug']);
        $_hotline    = \App\Models\Setting::get('hotline', '1900 1234');
        $_email      = \App\Models\Setting::get('email', 'contact@zomzop.vn');
        $_address    = \App\Models\Setting::get('address', 'Toà nhà ZomZop, Quận 1, TP. Hồ Chí Minh');
        $_facebook   = \App\Models\Setting::get('footer_facebook', '');
        $_zalo       = \App\Models\Setting::get('footer_zalo', '');
        $_about      = \App\Models\Setting::get('footer_about', '') ?: 'ZomZop - Chuỗi hệ thống thức ăn nhanh chất lượng cao, mang đến những bữa ăn ngon miệng, nhanh chóng và tràn đầy năng lượng cho ngày dài của bạn.';
        $_link       = 'hover:text-red-500 transition';
        $_social     = 'w-8 h-8 bg-slate-100 text-slate-500 rounded-full flex items-center justify-center hover:bg-red-500 hover:text-white transition';
    @endphp
    <footer class="bg-white border-t border-slate-100 mt-16 text-slate-600 text-sm">
        <div class="max-w-7xl mx-auto px-4 py-12">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                <div class="space-y-4">
                    <a href="{{ route('home') }}" class="flex items-center gap-2 hover:opacity-90 transition">
                        <img src="{{ asset('images/avatar-logo.png') }}" alt="ZomZop Avatar" class="h-9 w-auto object-contain">
                        <img src="{{ asset('images/text-logo.png') }}" alt="ZomZop Fast Food" class="h-7 w-auto object-contain">
                    </a>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $_about }}</p>
                    {{-- Mạng xã hội lấy từ Admin → Cài đặt; chưa nhập link thì ẩn nút --}}
                    <div class="flex items-center gap-3 text-xs font-bold select-none">
                        @if ($_facebook)
                            <a href="{{ $_facebook }}" target="_blank" rel="noopener" class="{{ $_social }}" aria-label="Facebook ZomZop" title="Facebook">f</a>
                        @endif
                        @if ($_zalo)
                            <a href="{{ $_zalo }}" target="_blank" rel="noopener" class="{{ $_social }}" aria-label="Zalo ZomZop" title="Zalo">Zalo</a>
                        @endif
                        <a href="mailto:{{ $_email }}" class="{{ $_social }} text-base" aria-label="Gửi email cho ZomZop" title="Email">✉</a>
                    </div>
                </div>
                <div class="space-y-3">
                    <h4 class="font-bold text-slate-800 text-sm tracking-wide uppercase">Thực Đơn</h4>
                    <ul class="space-y-2 text-xs">
                        <li><a href="{{ route('menu.all') }}" class="{{ $_link }} font-semibold">Toàn bộ thực đơn</a></li>
                        <li><a href="{{ route('bestsellers') }}" class="{{ $_link }}">Món bán chạy</a></li>
                        @foreach ($_footerCats as $_cat)
                            <li><a href="{{ route('category.show', $_cat->slug) }}" class="{{ $_link }}">{{ $_cat->name }}</a></li>
                        @endforeach
                    </ul>
                </div>
                <div class="space-y-3">
                    <h4 class="font-bold text-slate-800 text-sm tracking-wide uppercase">Chính Sách & Hỗ Trợ</h4>
                    <ul class="space-y-2 text-xs">
                        <li><a href="{{ route('policies') }}#thanh-toan" class="{{ $_link }}">Hình thức thanh toán</a></li>
                        <li><a href="{{ route('policies') }}#giao-hang" class="{{ $_link }}">Chính sách giao hàng</a></li>
                        <li><a href="{{ route('privacy-policy') }}" class="{{ $_link }}">Chính sách bảo mật thông tin</a></li>
                        <li><a href="{{ route('coupons') }}" class="{{ $_link }}">Mã giảm giá</a></li>
                        <li><a href="{{ route('support') }}" class="{{ $_link }}">Trung tâm hỗ trợ</a></li>
                        <li><a href="{{ route('home') }}#lien-he" class="{{ $_link }}">Phản hồi & Góp ý</a></li>
                        <li><a href="{{ route('about-us') }}" class="{{ $_link }}">Về ZomZop</a></li>
                    </ul>
                </div>
                <div class="space-y-3">
                    <h4 class="font-bold text-slate-800 text-sm tracking-wide uppercase">Thông Tin Liên Hệ</h4>
                    <ul class="space-y-2 text-xs text-slate-500">
                        <li class="flex items-center gap-1.5"><span>📞</span> <strong class="text-slate-700">Hotline:</strong>
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $_hotline) }}" class="{{ $_link }}">{{ $_hotline }}</a></li>
                        <li class="flex items-center gap-1.5"><span>✉️</span> <strong class="text-slate-700">Email:</strong>
                            <a href="mailto:{{ $_email }}" class="{{ $_link }}">{{ $_email }}</a></li>
                        <li class="flex items-center gap-1.5"><span>⏰</span> <strong class="text-slate-700">Giờ mở cửa:</strong> {{ \App\Models\Setting::get('open_hours', '09:00 - 22:00') }}</li>
                        <li class="flex items-start gap-1.5"><span class="mt-0.5">📍</span> <span><strong class="text-slate-700">Trụ sở:</strong>
                            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($_address) }}" target="_blank" rel="noopener" class="{{ $_link }}">{{ $_address }}</a></span></li>
                        <li class="flex items-center gap-1.5"><span>🏪</span> <a href="{{ route('branches.select') }}" class="{{ $_link }} font-semibold">Hệ thống chi nhánh</a></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-slate-100 mt-10 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-400">
                <p>© {{ now()->year }} ZomZop Fast Food. Tất cả các quyền được bảo lưu.</p>
                <div class="flex gap-4">
                    <a href="{{ route('policies') }}#dieu-khoan" class="hover:underline">Điều khoản sử dụng</a>
                    <a href="{{ route('privacy-policy') }}" class="hover:underline">Bảo mật</a>
                    <a href="{{ route('support') }}" class="hover:underline">Hỗ trợ</a>
                </div>
            </div>
        </div>
    </footer>

    {{-- Back to top button --}}
    <button id="back-to-top"
        class="fixed bottom-6 right-6 z-50 w-12 h-12 bg-red-500 hover:bg-red-600 text-white rounded-full shadow-lg flex items-center justify-center transition-all duration-300 opacity-0 invisible cursor-pointer">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18" />
        </svg>
    </button>

    {{-- Chỉ khách (và người chưa đăng nhập) mới có trợ lý chat; nhân viên nội bộ không cần --}}
    @if (!auth()->check() || auth()->user()->isCustomer())
    {{-- Chatbot (resources/js/chatbot.js). Đặt cao hơn nút lên đầu trang để không đè nhau --}}
    <button id="chatbot-toggle" type="button" aria-controls="chatbot-panel" aria-expanded="false" aria-label="Chat với trợ lý ZomZop"
        class="fixed bottom-20 right-6 z-50 w-12 h-12 bg-red-500 hover:bg-red-600 text-white rounded-full shadow-lg flex items-center justify-center transition cursor-pointer">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" />
        </svg>
    </button>
    <div id="chatbot-panel" role="dialog" aria-label="Trợ lý ZomZop"
        data-messages-url="{{ route('chatbot.messages') }}" data-send-url="{{ route('chatbot.send') }}" data-reset-url="{{ route('chatbot.reset') }}"
        class="hidden fixed bottom-36 right-4 sm:right-6 z-50 w-[calc(100vw-2rem)] max-w-sm h-[34rem] max-h-[75vh]">
        <div class="flex flex-col h-full bg-white rounded-2xl shadow-2xl border border-slate-100 overflow-hidden">
            <div class="flex items-center justify-between gap-2 px-4 py-3 bg-red-500 text-white">
                <div class="min-w-0">
                    <p class="font-semibold text-sm leading-tight">Trợ lý ZomZop</p>
                    <p class="text-[11px] text-white/80 leading-tight">Tư vấn món, giá, mã giảm giá, đơn hàng</p>
                </div>
                <div class="flex items-center gap-1">
                    <button id="chatbot-reset" type="button" title="Bắt đầu cuộc trò chuyện mới" aria-label="Xoá hội thoại"
                        class="p-1.5 rounded-full text-white/80 hover:text-white hover:bg-white/10 cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                    </button>
                    <button id="chatbot-close" type="button" aria-label="Đóng chat" class="px-1.5 text-white/80 hover:text-white text-xl leading-none cursor-pointer">×</button>
                </div>
            </div>
            <div id="chatbot-messages" aria-live="polite" class="flex-1 overflow-y-auto p-3 space-y-3 text-sm bg-slate-50"></div>
            <div id="chatbot-suggestions" class="flex gap-2 overflow-x-auto px-3 pt-2 empty:hidden"></div>
            <p class="px-3 pt-1 text-[11px] text-slate-400 text-center">Trợ lý chỉ gợi ý tham khảo, bạn là người quyết định. Giá có thể thay đổi.</p>
            <form id="chatbot-form" class="flex gap-2 p-3 border-t border-slate-100">
                <input name="message" maxlength="500" autocomplete="off" required placeholder="Hỏi về món ăn, giá, mã giảm giá…" aria-label="Tin nhắn"
                    class="flex-1 min-w-0 bg-slate-100 px-3 py-2 rounded-full text-sm border border-transparent focus:bg-white focus:border-red-400 focus:outline-hidden">
                <button class="px-4 py-2 rounded-full bg-red-500 hover:bg-red-600 disabled:opacity-60 text-white text-sm font-semibold cursor-pointer">Gửi</button>
            </form>
        </div>
    </div>
    @endif

    {{-- Toast thông báo --}}
    <div id="toast" class="fixed bottom-6 left-6 z-[200] flex items-center gap-3 bg-slate-800 text-white px-6 py-4 rounded-2xl shadow-xl text-sm font-medium opacity-0 invisible transition-all duration-300 -translate-y-2">
        <span id="toast-icon" class="text-xl">⚠️</span>
        <span id="toast-message" class="text-base"></span>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
    <script>
        new Swiper(".mySwiper", {
            spaceBetween: 30,
            centeredSlides: true,
            autoplay: {
                delay: 3000,
                disableOnInteraction: false,
            },
            pagination: {
                el: ".swiper-pagination",
                clickable: true,
            },
            loop: true,
        });
        // Swiper chỉ lặp vòng khi đủ 2 × số món mỗi khung (tối đa 3); ít hơn thì tự tắt loop và autoplay dừng ở cuối → quay về đầu
        const specialOfferCount = document.querySelectorAll(".specialOffersSwiper .swiper-slide").length;
        new Swiper(".specialOffersSwiper", {
            loop: specialOfferCount >= 6,
            rewind: specialOfferCount < 6,
            spaceBetween: 24,
            grabCursor: true,
            autoplay: {
                delay: 2600,
                disableOnInteraction: false,
            },
            navigation: {
                nextEl: ".special-offers-next",
                prevEl: ".special-offers-prev",
            },
            breakpoints: {
                0: {
                    slidesPerView: 1,
                },
                768: {
                    slidesPerView: 2,
                },
                1280: {
                    slidesPerView: 3,
                },
            },
        });
    </script>
    <script>
        window.addEventListener('scroll', () => {
            const btn = document.getElementById('back-to-top');
            if (window.scrollY > 300) {
                btn.classList.remove('opacity-0', 'invisible');
            } else {
                btn.classList.add('opacity-0', 'invisible');
            }
        });

        // Custom smooth scroll
        document.getElementById('back-to-top').addEventListener('click', () => {
            const duration = 600;
            const start = window.scrollY;
            const startTime = performance.now();

            function easeInOutCubic(t) {
                return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
            }

            function scrollStep(timestamp) {
                const elapsed = timestamp - startTime;
                const progress = Math.min(elapsed / duration, 1);
                const eased = easeInOutCubic(progress);

                window.scrollTo(0, start * (1 - eased));

                if (progress < 1) {
                    requestAnimationFrame(scrollStep);
                }
            }

            requestAnimationFrame(scrollStep);
        });
    </script>

    <x-menu-item-modal />

    @stack('scripts')
</body>

</html>
