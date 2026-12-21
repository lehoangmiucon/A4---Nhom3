<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\GeminiVoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VoiceController extends Controller
{
    private function checkAccess(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->type === 'assistant'
            && Conversation::inbox()->whereKey($conversation->id)->exists()
            && $conversation->participants()->whereKey($request->user()->id)->exists(), 403);
    }

    public function start(Request $request, Conversation $conversation, GeminiVoice $voice): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        $seconds = max(1, min(3300, config('services.gemini.voice_seconds')));
        $data = $voice->connect($conversation, $seconds, $request->user()->role);
        $session = (string) Str::uuid();
        DB::table('voice_sessions')->insert([
            'id' => $session,
            'conversation_id' => $conversation->id,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addSeconds($seconds + 120),
        ]);

        return response()->json([...$data, 'session' => $session])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Conversation $conversation, string $session): JsonResponse
    {
        $this->checkAccess($request, $conversation);
        $data = $request->validate([
            'turn' => ['required', 'integer', 'min:1', 'max:5000'],
            'input' => ['nullable', 'string', 'required_without:output', 'max:5000'],
            'output' => ['nullable', 'string', 'required_without:input', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $conversation, $session, $data) {
            $query = DB::table('voice_sessions')->where('id', $session)
                ->where('conversation_id', $conversation->id)->where('user_id', $request->user()->id)
                ->where('expires_at', '>', now());
            $call = $query->lockForUpdate()->first();
            abort_unless($call, 403);
            if ($data['turn'] <= $call->last_turn) {
                return;
            }

            foreach (['input' => 'user', 'output' => 'assistant'] as $field => $role) {
                if (trim($data[$field] ?? '') === '') {
                    continue;
                }
                $conversation->messages()->create([
                    'sender_type' => $role,
                    'user_id' => $role === 'user' ? $call->user_id : null,
                    'body' => $data[$field],
                    'metadata' => ['source' => 'voice', 'turn' => $data['turn']],
                ]);
            }
            $query->update(['last_turn' => $data['turn']]);
            $conversation->touch();
            $conversation->participants()->updateExistingPivot($call->user_id, ['last_read_at' => now()]);
        });

        return response()->json(['saved' => true]);
    }
}
