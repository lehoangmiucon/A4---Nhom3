<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class OpenAiChatAssistant implements \App\Contracts\ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $context = [], ?UploadedFile $image = null): array
    {
        $key = trim((string) config('services.openai.key'));
        if ($key === '') {
            return AssistantReply::unavailable($user, 'Trợ lý tạm thời chưa sẵn sàng.');
        }

        $monthKey = 'helpdesk-ai-spend-'.now()->format('Ym');
        $budget = max(1, (float) config('services.openai.monthly_budget_usd', 7));
        if ((float) Cache::get($monthKey, 0) >= $budget) {
            return AssistantReply::unavailable($user, 'Trợ lý đã hết hạn mức trong tháng.');
        }

        $answer = new AssistantReply($user, $context);
        $messages = [['role' => 'system', 'content' => $answer->instructions()]];
        foreach ($context['history'] ?? [] as $entry) {
            $messages[] = ['role' => $entry['role'], 'content' => $entry['text']];
        }

        $content = [['type' => 'text', 'text' => $answer->input($message)]];
        if ($image) {
            $mime = $image->getMimeType() ?: 'image/jpeg';
            $base64 = base64_encode((string) file_get_contents($image->getRealPath()));
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64}", 'detail' => 'high']];
        }
        $messages[] = ['role' => 'user', 'content' => count($content) === 1 ? $content[0]['text'] : $content];

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(max(5, (int) config('services.openai.timeout', 25)))
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-5.4-mini'),
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object'],
                    'max_completion_tokens' => max(100, (int) config('services.openai.max_output_tokens', 500)),
                ]);
            $response->throw();
            $usage = $response->json('usage', []);
            $cost = ((int) ($usage['prompt_tokens'] ?? 0) * 0.75
                + (int) ($usage['completion_tokens'] ?? 0) * 4.5) / 1_000_000;
            if ($cost > 0) {
                Cache::lock($monthKey.'-lock', 5)->block(2, function () use ($monthKey, $cost): void {
                    Cache::put($monthKey, (float) Cache::get($monthKey, 0) + $cost, now()->endOfMonth());
                });
            }
            if (! $response->successful() || filled($response->json('choices.0.message.refusal'))
                || $response->json('choices.0.finish_reason', 'stop') !== 'stop') {
                return AssistantReply::unavailable($user);
            }
            return $answer->parse($response->json('choices.0.message.content'));
        } catch (ConnectionException $exception) {
            Log::warning('Helpdesk OpenAI connection failed.', ['exception' => $exception::class]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();
            Log::warning('Helpdesk OpenAI rejected the request.', ['status' => $status]);
            if ($status === 429) {
                return AssistantReply::unavailable($user, 'Trợ lý đang quá tải hoặc hết hạn mức.');
            }
        } catch (\Throwable $exception) {
            Log::warning('Helpdesk OpenAI request failed.', ['exception' => $exception::class]);
        }

        return AssistantReply::unavailable($user);
    }
}
