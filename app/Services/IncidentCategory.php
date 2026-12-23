<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Match the reported device against the live catalog, never a fixed database ID. */
final class IncidentCategory
{
    public const INSTRUCTIONS = 'Khi bàn giao, điền category_id bằng ID số trong danh mục cho thiết bị hoặc dịch vụ gặp sự cố chính. '
        .'Không chọn theo thiết bị kết nối kèm hay bước đã thử. Nếu chưa phân biệt được, hỏi một câu ngắn trước khi bàn giao nếu có thể. '
        .'Không có mục phù hợp thì bỏ trống category_id. ';

    private const ALIASES = [
        'may in' => ['printer'],
        'printer' => ['may in'],
        'may chieu' => ['projector'],
        'may tinh' => ['may vi tinh', 'pc', 'laptop'],
        'may lanh' => ['dieu hoa'],
        'ban ghe' => ['ban hoc', 'ghe ngoi', 'ghe hoc'],
        'mang wi fi' => ['wifi', 'wi fi', 'mang lan', 'internet', 'mat mang', 'mang day'],
        'dien chieu sang' => ['den chieu sang', 'den phong', 'bong den', 'o cam dien', 'mat dien'],
    ];

    /** @param array<int, string> $catalog */
    public static function resolve(array $draft, array $catalog): ?int
    {
        $suggestion = $draft['category_id'] ?? null;
        $id = is_int($suggestion) || (is_string($suggestion) && ctype_digit($suggestion))
            ? (int) $suggestion : null;
        $suggested = isset($catalog[$id]) ? $id : null;
        $description = $draft['description'] ?? '';
        $title = $draft['title'] ?? '';
        $names = array_map(self::normalize(...), $catalog);

        // Keep the primary device separate from the connection target and checks.
        if (preg_match('/^Thiết bị\h*:\h*(.+)$/imu', $description, $device)) {
            $subject = self::normalize($device[1]);
            $exact = array_keys($names, $subject, true);
            if (count($exact) === 1) {
                return $exact[0];
            }
            $fields = [$subject];
        } else {
            $problem = preg_split('/^(?:Đã (?:thử|kiểm tra)|Cập nhật của người báo)\b/imu', $description, 2)[0];
            $fields = [self::normalize($title), self::normalize($problem)];
        }

        foreach (array_unique($fields) as $field) {
            if ($field === '') {
                continue;
            }
            if (preg_match('/\b(khong phai|khong chac|chua ro co phai)\b/', $field)) {
                return null;
            }
            $subject = Str::before($field, ' khong ket noi');
            $matches = self::matches($subject, $names);
            if (! $matches && $subject !== $field) {
                $matches = self::matches($field, $names);
            }
            if ($matches) {
                return count($matches) === 1 ? $matches[0]
                    : (in_array($suggested, $matches, true) ? $suggested : null);
            }
        }

        return $suggested;
    }

    private static function matches(string $subject, array $names): array
    {
        $matches = [];
        foreach ($names as $key => $name) {
            foreach ([$name, ...(self::ALIASES[$name] ?? [])] as $label) {
                if ($label !== '' && str_contains(' '.$subject.' ', ' '.$label.' ')) {
                    $matches[] = $key;
                    break;
                }
            }
        }

        return $matches;
    }

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(mb_strtolower($text), 'vi')));
    }
}
