<?php

namespace App\Services;

use App\Models\Conversation;

/** Distinguish directory questions, reported codes and explicit confirmations. */
final class AssistantLocation
{
    private const INQUIRY = '/\b(?:ở đâu|nằm đâu|liệt kê|danh sách|tầng nào|cơ sở nào|tòa nào|thông tin (?:về )?phòng|tra (?:cứu )?phòng|tìm phòng|có phòng [^.!?]{1,20}không|[a-z]{1,3}[ .-]?\d{2,5}[a-z]?\s+có (?!cần |nên |thể )[^.!?,]{1,100} không(?: ạ| vậy)?(?=[?. ]*$))\b/iu';
    private const REJECTED = '/\b(?:ph[oò]ng\s+)?[a-z]{1,3}[ .-]?\d{2,5}[a-z]?\s+(?:không đúng|bị nhầm|là sai)\b/iu';
    private const NEGATED = '/(?:không phải|nhầm|sai) (?:là )?(?:phòng )?[a-z]{0,3}\s*[.-]?\d{2,5}[a-z]?\b/iu';
    private const CAMPUS = '/\b(?:cơ\s*sở|campus|cs)\s*(?:số\s*)?(\d{1,3}|một|hai|ba|bốn|năm|sáu|bảy|tám|chín)\b/iu';
    private const CONFIRM = '/^(?:đúng (?:là )?|xác nhận )(?:phòng|vị trí)\s+[a-z]{0,3}[ .-]?\d{2,5}[a-z]?[.! ]*$/iu';

    public static function annotate(Conversation $chat, string $line, array $metadata): array
    {
        $restart = ($metadata['context_event'] ?? '') === 'restart';
        $inquiry = preg_match(self::INQUIRY, $line);
        if ($inquiry && ! $restart) {
            return $metadata;
        }
        $room = $inquiry ? null : self::roomMention($line);
        $campus = preg_match(self::CAMPUS, $line, $match) ? $match[1] : null;
        $clear = $restart || preg_match(self::REJECTED, $line)
            || preg_match('/\b(?:nhầm phòng|sai phòng|không phải (?:là )?(?:phòng|[a-z]{1,2}\d{3,4})|bỏ (?:mã |vị trí )?phòng|đổi phòng|đổi vị trí)\b/iu', $line);
        if ($room === null && ! $clear && ! $campus) {
            return $metadata;
        }
        $previous = VoiceLocation::state($chat);
        $oldCode = $previous['location']['room_code'] ?? $previous['reported'];
        if (! $room && $campus && ! $clear && $previous['reported']) {
            $room = $previous['reported'];
        }
        if (! $room && ! $clear) {
            return $metadata;
        }
        $same = $room && $oldCode && strcasecmp($room, $oldCode) === 0;
        if ($clear || ($oldCode && ! $same)) {
            $metadata['reset_brief'] = true;
        }
        if (isset($metadata['voice_location']['room_id'])) {
            return $metadata;
        }
        if (! $clear && $same && isset($previous['location']['room_id'])) {
            if (! $campus || in_array($previous['location']['room_id'], array_column(
                VoiceLocation::lookup(['room_code' => $room, 'campus' => $campus]), 'room_id'
            ), true)) {
                return $metadata;
            }
            $metadata['reset_brief'] = true;
        }
        if (! $room) {
            $metadata['voice_location'] = ['room_id' => null];
            return $metadata;
        }
        $metadata['reported_room'] = $room;
        $metadata['context_event'] ??= 'room';
        if ($same && ! $clear) {
            $campus ??= $previous['campus'];
        }
        if ($campus) {
            $metadata['reported_campus'] = $campus;
        }
        if (! isset($metadata['source']) && ! $clear && preg_match(self::CONFIRM, $line)) {
            $matches = VoiceLocation::lookup(['room_code' => $room, 'campus' => $campus]);
            if (count($matches) === 1) {
                $metadata['voice_location'] = $matches[0];
            }
        }

        return $metadata;
    }

