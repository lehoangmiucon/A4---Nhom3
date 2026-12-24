<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Room;
use App\Models\Ticket;
use Illuminate\Support\Str;

final class IncidentBrief
{
    private const KEEP_VISIBLE = '/nguy cơ (?:an toàn|(?:về )?điện)|cần đối chiếu danh mục|khói|khét|cháy|tia lửa|điện giật|rò điện|chập điện|quá nóng|mùi lạ|ngấm nước|rò nước|tóe lửa/iu';

    public const INSTRUCTIONS = 'Viết summary bằng tiếng Việt trong 1–2 câu, tối đa 360 ký tự. '
        .'Chỉ dùng chi tiết trong báo cáo do người báo xác nhận về sự cố hiện tại. Nêu dấu hiệu, ảnh hưởng, bước đã thử và kết quả nếu có. '
        .'Giữ dấu hiệu nguy hiểm do người báo nêu và thông tin đính chính. Không thêm khuyến nghị vào summary. '
        .'Phân biệt không lên nguồn với không có hình. Không suy ra nguy cơ điện chỉ vì máy không bật hoặc đèn không sáng. '
        .'Bỏ câu xã giao, không chép hội thoại, không đoán nguyên nhân, không thêm dụng cụ hay coi lời khuyên là việc đã làm. '
        .'Nếu không có dữ kiện rõ ràng, bỏ summary. ';

    public static function chatDraft(mixed $draft, array $categories): ?array
    {
        if (! is_array($draft) || ! is_string($draft['title'] ?? null)
            || ! is_string($draft['description'] ?? null)
            || blank($draft['title']) || blank($draft['description'])) {
            return null;
        }
        $code = is_string($draft['room_code'] ?? null) ? trim($draft['room_code']) : '';
        $clean = [
            'title' => mb_substr(trim($draft['title']), 0, 180),
            'description' => mb_substr(trim($draft['description']), 0, 5000),
            'room_code' => $code !== '' && mb_strlen($code) <= 80 ? $code : null,
        ];
        $clean['category_id'] = IncidentCategory::resolve($clean + $draft, array_column($categories, 'name', 'id'));
        $summary = self::summary($clean + ['summary' => $draft['summary'] ?? null]);
        if ($summary !== null) {
            $clean['summary'] = $summary;
        }
        return $clean;
    }

    private static function fromSource(Conversation $chat, ?ChatMessage $source, ?string $room): array
    {
        $metadata = $source?->metadata;
        $draft = $metadata['voice_brief'] ?? $metadata['ticket_draft'] ?? [];
        // A partial Voice note cannot replace the reporter's transcript.
        if (blank($draft['description'] ?? null)) {
            return [];
        }
        $text = implode("\n", [$draft['title'] ?? '', $draft['description'] ?? '', $draft['summary'] ?? '']);
        preg_match_all('/\b(?:phòng|room)\s+([a-z]{1,3}\d{2,5}[a-z]?)\b/iu', $text, $codes);
        // Older Chat drafts predate the location markers. Only reuse their
        // code as a hint if the user actually mentioned it in this thread.
        if (! $room && ! empty($draft['room_code']) && ! isset($metadata['reply_to']) && isset($metadata['ticket_draft'])) {
            $reported = $chat->messages()->where('sender_type', 'user')
                ->where('id', '<', $source->id)->latest('id')->limit(16)->pluck('body');
            $pattern = '/\b'.preg_quote($draft['room_code'], '/').'\b/iu';
            if ($reported->contains(fn ($body) => preg_match($pattern, (string) $body))) {
                $room = $draft['room_code'];
            }
        }
        foreach (array_filter([...$codes[1], $draft['room_code'] ?? null]) as $code) {
            if (! $room || strcasecmp($room, $code) !== 0) {
                return [];
            }
        }

        // A generated title may omit "phòng". Only treat bare codes as locations
        // if the directory knows them, so device and error codes remain usable.
        preg_match_all('/\b[a-z]{1,2}\d{3,4}[a-z]?\b/iu', $text, $bare);
        $otherCodes = array_diff(array_unique(array_map('strtoupper', $bare[0])), [strtoupper($room ?? '')]);
        if ($otherCodes && Room::whereIn('code', $otherCodes)->exists()) {
            return [];
        }

        return $draft;
    }

