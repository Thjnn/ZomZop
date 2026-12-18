<?php

namespace App\Http\Controllers;

use App\Models\AiChatSession;
use App\Services\Chatbot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Khung chat trợ lý. Khách đã đăng nhập: lịch sử lưu trong ai_chat_sessions (đổi máy vẫn còn).
 * Khách chưa đăng nhập: lịch sử lưu trong session (đóng trình duyệt là mất).
 * Mọi lỗi đều trả JSON (không để lỗi 500): hosting miễn phí chuyển hướng trang lỗi sang tên miền khác,
 * trình duyệt chặn và khung chat chỉ báo "Mất kết nối".
 */
class ChatbotController extends Controller
{
    private const SESSION_KEY = 'chatbot.messages';
    private const KEEP = 15;

    public function messages(Request $request)
    {
        try {
            return response()->json(['messages' => $this->history($request)]);
        } catch (Throwable $e) {
            Log::error('Chatbot: không đọc được lịch sử', ['error' => $e->getMessage()]);

            return response()->json(['messages' => []]);
        }
    }

    public function send(Request $request, Chatbot $bot)
    {
        $data = $request->validate(
            ['message' => ['required', 'string', 'max:500']],
            ['message.required' => 'Bạn chưa nhập tin nhắn.', 'message.max' => 'Tin nhắn tối đa 500 ký tự.']
        );
        $message = trim($data['message']);

        try {
            $history = $this->history($request);
            $answer  = $bot->reply($message, $history, $this->customer($request));
        } catch (Throwable $e) {
            Log::error('Chatbot: lỗi khi trả lời', ['error' => $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine()]);

            return response()->json(['reply' => Chatbot::FALLBACK, 'link_url' => null, 'link_label' => null, 'items' => [], 'suggestions' => [], 'source' => 'fallback']);
        }

        try {
            $this->remember($request, ['role' => 'user', 'content' => $message]);
            $this->remember($request, ['role' => 'bot', 'content' => $answer['reply']] + array_filter([
                'link_url'    => $answer['link_url'],
                'link_label'  => $answer['link_label'],
                'items'       => $answer['items'],
                'suggestions' => $answer['suggestions'],
            ]));
        } catch (Throwable $e) {
            Log::error('Chatbot: không lưu được lịch sử', ['error' => $e->getMessage()]);
        }

        return response()->json($answer);
    }

    /** Xoá hội thoại, bắt đầu lại */
    public function reset(Request $request)
    {
        if ($user = $this->customer($request)) {
            AiChatSession::where('user_id', $user->id)->update(['messages' => [], 'context' => null]);
        }
        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['ok' => true]);
    }

    /** Khách hàng đã đăng nhập (nhân viên nội bộ dùng như khách vãng lai) */
    private function customer(Request $request)
    {
        $user = $request->user();

        return $user && $user->isCustomer() ? $user : null;
    }

    private function history(Request $request): array
    {
        if ($user = $this->customer($request)) {
            return AiChatSession::firstOrCreate(['user_id' => $user->id], ['session_token' => Str::random(40)])->getRecentMessages();
        }

        return array_values(array_slice((array) $request->session()->get(self::SESSION_KEY, []), -self::KEEP));
    }

    private function remember(Request $request, array $message): void
    {
        if ($user = $this->customer($request)) {
            $session = AiChatSession::firstOrCreate(['user_id' => $user->id], ['session_token' => Str::random(40)]);
            $extra = array_diff_key($message, ['role' => 1, 'content' => 1]);
            $session->addMessage($message['role'], $message['content'], $extra);

            return;
        }

        $messages = (array) $request->session()->get(self::SESSION_KEY, []);
        $messages[] = $message + ['at' => now()->toIso8601String()];
        $request->session()->put(self::SESSION_KEY, array_values(array_slice($messages, -self::KEEP)));
    }
}
