<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileVoiceSessionCurrent
{
    public const TOKEN_KEY = 'mobile_voice_token_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has(self::TOKEN_KEY)
            || ($request->isMethod('post') && $request->routeIs('mobile.voice-session'))) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $user = $guard->user();
        $token = $user?->tokens()->find($request->session()->get(self::TOKEN_KEY));
        $expiration = config('sanctum.expiration');
        if (! $token || $user->is_deleted || ! $user->email_verified_at
            || $token->expires_at?->isPast()
            || ($expiration && ! $token->created_at->gt(now()->subMinutes($expiration)))) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw new AuthenticationException('Unauthenticated.', ['web']);
        }

        return $next($request);
    }
}
