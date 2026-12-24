<?php

namespace App\Services\Knowledge;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GuideSafety
{
    // Only display known labels. Never echo a free-form note or credential in a validation message.
    private const RISKS = [
        'khoi boc' => 'khói bốc', 'boc khoi' => 'bốc khói', 'co khoi' => 'có khói',
        'mui khet' => 'mùi khét', 'chay' => 'cháy', 'tia lua' => 'tia lửa',
        'dien giat' => 'điện giật', 'ro dien' => 'rò điện', 'chap dien' => 'chập điện',
        'nuoc do' => 'nước đổ', 'ngap nuoc' => 'ngập nước', 'mo vo' => 'mở vỏ',
        'dau day' => 'đấu dây', 'o dien' => 'ổ điện', 'cau dao' => 'cầu dao',
        'sua nguon' => 'sửa nguồn', 'nguon dien' => 'nguồn điện', 'day dien' => 'dây điện',
        'mat khau' => 'mật khẩu', 'password' => 'password', 'otp' => 'OTP',
        'reset may' => 'reset máy', 'xoa du lieu' => 'xóa dữ liệu', 'thay linh kien' => 'thay linh kiện',
        'thao vo may' => 'tháo vỏ máy', 'thao vo' => 'tháo vỏ', 'thao bo nguon' => 'tháo bộ nguồn',
        'thao linh kien' => 'tháo linh kiện', 'thao switch' => 'tháo switch',
        'thao ra cam lai' => 'tháo ra cắm lại', 'thao' => 'tháo',
    ];

    public static function trigger(string $text, bool $forRewrite = false): ?string
    {
        $lower = Str::lower($text);
        // An intermittent signal is different from an electrical short. Keep other warnings intact.
        $lower = preg_replace('/\b(mạng|wi-?fi|hdmi|tín hiệu|hình ảnh|kết nối)\h+chập\h+chờn\b/u', '$1 không ổn định', $lower);
        if (preg_match('/\b(khói|khét|chập|rò điện|đấu dây)\b/u', $lower, $match)) {
            return $match[0];
        }

        // "đầu dây" and "đấu dây" would otherwise become identical after transliteration.
        $lower = preg_replace('/\bđầu\h+dây\h+(?=mạng\b|hdmi\b|lan\b|ethernet\b)/u', 'dây ', $lower);
        $lines = preg_split('/\R/u', str_replace('chạy', 'vận hành', $lower));
        foreach ($lines as &$line) {
            $line = Str::squish(Str::ascii($line));
            $line = preg_replace('/\bthao tac\b/', 'buoc', $line);
            if (str_contains($line, 'thao')) {
                $line = self::withoutCableReconnection($line, $forRewrite);
            }
        }
        unset($line);

        $pattern = '/\b('.implode('|', array_keys(self::RISKS)).')\b/';
        if (preg_match($pattern, Str::squish(implode(' ', $lines)), $match)) {
            return self::RISKS[$match[0]];
        }

        return null;
    }

    private static function withoutCableReconnection(string $line, bool $forRewrite): string
    {
        // Keep the exception on one line and remove only the matched action, never other hazards.
        if (preg_match('/\b(ben trong|trong may|tu dien|mach dien|bo nguon|linh kien)\b/', $line)) {
            return $line;
        }
        $cable = '(?:day|(?:dau )?cap) (?:mang|lan|ethernet|hdmi)';
        $reconnect = '(?: ra)?(?: *,)? (?:(?:va|roi|sau do) )?cam lai';
        $actions = [
            "/\bthao $cable$reconnect\b/",
            "/\bthao$reconnect $cable\b/",
            "/\b$cable *[:,] *thao$reconnect\b/",
        ];
        if ($forRewrite) {
            // A technician's shorthand can be edited. Public steps must identify the cable explicitly.
            $actions[] = '/\b(?:day|cap) mang *, *(?:switch|swith) *, *thao ra cam lai[.!]?$/';
        }

        return preg_replace($actions, ' noi lai cap ', $line);
    }

    public static function check(string $text, string $field, bool $forRewrite = false): void
    {
        $trigger = self::trigger($text, $forRewrite);
        if ($trigger === null) {
            return;
        }

        $hint = in_array($trigger, ['tháo', 'tháo ra cắm lại'], true)
            ? 'Hãy ghi rõ bộ phận được thao tác. Nếu chỉ cắm lại dây mạng hoặc HDMI bên ngoài, hãy nêu đúng loại dây.'
            : 'Hãy đối chiếu với kỹ thuật viên và giữ nội bộ nếu thao tác không an toàn cho người dùng.';
        throw ValidationException::withMessages([$field => 'Cần kiểm tra cụm “'.$trigger.'”. '.$hint]);
    }
}