    public static function inquiry(string $text): ?array
    {
        if (! preg_match(self::INQUIRY, $text) || ! ($code = self::roomMention($text))) {
            return null;
        }
        $campus = preg_match(self::CAMPUS, $text, $match) ? $match[1] : null;
        $matches = VoiceLocation::lookup(['room_code' => $code, 'campus' => $campus]);

        return ['code' => $code, 'matches' => array_column($matches, 'label')];
    }

    public static function reportLine(string $text): string
    {
        // One turn may contain both a lookup and a new symptom. Suppress only
        // the lookup sentence, including when speech recognition omits spaces.
        $sentences = preg_split('/(?<=[?!;])\s*|(?<=\.)\s+|\R+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $text = implode(' ', array_filter($sentences, fn ($part) => ! preg_match(self::INQUIRY, $part)));

        // Remove the denial without discarding a symptom supplied in the same turn.
        $line = preg_replace([self::REJECTED, self::NEGATED], ' ', $text, -1, $removed);
        if ($removed) {
            $line = preg_replace('/^[\s,.:;-]+(?:mà là )?/iu', '', $line);
            if (preg_match('/^(?:(?:mình|tôi|em) )?(?:chưa|không) (?:rõ|biết|nhớ) (?:mã )?phòng[^,.!?]*[.!? ]*$/iu', $line)) {
                return '';
            }
        }

        return trim($line);
    }

    private static function roomMention(string $text): ?string
    {
        // A negated room is never a candidate. Keep a replacement after "mà là ...".
        $text = preg_replace([self::REJECTED, self::NEGATED], ' ', $text);
        preg_match_all('/\b(?:ph[oò]ng(?: h[oọ]c)?|room|l[oớ]p|mà là|đúng là|đổi (?:sang|thành)|sửa lại thành|vị trí|ở)\s+(?:s[oố]\s*)?([a-z]{1,3}[ .-]?\d{2,5}[a-z]?|\d{2,5})\b/iu', $text, $matches);
        if (! $matches[1] && preg_match('/^(?:(?:đính chính|nói nhầm|nhầm rồi|phòng đúng là)[, :]+)?([a-z]{1,2}[ .-]?\d{3,4}[a-z]?)(?: (?:ạ|nhé|mới đúng))?[.! ]*$/iu', trim($text), $single)) {
            $matches[1][] = $single[1];
        }
        preg_match_all('/\b[a-z]{1,2}\d{3,4}[a-z]?\b/iu', $text, $all);
        if (count(array_unique(array_map('strtoupper', $all[0]))) > 1) {
            return null;
        }
        $codes = array_unique(array_map(fn ($value) => strtoupper(preg_replace('/[ .-]/', '', $value)), $matches[1]));
        if (count($codes) !== 1 || (ctype_digit($codes[0]) && ! preg_match('/ph[oò]ng|room|l[oớ]p/iu', $text))) {
            return null;
        }

        return $codes[0];
    }

    public static function place(Conversation $chat): array
    {
        $state = VoiceLocation::state($chat);
        $hint = null;
        if ($state['reported']) {
            $rooms = VoiceLocation::lookup(['room_code' => $state['reported'], 'campus' => $state['campus']]);
            $hint = ['code' => $state['reported'], 'campus' => $state['campus'], 'matches' => array_column($rooms, 'label')];
        }

        return ['location' => $state['location'], 'room_hint' => $hint];
    }

    public static function locationDisplay(array $context): array
    {
        if (isset($context['location']['room_code'])) {
            return ['location_label' => 'Đã xác nhận phòng '.$context['location']['room_code'], 'confirm_room' => null];
        }
        $hint = $context['room_hint'] ?? null;
        if (! $hint) {
            return ['location_label' => null, 'confirm_room' => null];
        }
        $code = $hint['code'];
        $label = match (count($hint['matches'])) {
            0 => 'Chưa tìm thấy phòng '.$code,
            1 => 'Đã nêu phòng '.$code.' · Chờ xác nhận',
            default => 'Phòng '.$code.' · Cần thêm cơ sở',
        };

        return ['location_label' => $label, 'confirm_room' => count($hint['matches']) === 1
            ? ['code' => $code, 'label' => $hint['matches'][0]] : null];
    }
}
