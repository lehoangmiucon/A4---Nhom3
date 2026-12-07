<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class OpenAiChatAssistant implements \App\Contracts\ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $history = [], ?UploadedFile $image = null): array
    {
        $key = trim((string) config('services.openai.key'));
        if ($key === '') {
            return [
                'body' => 'Trợ lý AI chưa được cấu hình khóa API. Bạn vẫn có thể nhắn bộ phận hỗ trợ hoặc tạo phiếu sự cố.',
                'metadata' => $this->fallbackMetadata($user, $message),
            ];
        }

        $monthKey = 'helpdesk-ai-spend-'.now()->format('Ym');
        $budget = max(1, (float) config('services.openai.monthly_budget_usd', 7));
        if ((float) Cache::get($monthKey, 0) >= $budget) {
            return [
                'body' => 'Trợ lý AI đã tạm hết ngân sách sử dụng trong tháng. Bạn có thể nhắn bộ phận hỗ trợ hoặc tạo phiếu sự cố.',
                'metadata' => $this->fallbackMetadata($user, $message),
            ];
        }

        $categories = Category::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])
            ->all();
        $roleLabel = match ($user->role) {
            'student' => 'student',
            'teacher' => 'teacher',
            'staff' => 'technical staff',
            'admin' => 'manager',
            default => 'user',
        };
        $system = 'You are the Helpdesk assistant for a Vietnamese school. Always reply in clear, concise Vietnamese. '
            .'Help students and teachers safely solve common account, Wi-Fi, classroom device, projector, printer, and Helpdesk workflow issues. '
            .'The current user role is '.$roleLabel.'. Adapt your wording and guidance to this role; do not treat a manager as a student. '
            .'You cannot create, send, receive, or assign tickets. The quick-ticket button only opens a prefilled form; a ticket exists only after the user confirms submission. Never claim it was sent or created. '
            .'Use only the supplied categories. First give one safe troubleshooting step or ask one focused question when needed. '
            .'Do not ask for passwords, OTPs, or sensitive personal data. For electrical/fire/safety risks, stop troubleshooting and recommend a ticket and staff help. '
            .'Set needs_ticket=true only for a student, teacher, or staff user when the problem needs hands-on help, they explicitly ask to report it, safety is involved, or reasonable steps have failed. For a manager, do not produce ticket_draft; direct them to the ticket list. '
            .'When more details are needed, ask a short question and leave needs_ticket=false. '
            .'Return exactly one JSON object: {"reply":"Vietnamese response","needs_ticket":false,"ticket_draft":{"title":"short Vietnamese title","description":"clear issue summary","category_id":null,"room_code":null}}. '
            .'Set ticket_draft to null unless needs_ticket=true and there is enough information to draft a report. Never invent a room, category, diagnosis, or completed action. '
            .'Valid ticket categories: '.json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'.';

        $messages = [['role' => 'system', 'content' => $system]];
        foreach (array_slice($history, -8) as $entry) {
            if (! in_array($entry['role'] ?? '', ['user', 'assistant'], true)) continue;
            $text = trim((string) ($entry['content'] ?? ''));
            if ($text !== '') $messages[] = ['role' => $entry['role'], 'content' => $text];
        }

        $content = [['type' => 'text', 'text' => $message !== '' ? $message : 'Please inspect the attached image and help identify the issue.']];
        if ($image) {
            $mime = $image->getMimeType() ?: 'image/jpeg';
            $base64 = base64_encode((string) file_get_contents($image->getRealPath()));
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64}", 'detail' => 'high']];
        }
        $messages[] = ['role' => 'user', 'content' => count($content) === 1 ? $content[0]['text'] : $content];

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout(max(5, (int) config('services.openai.timeout', 25)))
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-5.4-mini'),
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object'],
                    'max_completion_tokens' => max(100, (int) config('services.openai.max_output_tokens', 500)),
                ]);
            $response->throw();
            $usage = $response->json('usage', []);
            $cost = ((int) ($usage['prompt_tokens'] ?? 0) * 0.75
                + (int) ($usage['completion_tokens'] ?? 0) * 4.5) / 1_000_000;
            if ($cost > 0) {
                Cache::lock($monthKey.'-lock', 5)->block(2, function () use ($monthKey, $cost): void {
                    Cache::put($monthKey, (float) Cache::get($monthKey, 0) + $cost, now()->endOfMonth());
                });
            }
            $raw = $response->json('choices.0.message.content');
            $result = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($result) || ! is_string($result['reply'] ?? null)) {
                throw new \UnexpectedValueException('AI response did not match the expected format.');
            }

            $reply = trim($result['reply']);
            if (preg_match('/(?:\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b.{0,35}\b(?:phiếu|ticket|sự cố|yêu cầu)\b|\b(?:phiếu|ticket|sự cố|yêu cầu)\b.{0,40}\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b)/iu', $reply)) {
                $reply = $user->role === 'admin'
                    ? 'Mình chưa gửi hoặc tạo phiếu nào. Với vai trò quản lý, bạn có thể mở danh sách phiếu để kiểm tra và tiếp nhận phiếu.'
                    : 'Mình chưa gửi phiếu. Hãy bấm “Tạo phiếu nhanh” bên dưới, kiểm tra thông tin rồi xác nhận gửi để tạo phiếu.';
            }

            $metadata = [];
            $draft = $result['ticket_draft'] ?? null;
            if (($result['needs_ticket'] ?? false) === true && is_array($draft)
                && in_array($user->role, ['student', 'teacher', 'staff'], true)) {
                $allowedCategoryIds = array_map('strval', array_column($categories, 'id'));
                $categoryId = isset($draft['category_id']) ? (string) $draft['category_id'] : null;
                $rawRoomCode = trim((string) ($draft['room_code'] ?? ''));
                $roomCode = $rawRoomCode === '' ? null : Room::query()
                    ->where('code', $rawRoomCode)->orWhere('qr_code', $rawRoomCode)
                    ->first(['code', 'qr_code']);
                $metadata['ticket_draft'] = [
                    'title' => mb_substr(trim((string) ($draft['title'] ?? '')), 0, 180),
                    'description' => mb_substr(trim((string) ($draft['description'] ?? '')), 0, 5000),
                    'category_id' => $categoryId && in_array($categoryId, $allowedCategoryIds, true) ? (int) $categoryId : null,
                    'room_code' => $roomCode ? ($roomCode->qr_code ?: $roomCode->code) : null,
                ];
                if ($metadata['ticket_draft']['title'] === '' || $metadata['ticket_draft']['description'] === '') {
                    $metadata = [];
                }
            }

            return ['body' => $reply, 'metadata' => $metadata];
        } catch (ConnectionException $exception) {
            Log::warning('Helpdesk AI connection failed.', ['exception' => $exception::class]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();
            $errorCode = $exception->response->json('error.code');
            Log::warning('Helpdesk AI provider rejected the request.', [
                'status' => $status,
                'code' => $errorCode,
            ]);

            if ($status === 429 && in_array($errorCode, ['insufficient_quota', 'credit_balance_exhausted'], true)) {
                return [
                    'body' => 'Tài khoản OpenAI API hiện chưa có credit để trả lời. Hãy kiểm tra mục Billing hoặc nạp credit; bạn vẫn có thể tạo phiếu nhanh bên dưới.',
                    'metadata' => $this->fallbackMetadata($user, $message),
                ];
            }
            if ($status === 401) {
                return [
                    'body' => 'OpenAI không chấp nhận API key hiện tại. Hãy kiểm tra key trong tệp .env; bạn vẫn có thể tạo phiếu nhanh bên dưới.',
                    'metadata' => $this->fallbackMetadata($user, $message),
                ];
            }
        } catch (\Throwable $exception) {
            Log::warning('Helpdesk AI request failed.', ['exception' => $exception::class]);
        }

        return [
            'body' => 'Trợ lý AI hiện chưa phản hồi được. Tin nhắn của bạn vẫn được lưu; bạn có thể thử lại hoặc nhắn bộ phận hỗ trợ.',
            'metadata' => $this->fallbackMetadata($user, $message),
        ];
    }

    private function fallbackMetadata(User $user, string $message): array
    {
        if (! in_array($user->role, ['student', 'teacher', 'staff'], true)) return [];

        return ['ticket_draft' => [
            'title' => 'Yêu cầu hỗ trợ từ Trợ lý Helpdesk',
            'description' => trim($message) !== '' ? mb_substr(trim($message), 0, 5000) : 'Người dùng gửi ảnh cần nhân viên Helpdesk kiểm tra.',
            'category_id' => null,
            'room_code' => null,
        ]];
    }
}
