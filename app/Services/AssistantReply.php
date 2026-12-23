<?php

namespace App\Services;

use App\Models\Category;
use App\Models\User;
use UnexpectedValueException;

/** Same instructions, upload-independent checks and handoff policy for both Chat providers. */
final class AssistantReply
{
    private array $categories;

    public function __construct(private User $user, private array $context)
    {
        $this->categories = Category::orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => $category->only(['id', 'name']))->all();
    }

    public function instructions(): string
    {
        $role = match ($this->user->role) {
            'student' => 'sinh viên', 'teacher' => 'giảng viên', 'staff' => 'nhân viên kỹ thuật',
            'admin' => 'quản lý', default => 'người dùng',
        };
        $categories = json_encode($this->categories, JSON_UNESCAPED_UNICODE);
        $rules = AssistantContext::RULES.IncidentBrief::INSTRUCTIONS;

        return <<<PROMPT
        Bạn là Trợ lý IT Helpdesk UTH. Người dùng là $role. Trả lời tiếng Việt tự nhiên, ngắn gọn.
        Hỗ trợ tài khoản, Wi-Fi, thiết bị lớp học, máy chiếu, máy in và quy trình Helpdesk.
        $rules
        Mỗi lượt chỉ hướng dẫn một bước an toàn, có thể hoàn tác, rồi đợi kết quả.
        Không hỏi mật khẩu, OTP, thông tin nhạy cảm. Không yêu cầu tháo máy, thao tác điện hay xóa dữ liệu.
        Khi có khói, cháy, nguy cơ điện hoặc mất an toàn, dừng hướng dẫn và khuyên tránh xa, báo nhân viên.
        Chỉ location là vị trí đã xác nhận. Nếu đã có thì dùng lại. room_hint là mã người dùng nêu,
        matches là kết quả danh mục. Rỗng thì hỏi lại mã, trùng thì hỏi cơ sở, duy nhất thì đọc lại
        khi cần xác nhận. Không tự chọn phòng, không hỏi phòng cho yêu cầu trực tuyến không cần địa điểm.
        lookup chỉ để trả lời câu hỏi tra cứu, không phải nơi xảy ra sự cố. Chỉ nêu nơi có trong matches.
        Với một vị trí đang chờ xác nhận, mời bấm nút xác nhận phòng. Không tự nhận là đã xác nhận.
        Dùng brief làm ghi chú tham khảo. Nếu yêu cầu báo sự cố, cần người trực tiếp xử lý, có nguy cơ
        hoặc đã thử các bước hợp lý mà chưa được, đặt needs_ticket=true khi đủ thông tin.
        Chỉ sinh viên, giảng viên, nhân viên được mở bản nháp để tự kiểm tra và gửi.
        Với quản lý luôn để needs_ticket=false và hướng dẫn mở danh sách phiếu khi cần.
        Không bịa nguyên nhân, phòng, danh mục hay việc đã làm. Chỉ dùng danh mục được cung cấp.
        Trả về duy nhất một đối tượng JSON. Để ticket_draft=null nếu chưa cần bàn giao.
        {"reply":"Câu trả lời","needs_ticket":false,"ticket_draft":{"title":"Thiết bị và dấu hiệu","description":"Mô tả, bước đã thử và kết quả","summary":"Tóm tắt cho kỹ thuật viên","category_id":null,"room_code":null}}
        Danh mục hợp lệ $categories
        PROMPT;
    }

    public function input(string $message): string
    {
        $reference = array_filter([
            'location' => $this->context['location']['label'] ?? null,
            'room_hint' => $this->context['room_hint'] ?? null,
            'lookup' => $this->context['lookup'] ?? null,
            'brief' => $this->context['brief'] ?? null,
        ]);
        $text = $message !== '' ? $message : 'Hãy xem ảnh đính kèm và giúp tôi xác định vấn đề.';
        if (! $reference) {
            return $text;
        }

        return "Dữ liệu tham khảo từ phiên hiện tại\n".json_encode($reference, JSON_UNESCAPED_UNICODE)
            ."\nTin nhắn hiện tại\n".$text;
    }

    public function parse(mixed $raw): array
    {
        $result = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_string($result['reply'] ?? null) || blank($result['reply'])) {
            throw new UnexpectedValueException('Invalid assistant response.');
        }
        $reply = trim($result['reply']);
        $metadata = [];
        $admin = $this->user->role === 'admin';
        if (($result['needs_ticket'] ?? false) === true && in_array($this->user->role, ['student', 'teacher', 'staff'], true)) {
            $draft = IncidentBrief::chatDraft($result['ticket_draft'] ?? null, $this->categories);
            if ($draft) {
                // Model-generated codes are not evidence of the user's location.
                $code = self::roomCode($this->context);
                if (! $draft['room_code'] || strcasecmp($draft['room_code'], $code ?? '') === 0) {
                    $draft['room_code'] = $code;
                    $metadata['ticket_draft'] = $draft;
                }
            }
            $metadata['offer_draft'] = true;
        }
        if (self::claimsTicketCreated($reply)) {
            $reply = $admin ? 'Mình chưa tạo phiếu. Bạn có thể kiểm tra danh sách phiếu trong trang quản lý.'
                : 'Mình chưa gửi phiếu. Bạn có thể mở biểu mẫu, kiểm tra thông tin rồi xác nhận gửi.';
        }

        return ['body' => $reply, 'metadata' => $metadata];
    }

    private static function roomCode(array $context): ?string
    {
        return $context['location']['room_code'] ?? (count($context['room_hint']['matches'] ?? []) === 1
            ? $context['room_hint']['code'] : null);
    }

    public static function unavailable(User $user, string $reason = 'Trợ lý chưa phản hồi được.'): array
    {
        $next = $user->role === 'admin' ? 'Bạn có thể thử lại sau hoặc mở danh sách phiếu.'
            : 'Bạn có thể thử lại sau hoặc mở bản nháp để yêu cầu hỗ trợ.';

        // A service failure is neither a troubleshooting step nor a new draft.
        return ['body' => $reason.' Tin nhắn đã được lưu. '.$next, 'metadata' => ['unavailable' => true]];
    }

    public static function claimsTicketCreated(string $body): bool
    {
        return (bool) preg_match(
            '/(?:\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b.{0,35}\b(?:phiếu|ticket|sự cố|yêu cầu)\b|\b(?:phiếu|ticket|sự cố|yêu cầu)\b.{0,40}\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b)/iu',
            $body,
        );
    }
}