    public static function latest(Conversation $chat, ?string $room = null): array
    {
        return self::fromSource($chat, self::source($chat), $room);
    }

    private static function source(Conversation $chat): ?ChatMessage
    {
        return $chat->messages()->where(fn ($query) => $query
            ->whereNotNull('metadata->ticket_draft')->orWhereNotNull('metadata->voice_brief')
            ->orWhereNotNull('metadata->reset_brief'))
            ->latest('id')->first(['id', 'metadata']);
    }

    // Without an up-to-date handoff, retain a short selection of the reporter's
    // actual words. Never turn a suggestion from the assistant into a performed step.
    public static function forForm(Conversation $chat, array $state): array
    {
        $source = self::source($chat);
        $room = $state['location']['room_code'] ?? $state['reported'];
        $draft = self::fromSource($chat, $source, $room);
        $start = $chat->messages()->where('metadata->context_event', 'restart')->latest('id')->value('id');
        $scope = $chat->messages()->where('sender_type', 'user')
            ->when($start, fn ($q) => $q->where('id', '>=', $start));
        $rows = (clone $scope)->latest('id')->limit(16)->get(['id', 'body', 'metadata']);
        if (count($rows) === 16) {
            $rows->push((clone $scope)->oldest('id')->first(['id', 'body', 'metadata']));
        }
        $notes = [];
        $correction = null;
        foreach ($rows->sortBy('id') as $row) {
            $line = AssistantLocation::reportLine((string) $row->body);
            if ($line === '' || preg_match('/^(?:xác nhận|đúng) phòng\b|mật khẩu|password|\botp\b|mã xác (?:thực|minh)|@|(?:\d[ .-]?){9,}/iu', $line)
                || preg_match('/^(?:dạ|vâng|ừ|đúng(?: rồi| phòng)?|ok|alo|hả|xin chào|chào(?: bạn)?|cảm ơn(?: bạn)?|tiếp|đã gửi ảnh đính kèm|vẫn gặp sự cố\. hãy hướng dẫn bước tiếp theo|(?:gửi|tạo|mở) phiếu(?: giúp (?:tôi|mình))?)[.!? ]*$/iu', $line)) {
                continue;
            }
            // A generated note can omit a warning from the same or an earlier turn.
            $warning = self::needsFullReport($line);
            if ($draft && $row->id <= $source->id && ! $warning) {
                continue;
            }
            if (($draft || $notes) && ! $warning && ! isset($row->metadata['context_event'])
                && ! preg_match('/\b(?:không|lỗi|bị|hỏng|mất|chập chờn|ảnh hưởng|chỉ có|khét|khói|đèn|dây|màn hình)\b/iu', $line)) {
                continue;
            }
            if (($room || $state['location'] !== null) && ($row->metadata['context_event'] ?? null) !== 'correction') {
                // Never present a superseded location as the title of a new report.
                $line = Str::squish(preg_replace_callback('/\b(?:(?:ở|tại)\s+(?:(?:phòng|room)\s+)?|(?:phòng|room)\s+)([a-z]{1,3}\d{2,5}[a-z]?)\b/iu',
                    fn ($m) => strcasecmp($m[1], $room ?? '') === 0 ? $m[0] : '', $line));
            }
            if ($line !== '' && ! str_contains($draft['description'] ?? '', $line)) {
                $notes[$line] = $line;
                if (! $draft) {
                    $correction = AssistantContext::replacement($line) ?? $correction;
                }
            }
        }
        if ($notes) {
            // Keep the original issue and the most recent updates in chronological order.
            $lines = [reset($notes), ...array_slice(array_values($notes), -4)];
            $supplement = implode("\n", array_unique($lines));
            if ($draft) {
                $supplement = mb_substr($supplement, -1600);
                $draft['description'] = mb_substr($draft['description'], 0, 4950 - mb_strlen($supplement))
                    ."\nCập nhật của người báo\n".$supplement;
                unset($draft['summary']);
            } else {
                $draft['description'] = mb_substr($supplement, 0, 5000);
                if ($correction !== null) {
                    $draft['title'] = mb_substr($correction, 0, 180);
                }
            }
        }

        if ($draft) {
            // Voice, historical drafts and model-free reports all pass this point.
            // Repeat at approval so deleted categories cannot keep a stale summary.
            $draft['category_id'] = IncidentCategory::resolve($draft, Category::pluck('name', 'id')->all());
        }

        return $draft;
    }

