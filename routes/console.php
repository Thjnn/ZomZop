<?php

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ảnh bằng chứng chấm công khuôn mặt chỉ giữ FACE_PHOTO_DAYS ngày (mặc định 30).
// Thư mục: attendance-photos/{branch_id}/{Y-m-d}/ — xoá nguyên thư mục ngày đã quá hạn.
Artisan::command('attendance:prune-photos', function () {
    $cutoff = today()->subDays(config('attendance.face.photo_days'))->toDateString();
    $disk   = Storage::disk('local');
    $days   = 0;

    foreach ($disk->directories('attendance-photos') as $branchDir) {
        foreach ($disk->directories($branchDir) as $dayDir) {
            if (basename($dayDir) < $cutoff) {
                $disk->deleteDirectory($dayDir);
                $days++;
            }
        }
    }

    Attendance::whereNotNull('photo_path')->where('check_in', '<', $cutoff)->update(['photo_path' => null]);

    $this->info("Đã xoá ảnh chấm công của {$days} ngày (trước {$cutoff}).");
})->purpose('Xoá ảnh bằng chứng chấm công khuôn mặt quá hạn');

Schedule::command('attendance:prune-photos')->daily();

// Tạo tài khoản quản lý cho một chi nhánh (chưa có trang Admin để làm việc này).
// VD: php artisan zomzop:manager "Bến Tre" ql.bentre@zomzop.com --name="Trần Văn A"
Artisan::command('zomzop:manager {branch : ID hoặc một phần tên chi nhánh} {email} {--name= : Họ tên (mặc định "Quản lý <chi nhánh>")} {--password= : Bỏ trống để tạo ngẫu nhiên}', function () {
    $key = trim($this->argument('branch'));
    $branches = ctype_digit($key)
        ? Branch::whereKey((int) $key)->get()
        : Branch::all()->filter(fn ($b) => mb_stripos($b->name, $key) !== false)->values();

    if ($branches->count() !== 1) {
        $this->error($branches->isEmpty()
            ? "Không tìm thấy chi nhánh \"{$key}\"."
            : "\"{$key}\" khớp nhiều chi nhánh: " . $branches->pluck('name')->implode(', ') . '. Ghi rõ hơn hoặc dùng ID.');
        $this->line('Các chi nhánh: ' . Branch::orderBy('id')->get()->map(fn ($b) => "{$b->id}. {$b->name}")->implode(' | '));

        return 1;
    }
    $branch = $branches->first();

    $password  = $this->option('password') ?: Str::password(12, symbols: false);
    $validator = Validator::make(['email' => $this->argument('email'), 'password' => $password], [
        'email'    => ['required', 'email', 'max:150', 'unique:users,email'],
        'password' => ['min:8'],
    ], [
        'email.email'  => 'Email không hợp lệ.',
        'email.unique' => 'Email này đã có người sử dụng.',
        'password.min' => 'Mật khẩu tối thiểu 8 ký tự.',
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $user = User::create([
        'name'      => $this->option('name') ?: "Quản lý {$branch->name}",
        'email'     => $this->argument('email'),
        'password'  => $password,   // cast 'hashed' trong User tự mã hoá
        'role'      => 'manager',
        'branch_id' => $branch->id,
        'is_active' => true,
    ]);

    $this->info("Đã tạo quản lý {$user->name} cho chi nhánh {$branch->name}.");
    $this->line("Email: {$user->email}");
    if (!$this->option('password')) {
        $this->line("Mật khẩu: {$password}  (gửi cho người quản lý và nhắc đổi sau khi đăng nhập)");
    }

    return 0;
})->purpose('Tạo tài khoản quản lý cho một chi nhánh');

// Kiểm tra cấu hình MAIL_* bằng cách gửi một thư thử (cai-dat-email.bat gọi lệnh này trước khi ghi .env)
Artisan::command('zomzop:test-mail {email : Địa chỉ nhận thư thử}', function () {
    try {
        Mail::raw('ZomZop đã gửi được email thật. Từ giờ mã OTP sẽ tới hộp thư của khách.', fn ($m) => $m
            ->to($this->argument('email'))->subject('Thư thử từ ZomZop'));
    } catch (Throwable $e) {
        $this->error('Không gửi được thư: ' . Str::limit($e->getMessage(), 300));

        return 1;
    }
    $this->info('Đã gửi thư thử tới ' . $this->argument('email') . ' (mailer: ' . config('mail.default') . ').');

    return 0;
})->purpose('Gửi thư thử để kiểm tra cấu hình email');
