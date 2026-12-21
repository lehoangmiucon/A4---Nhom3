<?php

namespace App\Services;

use App\Contracts\ChatAssistant;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiChatAssistant implements ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $history = [], ?UploadedFile $image = null): array
    {
        $key = trim((string) config('services.gemini.key'));
        if ($key === '') {
            return [
                'body' => 'Trợ lý AI chưa được cấu hình khóa Gemini. Bạn vẫn có thể nhắn bộ phận hỗ trợ hoặc tạo phiếu sự cố.',
                'metadata' => $this->fallbackMetadata($user, $message),
            ];
        }

        $categories = Category::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])
            ->all();
        $mentionedRoomCode = $this->mentionedRoomCode($message);
        $mentionedRoom = $mentionedRoomCode === null ? null : $this->findRoom($mentionedRoomCode);
        if ($mentionedRoomCode !== null && $mentionedRoom === null) {
            return [
                'body' => 'Mình không tìm thấy phòng “'.$mentionedRoomCode.'” trong hệ thống. Bạn kiểm tra lại mã phòng hoặc chọn đúng phòng trước nhé; mình chưa chuẩn bị phiếu.',
                'metadata' => [],
            ];
        }

        $roleLabel = match ($user->role) {
            'student' => 'Sinh viên',
            'teacher' => 'Giảng viên',
            'staff' => 'Nhân viên kỹ thuật',
            'admin' => 'Quản lý',
            default => 'Người dùng',
        };
        $system = 'Bạn là Trợ lý Helpdesk của một trường học tại Việt Nam. Luôn trả lời ngắn gọn, rõ ràng bằng tiếng Việt. '
            .'Hướng dẫn an toàn các lỗi thường gặp về tài khoản, Wi-Fi, thiết bị lớp học, máy chiếu, máy in và quy trình Helpdesk. '
            .'Người đang trò chuyện có vai trò '.$roleLabel.'. Điều chỉnh cách xưng hô và hướng dẫn đúng vai trò; không nhầm quản lý với sinh viên. '
            .'Bạn không có quyền tạo, gửi, nhận hoặc phân công phiếu. Nút “Tạo phiếu nhanh” chỉ mở biểu mẫu điền sẵn; phiếu chỉ được gửi khi người dùng tự xác nhận biểu mẫu. Không bao giờ nói đã gửi/tạo phiếu. '
            .'Nếu không có mã phòng đã được máy chủ xác thực trong ngữ cảnh hiện tại, không khẳng định phòng tồn tại; hãy hỏi người dùng mã phòng chính xác. '
            .'Chỉ dùng danh mục được cung cấp. Hãy đưa một bước xử lý an toàn hoặc hỏi một câu làm rõ ngắn. '
            .'Tiếp nối các lượt chat và gọi trước đó, không hỏi lại thông tin đã có. Sau tối đa ba giải pháp thất bại hãy đề xuất nhân viên kỹ thuật. '
            .'Không hỏi mật khẩu, mã OTP hoặc dữ liệu cá nhân nhạy cảm. Nếu có nguy cơ điện, cháy hoặc mất an toàn, dừng hướng dẫn và khuyên báo nhân viên. '
            .'Chỉ đặt needs_ticket=true cho sinh viên, giảng viên hoặc nhân viên khi cần người trực tiếp xử lý, người dùng yêu cầu báo sự cố, có rủi ro an toàn, hoặc các bước hợp lý đã thất bại. Với quản lý, không tạo ticket_draft; hướng dẫn họ mở danh sách phiếu để xử lý. '
            .'Nếu còn thiếu thông tin, hỏi ngắn gọn và để needs_ticket=false. '
            .'Chỉ trả về một đối tượng JSON theo mẫu: {"reply":"Câu trả lời tiếng Việt","needs_ticket":false,"ticket_draft":{"title":"Tiêu đề ngắn","description":"Mô tả rõ vấn đề","category_id":null,"room_code":null}}. '
            .'Đặt ticket_draft=null nếu needs_ticket không phải true hoặc chưa đủ thông tin. Không tự đoán phòng, danh mục, chẩn đoán hay hành động đã hoàn tất. '
            .'Mã phòng hiện tại đã được máy chủ xác thực: '.($mentionedRoom ? $mentionedRoom->code : 'người dùng chưa nêu mã phòng').'. '
            .'Danh mục hợp lệ: '.json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'.';

        $contents = [];
        foreach (array_slice($history, -8) as $entry) {
            if (! in_array($entry['role'] ?? '', ['user', 'assistant'], true)) continue;
            $text = trim((string) ($entry['content'] ?? ''));
            if ($entry['role'] === 'assistant' && $this->claimsTicketCreated($text)) continue;
            if ($text !== '') {
                $contents[] = [
                    'role' => ($entry['role'] === 'assistant' ? 'model' : 'user'),
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $parts = [['text' => $message !== '' ? $message : 'Hãy xem ảnh đính kèm và giúp tôi xác định vấn đề.']];
        if ($image) {
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $image->getMimeType() ?: 'image/jpeg',
                    'data' => base64_encode((string) file_get_contents($image->getRealPath())),
                ],
            ];
        }
        $contents[] = ['role' => 'user', 'parts' => $parts];

        try {
            $model = rawurlencode((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->acceptJson()
                ->timeout(max(5, (int) config('services.gemini.timeout', 25)))
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => $contents,
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'maxOutputTokens' => max(100, (int) config('services.gemini.max_output_tokens', 500)),
                    ],
                ]);
            $response->throw();

            $raw = $response->json('candidates.0.content.parts.0.text');
            $result = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($result) || ! is_string($result['reply'] ?? null)) {
                throw new \UnexpectedValueException('Gemini response did not match the expected format.');
            }

            $reply = trim($result['reply']);
            if ($this->claimsTicketCreated($reply)) {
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
                $rawRoomCode = trim((string) ($draft['room_code'] ?? $mentionedRoom?->code ?? ''));
                $roomCode = $rawRoomCode === '' ? null : $this->findRoom($rawRoomCode);
                if ($rawRoomCode !== '' && $roomCode === null) {
                    return [
                        'body' => 'Mình không tìm thấy phòng “'.$rawRoomCode.'” trong hệ thống. Bạn kiểm tra lại mã phòng nhé; mình chưa chuẩn bị phiếu.',
                        'metadata' => [],
                    ];
                }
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
            Log::warning('Helpdesk Gemini connection failed.', ['exception' => $exception::class]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();
            $errorStatus = $exception->response->json('error.status');
            Log::warning('Helpdesk Gemini rejected the request.', ['status' => $status, 'provider_status' => $errorStatus]);

            if ($status === 429) {
                return [
                    'body' => 'Gemini hiện đã hết hạn mức miễn phí hoặc đang quá tải. Bạn có thể thử lại sau hoặc tạo phiếu nhanh bên dưới.',
                    'metadata' => $this->fallbackMetadata($user, $message),
                ];
            }
            if (in_array($status, [401, 403], true)) {
                return [
                    'body' => 'Gemini chưa chấp nhận khóa API hoặc dự án chưa bật Gemini API. Hãy kiểm tra khóa trong tệp .env; bạn vẫn có thể tạo phiếu nhanh bên dưới.',
                    'metadata' => $this->fallbackMetadata($user, $message),
                ];
            }
        } catch (\Throwable $exception) {
            Log::warning('Helpdesk Gemini request failed.', ['exception' => $exception::class]);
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

    private function mentionedRoomCode(string $message): ?string
    {
        if (! preg_match('/\b(?:ph[oò]ng|room|l[oớ]p)\s*(?:s[oố]\s*)?([\pL\pN][\pL\pN._\/-]{1,15})/iu', $message, $match)) {
            return null;
        }

        return preg_match('/\d/u', $match[1]) ? trim($match[1], '.,;:') : null;
    }

    private function findRoom(string $candidate): ?Room
    {
        return Room::query()
            ->where('code', $candidate)
            ->orWhere('qr_code', $candidate)
            ->first(['id', 'code', 'qr_code']);
    }

    private function claimsTicketCreated(string $reply): bool
    {
        return (bool) preg_match(
            '/(?:\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b.{0,35}\b(?:phiếu|ticket|sự cố|yêu cầu)\b|\b(?:phiếu|ticket|sự cố|yêu cầu)\b.{0,40}\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b)/iu',
            $reply,
        );
    }
}