    public static function summary(array $draft): ?string
    {
        $summary = is_string($draft['summary'] ?? null) ? Str::squish($draft['summary']) : '';
        if ($summary === '' || mb_strlen($summary) > 360 || ! is_string($draft['description'] ?? null)
            || ! is_string($draft['title'] ?? '') || blank($draft['description'])
            || $summary === Str::squish($draft['description']) || $summary === Str::squish($draft['title'] ?? '')) {
            return null;
        }

        $source = ($draft['title'] ?? '')."\n".$draft['description'];
        if (self::needsFullReport($source."\n".$summary)
            || preg_match('/khuyến nghị|nên mang|dụng cụ|cần mang|chắc chắn|nguyên nhân là|cần thay|đề xuất thay/iu', $summary)) {
            return null;
        }
        // Do not convert a blank screen into a power failure or invent quantities.
        $powerLoss = '/không (?:lên|có|vào) nguồn|mất nguồn|hỏng nguồn/iu';
        if (preg_match($powerLoss, $summary) && ! preg_match($powerLoss, $source)) {
            return null;
        }
        preg_match_all('/\d+(?:[.,:]\d+)*/u', $summary, $numbers);
        preg_match_all('/\d+(?:[.,:]\d+)*/u', $source, $reported);
        if (array_diff($numbers[0], $reported[0])) {
            return null;
        }

        return $summary;
    }

    // A stale tab, edited report or unsynced call must never attach an older summary.
    public static function approved(Conversation $chat, array $data, Room $room): ?string
    {
        $state = VoiceLocation::state($chat);
        $draft = self::forForm($chat, $state);
        $summary = self::summary($draft);
        if (! $summary || $summary !== $data['incident_summary']) {
            return null;
        }
        foreach (['title', 'description'] as $field) {
            if (Str::squish($draft[$field] ?? '') !== Str::squish($data[$field])) {
                return null;
            }
        }
        if (! empty($draft['category_id']) && (int) $draft['category_id'] !== (int) $data['category_id']) {
            return null;
        }
        $location = $state['location'];
        if ($location !== null && (int) $location['room_id'] !== (int) $room->id) {
            return null;
        }
        if ($state['reported'] && strcasecmp($state['reported'], $room->code) !== 0) {
            return null;
        }
        if (filled($draft['room_code'] ?? null)
            && strcasecmp($draft['room_code'], $room->code) !== 0
            && $draft['room_code'] !== $room->qr_code) {
            return null;
        }
        preg_match_all('/\b(?:phòng|room)\s+([A-Z]{1,3}\d{2,4}[A-Z]?)\b/iu', $summary, $codes);
        foreach ($codes[1] as $code) {
            if (strcasecmp($code, $room->code) !== 0) {
                return null;
            }
        }

        return $summary;
    }

    public static function forTicket(Ticket $ticket): array
    {
        $original = trim((string) $ticket->description);
        if (self::needsFullReport($ticket->title."\n".$original)) {
            return ['summary' => null, 'ai' => false, 'tools' => []];
        }
        $summary = filled($ticket->incident_summary) ? self::summary([
            'title' => $ticket->title, 'description' => $original, 'summary' => $ticket->incident_summary,
        ]) : null;
        $ai = filled($summary);
        if (! $ai) {
            $summary = self::legacySummary($original);
        }

        return [
            'summary' => $summary,
            'ai' => $ai,
            'tools' => self::tools($ticket, $original),
        ];
    }

