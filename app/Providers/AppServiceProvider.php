<?php

namespace App\Providers;

use App\Models\Building;
use App\Models\Category;
use App\Models\Equipment;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\TicketAiReview;
use App\Models\TicketSchedule;
use App\Models\User;
use App\Contracts\ChatAssistant;
use App\Observers\ActivityLogObserver;
use App\Services\UnavailableChatAssistant;
use App\Services\OpenAiChatAssistant;
use App\Services\GeminiChatAssistant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ChatAssistant::class, fn () => match (config('services.chat_assistant', 'gemini')) {
            'openai' => app(OpenAiChatAssistant::class),
            'gemini' => app(GeminiChatAssistant::class),
            default => app(UnavailableChatAssistant::class),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('account-password', static fn (Request $request) => Limit::perMinute(5)
            ->by((string) $request->user()->getAuthIdentifier()));

        foreach ([
            User::class,
            Category::class,
            Building::class,
            Room::class,
            Equipment::class,
            Ticket::class,
            TicketSchedule::class,
            TicketAiReview::class,
        ] as $model) {
            $model::observe(ActivityLogObserver::class);
        }
    }
}
