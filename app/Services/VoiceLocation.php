<?php

namespace App\Services;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Conversation;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class VoiceLocation
{
    private const PAGE_SIZE = 8;

    private static function rooms(): Builder
    {
        return Room::query()->select(['id', 'code', 'name', 'building_id', 'floor'])
            ->whereHas('building.campus', fn ($query) => $query->where('is_active', true))
            ->with(['building:id,code,name,campus_id', 'building.campus:id,code,name']);
    }

    private static function describe(Room $room): array
    {
        return [
            'room_id' => $room->id,
            'room_code' => $room->code,
            'room_name' => $room->name,
            'building' => $room->building->name,
            'campus' => $room->building->campus->name,
            'floor' => $room->floor,
            'label' => $room->locationLabel().' · Phòng '.$room->code,
        ];
    }

    private static function key(string $value): string
    {
        $value = Str::lower(Str::ascii(trim($value), 'vi'));
        $value = preg_replace('/^(?:(?:co so|campus|cs(?=\s*\d))\s*(?:so\s+)?|(?:toa nha|toa|day|phong)\s*)/', '', $value);
        return preg_replace('/[^a-z0-9]/', '', $value);
    }

    private static function matches(?string $spoken, string $name, string $code): bool
    {
        if (blank($spoken)) {
            return true;
        }
        $key = self::key($spoken);
        $options = [self::key($name), self::key($code)];
        return $key !== '' && (in_array($key, $options, true)
            || (isset(self::DIGITS[$key]) && in_array(self::DIGITS[$key], $options, true)));
    }

    private const DIGITS = [
        'khong' => '0', 'zero' => '0', 'mot' => '1', 'one' => '1', 'hai' => '2', 'two' => '2',
        'ba' => '3', 'three' => '3', 'bon' => '4', 'four' => '4', 'nam' => '5', 'five' => '5',
        'sau' => '6', 'six' => '6', 'bay' => '7', 'seven' => '7', 'tam' => '8', 'eight' => '8',
        'chin' => '9', 'nine' => '9',
    ];

    private static function compactCode(string $code): string
    {
        // Keep leading zeros when the voice model spells out individual digits.
        $words = preg_split('/[\s.\-]+/u', Str::lower(Str::ascii($code, 'vi')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) > 1 && $words[0] === 'hat') {
            $words[0] = 'h';
        }
        return strtoupper(implode('', array_map(fn ($word) => self::DIGITS[$word] ?? $word, $words)));
    }

    public static function directory(array $data): array
    {
        $mode = $data['mode'] ?? 'list';
        $page = (int) ($data['page'] ?? 1);
        if ($mode === 'campuses') {
            // Building's global scope limits staff and admins to their accessible campuses.
            $campuses = Campus::query()->where('is_active', true)->whereHas('buildings')
                ->orderBy('name')->orderBy('id')
                ->paginate(self::PAGE_SIZE, ['name'], 'page', $page);
            return self::page($campuses->pluck('name')->all(), $campuses->total(), $page);
        }

        $campuses = Campus::query()->where('is_active', true)->whereHas('buildings')
            ->get(['id', 'name', 'code'])
            ->filter(fn (Campus $campus) => self::matches($data['campus'], $campus->name, $campus->code));
        $buildings = Building::query()->whereIn('campus_id', $campuses->modelKeys());
        if ($mode === 'buildings') {
            $names = $buildings->orderBy('name')->orderBy('id')
                ->paginate(self::PAGE_SIZE, ['name'], 'page', $page);
            return self::page($names->pluck('name')->all(), $names->total(), $page);
        }

        $buildingIds = filled($data['building'] ?? null)
            ? $buildings->get(['id', 'name', 'code'])
                ->filter(fn (Building $building) => self::matches($data['building'], $building->name, $building->code))
                ->modelKeys()
            : $buildings->select('id');

        if ($mode === 'floors') {
            $floors = Room::query()->whereIn('building_id', $buildingIds)
                ->whereNotNull('floor')->distinct()->orderBy('floor')->pluck('floor');
            $labels = $floors->forPage($page, self::PAGE_SIZE)->values()
                ->map(fn ($floor) => (int) $floor === 0 ? 'Tầng trệt' : 'Tầng '.$floor)->all();
            return self::page($labels, $floors->count(), $page);
        }

        $rooms = self::rooms()->whereIn('building_id', $buildingIds)
            ->when(isset($data['floor']), fn ($query) => $query->where('floor', $data['floor']))
            ->orderBy('code')->orderBy('id')->paginate(self::PAGE_SIZE, ['*'], 'page', $page);
        $items = $rooms->getCollection()->map(fn (Room $room) => self::describe($room))->all();
        return self::page($items, $rooms->total(), $page, 'rooms');
    }

    private static function page(array $items, int $total, int $page, string $key = 'items'): array
    {
        return [
            $key => $items,
            'page' => $page,
            'total' => $total,
            'more' => $page < 1000 && $page * self::PAGE_SIZE < $total,
        ];
    }

    public static function lookup(array $data): array
    {
        $spoken = Str::squish($data['room_code']);
        $code = preg_replace('/^phòng\s+/iu', '', $spoken);
        $compact = self::compactCode($code);
        if ($compact === '') {
            return [];
        }
        $rooms = self::rooms()->where(function ($query) use ($compact, $spoken, $code) {
            $query->whereRaw("UPPER(REPLACE(REPLACE(REPLACE(code, ' ', ''), '-', ''), '.', '')) = ?", [$compact])
                ->orWhere('code', $code)->orWhereIn('name', [$spoken, $code, 'Phòng '.$code]);
        })->when(isset($data['floor']), fn ($query) => $query->where('floor', $data['floor']))
            ->orderBy('id')->lazyById(100);

        return $rooms->filter(function (Room $room) use ($data) {
            $building = $room->building;
            $campus = $building?->campus;
            return $campus
                && self::matches($data['campus'] ?? null, $campus->name, $campus->code)
                && self::matches($data['building'] ?? null, $building->name, $building->code);
        })->take(6)->map(fn (Room $room) => self::describe($room))->values()->all();
    }

    public static function snapshot(?int $id): array
    {
        $room = $id ? self::rooms()->find($id) : null;
        return $room?->building?->campus ? self::describe($room) : ['room_id' => null];
    }

    // A newer reported code supersedes the old selection but is not confirmation.
    public static function state(Conversation $chat): array
    {
        $metadata = $chat->messages()->where(fn ($q) => $q->whereNotNull('metadata->voice_location')
            ->orWhereNotNull('metadata->reported_room'))->latest('id')->first(['metadata'])?->metadata;
        $saved = $metadata['voice_location'] ?? null;
        if (! $saved || (! isset($saved['room_id']) && isset($metadata['reported_room']))) {
            return [
                'location' => null,
                'reported' => $metadata['reported_room'] ?? null,
                'campus' => $metadata['reported_campus'] ?? null,
            ];
        }
        $fresh = self::snapshot($saved['room_id']);
        // JSON object keys may be reordered by the database.
        return ['location' => $fresh == $saved ? $fresh : ['room_id' => null], 'reported' => null, 'campus' => null];
    }
}
