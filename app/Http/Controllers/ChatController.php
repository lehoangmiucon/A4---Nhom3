<?php

namespace App\Http\Controllers;

use App\Contracts\ChatAssistant;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatConversationService;
use App\Services\FcmPush;
use App\Notifications\ChatActivity;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $conversations = Conversation::query()
            ->whereHas('participants', fn ($query) => $query->whereKey($user->id)
                ->where(function ($visible): void {
                    $visible->whereNull('conversation_user.hidden_through_message_id')
                        ->orWhereExists(fn ($newer) => $newer->selectRaw('1')->from('chat_messages')
                            ->whereColumn('chat_messages.conversation_id', 'conversations.id')
                            ->whereColumn('chat_messages.id', '>', 'conversation_user.hidden_through_message_id'));
                }))
            ->whereNull('ticket_id')
            ->where('type', '!=', 'ticket')
            ->with([
                'participants:id,name,email,phone,role,avatar_path',
                'creator:id,name,role',
                'ticket:id,ticket_number,title',
                'lastMessage.sender:id,name,role',
            ])
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->values();
        $unreadCounts = $this->unreadCountsFor($user, $conversations->modelKeys());
        $conversations = $conversations
            ->map(fn (Conversation $conversation) => $this->conversationData(
                $conversation,
                $user,
                (int) ($unreadCounts[$conversation->id] ?? 0),
            ));

        return response()->json(['data' => $conversations]);
    }

    public function destroy(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);
        $conversation->participants()->updateExistingPivot($request->user()->id, [
            'hidden_through_message_id' => (int) ($conversation->messages()->max('id') ?? 0),
        ]);

        return response()->json(['message' => 'Đã xóa cuộc trò chuyện khỏi danh sách của bạn.']);
    }

    public function contacts(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'staff'], true), 403, 'Bạn không có quyền tìm kiếm người dùng.');
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);
        $query = trim($validated['q']);
        $phoneQuery = str_replace([' ', '-', '+', '(', ')'], '', $query);
        $accessibleCampusIds = $request->user()->accessibleCampusIds()->map(fn ($id) => (int) $id)->all();

        $contacts = User::query()
            ->where('id', '!=', $request->user()->id)
            ->where('is_deleted', false)
            ->whereNotNull('email_verified_at')
            ->where(function ($scope) use ($accessibleCampusIds): void {
                $scope->whereNotIn('role', ['admin', 'staff']);
                if ($accessibleCampusIds !== []) {
                    $scope->orWhere(function ($managers) use ($accessibleCampusIds): void {
                        $managers->whereIn('role', ['admin', 'staff'])
                            ->whereHas('campuses', fn ($campuses) => $campuses
                                ->where('campuses.is_active', true)
                                ->whereIn('campuses.id', $accessibleCampusIds));
                    });
                }
            })
            ->where(function ($builder) use ($query, $phoneQuery): void {
                $builder->where('name', 'like', '%'.$query.'%')
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%'.mb_strtolower($query).'%']);
                if ($phoneQuery !== '') {
                    $builder->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?",
                        ['%'.$phoneQuery.'%'],
                    );
                }
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'email', 'phone', 'role', 'avatar_path']);

        return response()->json(['data' => $contacts]);
    }

    public function startDirect(Request $request, ChatConversationService $conversations): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'staff'], true), 403, 'Bạn không có quyền bắt đầu cuộc trò chuyện riêng.');
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $user = $request->user();
        $other = User::query()->whereKey($data['user_id'])
            ->where('is_deleted', false)
            ->whereNotNull('email_verified_at')
            ->firstOrFail();

        if ((int) $user->id === (int) $other->id) {
            throw ValidationException::withMessages(['user_id' => 'Chọn một người khác để bắt đầu trò chuyện.']);
        }

        if (in_array($other->role, ['admin', 'staff'], true)) {
            abort_unless(
                $other->campuses()
                    ->where('campuses.is_active', true)
                    ->whereIn('campuses.id', $user->accessibleCampusIds())
                    ->exists(),
                403,
                'Bạn chỉ có thể tìm nhân viên đang hoạt động tại cơ sở mình được cấp quyền.',
            );
        }

        $conversation = in_array($other->role, ['student', 'teacher'], true)
            ? $conversations->supportForStudent($other, [$user->id])
            : $conversations->directBetween($user, $other);

        return response()->json([
            'message' => 'Cuộc trò chuyện đã sẵn sàng.',
            'data' => $this->loadConversation($conversation, $user),
        ], 201);
    }

    public function startSupport(Request $request, ChatConversationService $conversations): JsonResponse
    {
        abort_unless(
            ! in_array($request->user()->role, ['admin', 'staff'], true),
            403,
            'Cuộc trò chuyện hỗ trợ dành cho người báo sự cố.',
        );

        $conversation = $conversations->supportForStudent($request->user());

        return response()->json([
            'message' => 'Đã mở cuộc trò chuyện với bộ phận hỗ trợ.',
            'data' => $this->loadConversation($conversation, $request->user()),
        ], 200);
    }

    public function startAssistant(Request $request): JsonResponse
    {
        $user = $request->user();
        $conversation = DB::transaction(function () use ($user): Conversation {
            $existing = Conversation::query()
                ->where('type', 'assistant')
                ->whereHas('participants', fn ($query) => $query->whereKey($user->id))
                ->first();

            if ($existing) {
                return $existing;
            }

            $conversation = Conversation::create([
                'type' => 'assistant',
                'created_by_id' => $user->id,
            ]);
            $conversation->participants()->attach($user->id);

            return $conversation;
        });

        return response()->json([
            'message' => 'Cuộc trò chuyện với Trợ lý Helpdesk đã sẵn sàng.',
            'data' => $this->loadConversation($conversation, $user),
        ], 201);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);
        $data = $request->validate(['after_id' => ['nullable', 'integer', 'min:0']]);
        $messages = $conversation->messages()
            ->with('sender:id,name,role')
            ->when(($data['after_id'] ?? 0) > 0, fn ($query) => $query->where('id', '>', $data['after_id']))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (ChatMessage $message) => $this->messageData($message));

        $conversation->participants()->updateExistingPivot($request->user()->id, ['last_read_at' => now()]);

        return response()->json(['data' => $messages]);
    }

    public function messageImage(Request $request, ChatMessage $message)
    {
        $conversation = $message->conversation;
        $this->authorizeParticipant($request, $conversation);
        $path = (string) ($message->metadata['image_path'] ?? '');
        abort_if($path === '' || ! Storage::disk('local')->exists($path), 404, 'Không tìm thấy ảnh đính kèm.');

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation, ChatAssistant $assistant): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $body = trim((string) ($data['body'] ?? ''));
        $image = $request->file('image');
        if ($body === '' && ! $image) {
            throw ValidationException::withMessages(['body' => 'Nhập tin nhắn hoặc chọn ảnh trước khi gửi.']);
        }
        if ($conversation->type === 'assistant') {
            $limitKey = 'helpdesk-ai-user:'.$request->user()->id;
            if (RateLimiter::tooManyAttempts($limitKey, 12)) {
                abort(429, 'Bạn đã gửi nhiều câu hỏi trong thời gian ngắn. Vui lòng chờ một phút rồi thử lại.');
            }
            RateLimiter::hit($limitKey, 60);
        }

        $history = $conversation->messages()
            ->whereIn('sender_type', ['user', 'assistant'])
            ->latest('id')->limit(8)->get()->reverse()
            ->map(fn (ChatMessage $item) => [
                'role' => $item->sender_type === 'assistant' ? 'assistant' : 'user',
                'content' => $item->body,
            ])->values()->all();
        $metadata = [];
        if ($image) $metadata['image_path'] = $image->store('chat/'.$conversation->id, 'local');

        $message = $conversation->messages()->create([
            'user_id' => $request->user()->id,
            'sender_type' => 'user',
            'body' => $body !== '' ? $body : 'Đã gửi ảnh đính kèm.',
            'metadata' => $metadata ?: null,
        ]);
        $conversation->touch();
        $result = ['data' => $this->messageData($message->load('sender:id,name,role'))];

        if ($conversation->type !== 'assistant') {
            $recipients = $conversation->participants()->where('users.id', '!=', $request->user()->id)->get();
            foreach ($recipients as $recipient) {
                Notification::send($recipient, new ChatActivity([
                    'title' => 'Tin nhắn từ '.$request->user()->name,
                    'message' => mb_substr($body, 0, 200),
                    'conversation_id' => $conversation->id,
                    'type' => 'chat',
                ]));
                app(FcmPush::class)->sendToUser(
                    (int) $recipient->id,
                    'Tin nhắn từ '.$request->user()->name,
                    $request->user()->name.': '.$body,
                    ['type' => 'chat', 'conversation_id' => (string) $conversation->id],
                );
            }
        }

        if ($conversation->type === 'assistant') {
            $aiResult = $assistant->reply($request->user(), $conversation, $body, $history, $image);
            $reply = trim((string) ($aiResult['body'] ?? ''));
            if ($reply !== '') {
                $assistantMessage = $conversation->messages()->create([
                    'sender_type' => 'assistant',
                    'body' => $reply,
                    'metadata' => $aiResult['metadata'] ?? null,
                ]);
                $conversation->touch();
                $result['assistant'] = $this->messageData($assistantMessage);
            }
        }

        return response()->json(['message' => 'Đã gửi tin nhắn.', ...$result], 201);
    }

    private function authorizeParticipant(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->ticket_id === null && $conversation->type !== 'ticket', 404, 'Cuộc trò chuyện gắn với phiếu không khả dụng trong Tin nhắn.');
        abort_unless(
            $conversation->participants()->whereKey($request->user()->id)->exists(),
            403,
            'Bạn không thuộc cuộc trò chuyện này.',
        );
    }

    private function loadConversation(Conversation $conversation, User $user): array
    {
        $conversation->participants()->updateExistingPivot($user->id, ['hidden_through_message_id' => null]);
        return $this->conversationData(
            $conversation->load([
                'participants:id,name,email,phone,role,avatar_path',
            'creator:id,name,role',
                'ticket:id,ticket_number,title',
                'lastMessage.sender:id,name,role',
            ]),
            $user,
        );
    }

    private function conversationData(Conversation $conversation, User $user, ?int $unreadCount = null): array
    {
        $participants = $conversation->participants
            ->where('id', '!=', $user->id)
            ->values()
            ->map(fn (User $participant) => $participant->only('id', 'name', 'email', 'phone', 'role', 'avatar_url'));
        $last = $conversation->lastMessage;
        $unreadCount ??= (int) ($this->unreadCountsFor($user, [$conversation->id])[$conversation->id] ?? 0);

        return [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'title' => match ($conversation->type) {
                'assistant' => 'Trợ lý Helpdesk',
                'support' => in_array($user->role, ['admin', 'staff'], true)
                    ? ($conversation->creator?->name ?? 'Hỗ trợ sinh viên')
                    : 'Hỗ trợ Helpdesk',
                default => $conversation->ticket?->ticket_number ?? $participants->first()['name'] ?? 'Cuộc trò chuyện',
            },
            'participants' => $participants,
            'ticket' => $conversation->ticket?->only('id', 'ticket_number', 'title'),
            'last_message' => $last ? $this->messageData($last) : null,
            'unread_count' => $unreadCount,
            'updated_at' => $conversation->updated_at,
        ];
    }

    private function unreadCountsFor(User $user, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return DB::table('chat_messages as messages')
            ->join('conversation_user as participants', 'participants.conversation_id', '=', 'messages.conversation_id')
            ->where('participants.user_id', $user->id)
            ->whereIn('messages.conversation_id', $conversationIds)
            ->where(fn ($query) => $query->whereNull('participants.hidden_through_message_id')
                ->orWhereColumn('messages.id', '>', 'participants.hidden_through_message_id'))
            ->where(function ($query) use ($user): void {
                $query->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id);
            })
            ->where(function ($query): void {
                $query->whereNull('participants.last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'participants.last_read_at');
            })
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, COUNT(*) as unread_count')
            ->pluck('unread_count', 'conversation_id')
            ->all();
    }

    private function messageData(ChatMessage $message): array
    {
        $metadata = $message->metadata ?? [];
        $body = $message->body;
        if ($message->sender_type === 'assistant' && $this->claimsTicketCreated($body)) {
            $body = 'Trợ lý chưa gửi phiếu. Người báo sự cố cần xác nhận gửi trên biểu mẫu; quản lý có thể kiểm tra phiếu trong danh sách sau khi được gửi.';
        }
        if (! empty($metadata['image_path'])) {
            unset($metadata['image_path']);
            $metadata['image_url'] = url('/api/chat/messages/'.$message->id.'/image');
        }

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'user_id' => $message->user_id,
            'sender_type' => $message->sender_type,
            'sender' => $message->sender?->only('id', 'name', 'role'),
            'body' => $body,
            'metadata' => $metadata,
            'created_at' => $message->created_at,
        ];
    }

    private function claimsTicketCreated(string $body): bool
    {
        return (bool) preg_match(
            '/(?:\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b.{0,35}\b(?:phiếu|ticket|sự cố|yêu cầu)\b|\b(?:phiếu|ticket|sự cố|yêu cầu)\b.{0,40}\b(?:đã|vừa)\s+(?:được\s+)?(?:gửi|tạo|lập|ghi nhận|tiếp nhận|phân công|chuyển|báo)\b)/iu',
            $body,
        );
    }
}
