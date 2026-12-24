<?php

namespace App\Services;

use App\Contracts\ChatAssistant;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiChatAssistant implements ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $context = [], ?UploadedFile $image = null): array
    {
        $key = trim((string) config('services.gemini.key'));
        if ($key === '') {
            return AssistantReply::unavailable($user, 'Trợ lý tạm thời chưa sẵn sàng.');
        }

        $answer = new AssistantReply($user, $context);
        $contents = [];
        foreach ($context['history'] ?? [] as $entry) {
            $contents[] = [
                'role' => $entry['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $entry['text']]],
            ];
        }

        $parts = [['text' => $answer->input($message)]];
        if ($image) {
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $image->getMimeType() ?: 'image/jpeg',
                    'data' => base64_encode((string) file_get_contents($image->getRealPath())),
                ],
            ];
        }
        $contents[] = ['role' => 'user', 'parts' => $parts];

        try {
            $model = rawurlencode((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(max(5, (int) config('services.gemini.timeout', 25)))
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $answer->instructions()]]],
                    'contents' => $contents,
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'maxOutputTokens' => max(100, (int) config('services.gemini.max_output_tokens', 500)),
                    ],
                ]);
            $response->throw();
            if (! $response->successful() || filled($response->json('promptFeedback.blockReason'))
                || $response->json('candidates.0.finishReason', 'STOP') !== 'STOP') {
                return AssistantReply::unavailable($user);
            }

            $parts = $response->json('candidates.0.content.parts', []);
            $text = '';
            foreach ($parts as $part) {
                if (empty($part['thought']) && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }

            return $answer->parse($text);
        } catch (ConnectionException $exception) {
            Log::warning('Helpdesk Gemini connection failed.', ['exception' => $exception::class]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();
            Log::warning('Helpdesk Gemini rejected the request.', ['status' => $status]);
            if ($status === 429) {
                return AssistantReply::unavailable($user, 'Trợ lý đang quá tải hoặc hết hạn mức.');
            }
        } catch (\Throwable $exception) {
            Log::warning('Helpdesk Gemini request failed.', ['exception' => $exception::class]);
        }

        return AssistantReply::unavailable($user);
    }
}
