<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\AiChatSessions;
use App\Services\AssistantContext;
use App\Services\GeminiVoice;
use App\Services\VoiceLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VoiceController extends Controller
{
    private const BRIEF_RULES = [
        'brief' => ['sometimes', 'array:title,description,summary,category_id,room_code,building,campus'],
        'brief.summary' => ['nullable', 'string', 'max:360'],
        'brief.title' => ['nullable', 'string', 'max:180'],
        'brief.description' => ['nullable', 'string', 'max:1600'],
        'brief.category_id' => ['nullable', 'integer', 'min:1'],
        'brief.room_code' => ['nullable', 'string', 'max:64'],
        'brief.building' => ['nullable', 'string', 'max:120'],
        'brief.campus' => ['nullable', 'string', 'max:120'],
    ];

    private function checkAccess(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->type === 'assistant'
            && $conversation->status === 'ACTIVE'
            && Conversation::assistantOf($request->user()->id)->whereKey($conversation->id)->exists(), 403);
    }

    public function start(Request $request, Conversation $conversation, GeminiVoice $voice): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        $seconds = max(1, min(3300, config('services.gemini.voice_seconds')));
        $data = $voice->connect($conversation, $seconds, $request->user()->role);
        $session = (string) Str::uuid();
        DB::transaction(function () use ($conversation, $request, $session, $seconds) {
            $chat = AiChatSessions::lockActive($conversation->id, $request->user()->id);
            AiChatSessions::record($chat, '');
            DB::table('voice_sessions')->insert([
                'id' => $session,
                'conversation_id' => $conversation->id,
                'user_id' => $request->user()->id,
                'expires_at' => now()->addSeconds($seconds + 120),
            ]);
        });

        return response()->json([...$data, 'session' => $session])
            ->header('Cache-Control', 'private, no-store');
    }

    public function rooms(Request $request, Conversation $conversation, string $session): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        abort_unless(DB::table('voice_sessions')->where('id', $session)
            ->where('conversation_id', $conversation->id)->where('user_id', $request->user()->id)
            ->where('expires_at', '>', now())->exists(), 403);
        $data = $request->validate([
            'mode' => ['sometimes', 'string', 'in:lookup,list,campuses,buildings,floors'],
            'room_code' => ['required_unless:mode,list,campuses,buildings,floors', 'nullable', 'string', 'max:120'],
            'campus' => ['required_if:mode,list,buildings,floors', 'nullable', 'string', 'max:120'],
            'building' => ['nullable', 'string', 'max:120'],
            'floor' => ['nullable', 'integer', 'min:0', 'max:99'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $result = ($data['mode'] ?? 'lookup') === 'lookup'
            ? ['rooms' => VoiceLocation::lookup($data)]
            : VoiceLocation::directory($data);
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function end(Request $request, Conversation $conversation, string $session): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        $data = $request->validate([
            'confirmed_room_id' => ['nullable', 'integer', 'min:1'],
            ...self::BRIEF_RULES,
        ]);
        $briefSaved = DB::transaction(function () use ($request, $conversation, $session, $data): bool {
            $chat = AiChatSessions::lockActive($conversation->id, $request->user()->id);
            $ended = DB::table('voice_sessions')->where('id', $session)->where('conversation_id', $chat->id)
                ->where('user_id', $request->user()->id)->where('expires_at', '>', now())->update(['expires_at' => now()]);
            if (! $ended) {
                return false;
            }
            AiChatSessions::record($chat, '');
            // A room confirmation or updated handoff may arrive after the final transcript.
            $updates = [];
            if (array_key_exists('confirmed_room_id', $data)) {
                $updates['voice_location'] = VoiceLocation::snapshot($data['confirmed_room_id']);
            }
            if (filled($data['brief']['description'] ?? null)) {
                $updates['voice_brief'] = $data['brief'];
            }
            if (! $updates) {
                return false;
            }
            $message = $chat->messages()->where('metadata->voice_session', $session)->latest('id')->first();
            if (! $message) {
                return false;
            }
            $message->update(['metadata' => [...$message->metadata, ...$updates]]);
            return isset($updates['voice_brief']);
        });
        return response()->json(['ended' => true, 'brief_saved' => $briefSaved]);
    }

    public function store(Request $request, Conversation $conversation, string $session): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        $data = $request->validate([
            'turn' => ['required', 'integer', 'min:1', 'max:5000'],
            'confirmed_room_id' => ['nullable', 'integer', 'min:1'],
            'input' => ['nullable', 'string', 'required_without:output', 'max:5000'],
            'output' => ['nullable', 'string', 'required_without:input', 'max:5000'],
            ...self::BRIEF_RULES,
        ]);

        $changes = DB::transaction(function () use ($request, $conversation, $session, $data): array {
            $conversation = AiChatSessions::lockActive($conversation->id, $request->user()->id);
            $query = DB::table('voice_sessions')->where('id', $session)
                ->where('conversation_id', $conversation->id)->where('user_id', $request->user()->id)
                ->where('expires_at', '>', now());
            $call = $query->lockForUpdate()->first();
            abort_unless($call, 403);
            // Retry keys are scoped to one call. Preserve the original payload
            // identity even if /end later updates the last message's notes.
            $payload = $data;
            ksort($payload);
            if (isset($payload['brief'])) {
                ksort($payload['brief']);
            }
            $digest = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            if ($data['turn'] <= $call->last_turn) {
                $saved = $conversation->messages()->where('metadata->voice_session', $session)
                    ->where('metadata->turn', $data['turn'])->oldest('id')->get(['metadata', 'sender_type', 'body']);
                $original = $saved->first()?->metadata;
                abort_unless($original, 409, 'Không thể khôi phục lượt thoại này.');
                $same = isset($original['request_digest'])
                    ? hash_equals($original['request_digest'], $digest)
                    : $saved->pluck('body', 'sender_type')->all() === array_filter([
                        'user' => $data['input'] ?? null, 'assistant' => $data['output'] ?? null,
                    ], fn ($body) => filled($body));
                abort_unless($same, 409, 'Lượt thoại này đã được lưu với nội dung khác.');
                return $this->contextChanges($original);
            }

            $metadata = ['source' => 'voice', 'turn' => $data['turn'], 'voice_session' => $session, 'request_digest' => $digest];
            if (array_key_exists('confirmed_room_id', $data)) {
                $metadata['voice_location'] = VoiceLocation::snapshot($data['confirmed_room_id']);
            }
            if (! empty($data['brief'])) {
                $metadata['voice_brief'] = $data['brief'];
            }
            if (filled($data['input'] ?? null)) {
                $metadata = AssistantContext::annotate($conversation, $data['input'], $metadata);
            }
            $changes = $this->contextChanges($metadata);
            foreach (['input' => 'user', 'output' => 'assistant'] as $field => $role) {
                if (trim($data[$field] ?? '') === '') {
                    continue;
                }
                $conversation->messages()->create([
                    'sender_type' => $role,
                    'user_id' => $role === 'user' ? $call->user_id : null,
                    'body' => $data[$field],
                    'metadata' => $metadata,
                ]);
                $metadata = ['source' => 'voice', 'turn' => $data['turn'], 'voice_session' => $session];
            }
            $query->update(['last_turn' => $data['turn']]);
            AiChatSessions::record($conversation, $data['input'] ?? '', true);
            $conversation->participants()->updateExistingPivot($call->user_id, ['last_read_at' => now()]);
            return $changes;
        });

        return response()->json(['saved' => true, ...$changes]);
    }

    private function contextChanges(array $metadata): array
    {
        return [
            'reset_brief' => isset($metadata['reset_brief']) && empty($metadata['voice_brief']),
            'reset_location' => ! isset($metadata['voice_location']['room_id'])
                && (isset($metadata['voice_location']) || isset($metadata['reported_room'])),
            'new_issue' => ($metadata['context_event'] ?? null) === 'restart',
        ];
    }
}