    // Read existing handoffs without rewriting historical tickets.
    private static function legacySummary(string $original): ?string
    {
        if (preg_match('/^Phòng: .*?\RThiết bị\/danh mục: .*?\R\R(TÓM TẮT AI|TỔNG HỢP TỪ LỜI BÁO) — CHƯA ĐƯỢC KTV XÁC MINH\R([^\r\n]+)/u', $original, $match)
            && str_contains($original, 'LỜI BÁO GỐC — NGUỒN ĐỐI CHIẾU')) {
            return $match[2];
        }
        if (! str_starts_with($original, 'Thiết bị: ')) {
            return null;
        }
        $fields = [];
        $lines = preg_split('/\R/u', $original);
        foreach ($lines as $line) {
            if (! preg_match('/^(Thiết bị|Sự cố|Triệu chứng|Ảnh hưởng|Đã thử và kết quả): (.+)$/u', $line, $match)) {
                break;
            }
            $fields[$match[1]] = trim($match[2]);
        }
        if (empty($fields['Thiết bị']) || empty($fields['Sự cố'])) {
            return null;
        }
        $issue = rtrim($fields['Sự cố'], '. ');
        $symptoms = $fields['Triệu chứng'] ?? '';
        $main = Str::startsWith(mb_strtolower($symptoms), mb_strtolower($issue)) ? $symptoms
            : implode('. ', array_filter([$issue, $symptoms]));
        $parts = [Str::startsWith(mb_strtolower($main), mb_strtolower($fields['Thiết bị']))
            ? $main : $fields['Thiết bị'].' — '.$main];
        $impact = $fields['Ảnh hưởng'] ?? '';
        if ($impact !== '' && ! in_array(self::normalize($impact), ['anh huong phong hoc', 'phong hoc'], true)) {
            $parts[] = preg_match('/^ảnh hưởng\b/iu', $impact) ? $impact : 'Ảnh hưởng · '.$impact;
        }
        $checks = $fields['Đã thử và kết quả'] ?? '';
        if ($checks !== '') {
            $parts[] = preg_match('/^(?:người báo|đã |mình |tôi |em )/iu', $checks)
                ? $checks : 'Đã thử và kết quả · '.$checks;
        } else {
            // Quote a reported action verbatim. Do not infer success or a root cause.
            foreach (array_reverse($lines) as $line) {
                if (preg_match('/^(?:(?:mình|em|tôi) )?(?:đã (?:thử|kiểm tra|cắm|đổi)|cắm dây) [^?]{1,140}$/iu', trim($line))) {
                    $parts[] = 'Người báo · «'.trim($line).'»';
                    break;
                }
            }
        }
        $text = implode("\n", $parts);

        return mb_strlen($text) <= 360 && mb_strlen($text) < mb_strlen($original) ? $text : null;
    }

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(mb_strtolower($text), 'vi')));
    }

    private static function needsFullReport(string $text): bool
    {
        return preg_match(self::KEEP_VISIBLE, $text)
            || preg_match('/\b(mui khet|boc khoi|co khoi(?! dong)|dien giat|chap dien|ro dien|qua nong|tia lua|nguy co (ve )?dien|dinh chinh)\b/', self::normalize($text));
    }

    private static function tools(Ticket $ticket, string $original): array
    {
        // Older support reports include generated troubleshooting advice after the facts.
        // Do not treat that advice as a reported symptom.
        $report = Str::before(str_replace("\r\n", "\n", $original), "\n\nGỢI Ý ");
        $source = self::normalize($ticket->title."\n".$report);
        if (preg_match('/\b(khong phai|nham|da het loi|da hoat dong lai|da khac phuc|da sua xong|chua ro nguon|khong chac|chua chac|khong biet co phai|khong (bi )?mat)\b/', $source)) {
            return [];
        }

        // Checks may span several lines and mention a different device.
        // Keep later updates and use the full text for exclusions and LAN checks.
        $issue = preg_replace('/^\h*Đã thử và kết quả\h*:.*?(?=^Cập nhật của người báo\b|\z)/imsu', '', $report);
        $problem = $issue === $report ? $source : self::normalize($ticket->title."\n".$issue);
        $equipment = self::normalize((string) $ticket->equipment_label);
        $kit = null;
        foreach (config('incident_tools', []) as $family) {
            $evidence = ($family['issue_only'] ?? false) ? $problem : $source;
            if (! isset($family['device']) || ! preg_match($family['device'], $equipment.' '.$evidence)) {
                continue;
            }
            foreach ($family['rules'] as $rule) {
                if (! preg_match($rule['symptom'], $evidence)
                    || (isset($rule['exclude']) && preg_match($rule['exclude'], $source))) {
                    continue;
                }
                if ($kit !== null && $kit !== $rule['items']) {
                    return [];
                }
                $kit = $rule['items'];
            }
        }

        return $kit ?? [];
    }
}
