<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureMobileVoiceSessionCurrent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class MobileVoiceSessionController extends Controller
{
    public function show(Request $request): \Illuminate\View\View
    {
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer', 'min:1'],
            'theme' => ['nullable', 'in:light,dark'],
        ]);
        $conversationId = isset($data['conversation_id']) ? (int) $data['conversation_id'] : null;
        if ($conversationId !== null) {
            \App\Models\Conversation::assistantOf($request->user()->id)->findOrFail($conversationId);
        }

        return view('chat.index', [
            'mobileVoice' => true,
            'voiceTheme' => $data['theme'] ?? 'light',
            'voiceConversationId' => $conversationId,
        ]);
    }

    public function store(Request $request): Response
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        abort_unless($request->bearerToken()
            && $token instanceof PersonalAccessToken
            && $token->can('*')
            && $user->email_verified_at, 403);

        $guard = Auth::guard('web');
        $guard->login($user);
        $request->session()->put(EnsureMobileVoiceSessionCurrent::TOKEN_KEY, $token->getKey());
        if ($user->role === 'staff') {
            $request->session()->put('staff_password_hash', $guard->hashPasswordForCookie($user->getAuthPassword()));
        }

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
