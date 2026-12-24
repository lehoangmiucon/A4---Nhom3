<?php

namespace App\Http\Controllers;

use App\Services\Knowledge\KnowledgeChat;

use App\Services\AiChatSessions;
use App\Contracts\ChatAssistant;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ChatConversationService;
use App\Services\FcmPush;
use App\Services\AssistantContext;
use App\Services\AssistantLocation;
use App\Services\AssistantReply;
use App\Services\IncidentBrief;
use App\Services\VoiceLocation;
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
        $conversations = Conversation::inbox()->where('type', '!=', 'assistant')
            ->whereHas('participants', fn ($query) => $query->whereKey($user->id)
                ->where(function ($visible): void {
                    $visible->whereNull('conversation_user.hidden_through_message_id')
                        ->orWhereExists(fn ($newer) => $newer->selectRaw('1')->from('chat_messages')
                            ->whereColumn('chat_messages.conversation_id', 'conversations.id')
                            ->whereColumn('chat_messages.id', '>', 'conversation_user.hidden_through_message_id'));
                }))
            ->with([
                'participants:id,name,email,phone,role,avatar_path',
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
        if ($conversation->type === 'assistant') {
            AiChatSessions::remove($conversation->id, $request->user()->id);
            return response()->json(['deleted' => true]);
        }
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

        $conversation = $conversations->directBetween($user, $other);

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

        $user = $request->user();
        $ticket = Ticket::query()->with('assignee')
            ->where('reporter_id', $user->id)
            ->whereIn('status', ['assigned', 'in_progress', 'resolved'])
            ->whereHas('assignee', fn ($staff) => $staff->where('role', 'staff')->where('is_deleted', false))
            ->latest('updated_at')->latest('id')->first();
        abort_unless($ticket?->assignee, 422, 'Bạn chưa có phiếu đang xử lý được phân công cho nhân viên.');
        $conversation = $conversations->syncTicketAssignment($ticket, $ticket->assignee);
        abort_unless($conversation, 422, 'Không thể mở cuộc trò chuyện cho phiếu này.');

        return response()->json([
            'message' => 'Đã mở cuộc trò chuyện riêng với nhân viên xử lý.',
            'data' => $this->loadConversation($conversation, $user),
        ], 200);
    }

    public function draft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ai_conversation_id' => ['required_without:voice_session', 'integer', 'min:1'],
            'voice_session' => ['required_without:ai_conversation_id', 'uuid'],
        ]);
        $owner = $request->user()->id;
        $id = isset($data['voice_session'])
            ? DB::table('voice_sessions')->where('user_id', $owner)->where('id', $data['voice_session'])->value('conversation_id')
            : $data['ai_conversation_id'];
        $chat = Conversation::assistantOf($owner)->where('status', 'ACTIVE')->findOrFail($id);
        $state = VoiceLocation::state($chat);
        $draft = IncidentBrief::forForm($chat, $state);
        $location = $state['location'];
        $description = trim($draft['description'] ?? '');
        return response()->json([
            'ai_title' => $draft['title'] ?? \Illuminate\Support\Str::limit(strtok($description, "\n") ?: '', 160),
            'ai_description' => mb_substr($description, 0, 5000),
            'ai_summary' => IncidentBrief::summary($draft),
            'ai_category_id' => $draft['category_id'] ?? null,
            'room_code' => $location !== null ? ($location['room_code'] ?? null) : ($state['reported'] ?? $draft['room_code'] ?? null),
            ...($location !== null ? ['voice_room_id' => $location['room_id']] : []),
            'voice_building' => $draft['building'] ?? null,
            'voice_campus' => $state['campus'] ?? $draft['campus'] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'page' => ['integer', 'min:1']]);
        $query = Conversation::assistantOf($request->user()->id)->has('messages')
            ->with('ticket:id,ticket_number,status');
        if (trim($data['q'] ?? '') !== '') {
            $term = '%'.trim($data['q']).'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)
                ->orWhereHas('messages', fn ($m) => $m->where('body', 'like', $term))
                ->orWhereHas('ticket', fn ($t) => $t->where('ticket_number', 'like', $term)));
        }
        $page = $query->orderByDesc('last_activity_at')->orderByDesc('id')->simplePaginate(20);
        return response()->json([
            'data' => $page->getCollection()->map(fn ($chat) => $this->sessionData($chat)),
            'more' => $page->hasMorePages(),
            'retention_days' => config('ai_chat.retention'),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function sessionData(Conversation $chat): array
    {
        return [
            ...$chat->only('id', 'type', 'status', 'channel', 'last_activity_at', 'closed_at'),
            'title' => $chat->title ?: 'Trợ lý Helpdesk',
            'ticket' => $chat->ticket?->only('id', 'ticket_number', 'status'),
        ];
    }

    private function knowledgeRules(bool $closing): array
    {
        return [
            'knowledge_message' => [
                ...($closing ? ['prohibited_unless:status,RESOLVED', 'required_with:knowledge_device,knowledge_category,knowledge_line'] : ['required']),
                'integer', 'min:1',
            ],
            'knowledge_device' => 'sometimes|integer|min:1|prohibits:knowledge_category',
            'knowledge_category' => 'sometimes|integer|min:1',
            'knowledge_line' => 'required_with:knowledge_message|integer|min:0',
        ];
    }

    public function knowledge(Request $request, Conversation $conversation, KnowledgeChat $knowledge): JsonResponse
    {
        $chat = Conversation::assistantOf($request->user()->id)->findOrFail($conversation->id);
        abort_unless(in_array($chat->status, ['ACTIVE', 'RESOLVED'], true), 409, 'Phiên này không thể gửi vào Kho tri thức.');

        return response()->json($knowledge->choices($chat))->header('Cache-Control', 'private, no-store');
    }

    public function submitKnowledge(Request $request, Conversation $conversation, KnowledgeChat $knowledge): JsonResponse
    {
        $data = $request->validate($this->knowledgeRules(false));
        $guide = DB::transaction(function () use ($request, $conversation, $data, $knowledge) {
            $chat = Conversation::assistantOf($request->user()->id)->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($chat->status === 'RESOLVED', 409, 'Chỉ gửi bổ sung từ phiên đã giải quyết.');

            return $knowledge->resolved($chat, $data);
        });

        return response()->json(['submitted' => true, 'message' => 'Đã gửi vào Kho tri thức · '.$guide->statusLabel()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function close(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:RESOLVED,CANCELLED'],
            ...$this->knowledgeRules(true),
        ]);
        $status = $data['status'];
        $guide = DB::transaction(function () use ($request, $conversation, $status, $data) {
            $chat = AiChatSessions::lockActive($conversation->id, $request->user()->id);
            $guide = null;
            if ($status === 'RESOLVED' && isset($data['knowledge_message'])) {
                $guide = app(KnowledgeChat::class)->resolved($chat, $data);
            }
            AiChatSessions::close($chat, $status);

            return $guide;
        });
        return response()->json([
            'status' => $status, 'submitted' => $guide !== null,
            'message' => $guide ? 'Đã gửi vào Kho tri thức · '.$guide->statusLabel() : 'Đã đóng phiên. Chưa gửi vào Kho tri thức.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function startAssistant(Request $request): JsonResponse
    {
        $user = $request->user();
        $conversation = DB::transaction(function () use ($user): Conversation {
            $conversation = Conversation::create([
                'type' => 'assistant',
                'created_by_id' => $user->id,
            ]);
            $conversation->forceFill(['status' => 'ACTIVE', 'channel' => 'chat', 'last_activity_at' => now()])->save();
            $conversation->participants()->attach($user->id);

            return $conversation;
        });

        return response()->json([
            'message' => 'Cuộc trò chuyện với Trợ lý Helpdesk đã sẵn sàng.',
            'data' => $this->sessionData($conversation),
        ], 201);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);
        $data = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
            'include_location' => ['sometimes', 'boolean'],
        ]);
        $messages = $conversation->messages()
            ->with('sender:id,name,role')
            ->when(($data['after_id'] ?? 0) > 0, fn ($query) => $query->where('id', '>', $data['after_id']))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (ChatMessage $message) => $this->messageData($message));

        if ($conversation->type !== 'assistant') {
            $conversation->participants()->updateExistingPivot($request->user()->id, ['last_read_at' => now()]);
        }

        $includeLocation = $conversation->type === 'assistant'
            && ($messages->isNotEmpty() || $request->boolean('include_location'));
        $session = $conversation->type === 'assistant' ? $this->sessionData($conversation) : null;
        if ($session && $conversation->status === 'RESOLVED') {
            $session['knowledge_submitted'] = app(KnowledgeChat::class)->submitted($conversation);
        }
        return response()->json([
            'data' => $messages,
            ...($includeLocation ? AssistantLocation::locationDisplay(AssistantLocation::place($conversation)) : []),
            'session' => $session,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function messageImage(Request $request, ChatMessage $message)
    {
        $conversation = $message->conversation;
        $this->authorizeParticipant($request, $conversation);
        $path = (string) ($message->metadata['image_path'] ?? '');
        abort_if($path === '' || ! Storage::disk('local')->exists($path), 404, 'Không tìm thấy ảnh đính kèm.');

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => $conversation->type === 'assistant' ? 'private, no-store' : 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation, ChatAssistant $assistant): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'client_id' => ['nullable', 'uuid'],
            'confirm_label' => ['sometimes', 'string', 'max:600'],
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

        $key = $conversation->type === 'assistant' ? ($data['client_id'] ?? null) : null;
        $label = $data['confirm_label'] ?? null;
        $digest = $key ? hash('sha256', $body."\0".($image ? hash_file('sha256', $image->getRealPath()) : '')."\0".$label) : null;
        [$message, $context] = DB::transaction(function () use ($request, $conversation, $image, $body, $key, $digest, $label) {
            $metadata = [];
            if ($conversation->type === 'assistant') {
                $conversation = AiChatSessions::lockActive($conversation->id, $request->user()->id);
                if ($key && ($previous = $conversation->messages()->where('metadata->client_id', $key)->first())) {
                    $old = $previous->metadata['request_digest'] ?? null;
                    $matches = $old !== null ? hash_equals($old, $digest)
                        : $previous->body === ($body !== '' ? $body : 'Đã gửi ảnh đính kèm.')
                            && (bool) ($previous->metadata['image_path'] ?? null) === (bool) $image;
                    abort_unless($matches, 409, 'Nội dung gửi lại khác với tin nhắn đã lưu. Hãy tải lại cuộc trò chuyện.');
                    return [$previous, null];
                }
                if ($key) {
                    $metadata = ['client_id' => $key, 'request_digest' => $digest];
                }
                if ($label !== null) {
                    // The room may have changed in a call, another tab or the directory.
                    $pending = AssistantLocation::locationDisplay(AssistantLocation::place($conversation))['confirm_room'];
                    abort_unless($pending && $pending['label'] === $label && $body === 'Xác nhận phòng '.$pending['code'].'.',
                        409, 'Vị trí đã thay đổi. Hãy kiểm tra lại phòng trước khi xác nhận.');
                }
                $metadata = AssistantContext::annotate($conversation, $body, $metadata);
                if ($label !== null) {
                    abort_unless(($metadata['voice_location']['label'] ?? null) === $label,
                        409, 'Không thể xác nhận vị trí vừa chọn. Hãy kiểm tra lại phòng.');
                }
            }
            if ($image) $metadata['image_path'] = $image->store('chat/'.$conversation->id, 'local');

            $message = $conversation->messages()->create([
                'user_id' => $request->user()->id,
                'sender_type' => 'user',
                'body' => $body !== '' ? $body : 'Đã gửi ảnh đính kèm.',
                'metadata' => $metadata ?: null,
            ]);
            if ($conversation->type === 'assistant') {
                AiChatSessions::record($conversation, $body);
            } else {
                $conversation->touch();
            }
            return [$message, $conversation->type === 'assistant'
                ? AssistantContext::capture($conversation, $message->id) : null];
        });
        $result = ['data' => $this->messageData($message->load('sender:id,name,role'))];

        if ($conversation->type !== 'assistant') {
            $recipients = $conversation->participants()->where('users.id', '!=', $request->user()->id)->get();
            foreach ($recipients as $recipient) {
                app(FcmPush::class)->sendToUser(
                    (int) $recipient->id,
                    'Tin nhắn từ '.$request->user()->name,
                    $message->body,
                    ['type' => 'chat', 'conversation_id' => (string) $conversation->id],
                );
            }
        }

        if ($conversation->type === 'assistant' && $context === null) {
            $result += AssistantLocation::locationDisplay(AssistantLocation::place($conversation));
            $saved = $conversation->messages()->where('sender_type', 'assistant')
                ->where('metadata->reply_to', $message->id)->first();
            if ($saved) {
                $result['assistant'] = $this->messageData($saved);
            }
            return response()->json($result);
        }

        if ($context !== null) {
            $result += AssistantLocation::locationDisplay($context);
            $context['lookup'] = AssistantLocation::inquiry($body);
            $query = isset($message->metadata['voice_location']['room_id'])
                ? AssistantContext::confirmedReport($conversation, $message) : $body;
            $knowledge = app(KnowledgeChat::class)->context($context, $query);
            if (isset($knowledge['reference'])) {
                $context['knowledge'] = $knowledge['reference'];
            }
            $aiResult = $assistant->reply($request->user(), $conversation, $body, $context, $image);
            $reply = trim((string) ($aiResult['body'] ?? ''));
            if ($reply !== '') {
                $assistantMessage = DB::transaction(function () use ($conversation, $reply, $aiResult, $request, $message, $knowledge) {
                    $chat = AiChatSessions::lockActive($conversation->id, $request->user()->id);
                    // A more recent Chat or Voice turn owns the next response.
                    if ($chat->messages()->where('id', '>', $message->id)->exists()) {
                        return null;
                    }
                    $answer = $chat->messages()->create([
                        'sender_type' => 'assistant',
                        'body' => $reply,
                        'metadata' => ['reply_to' => $message->id, ...($aiResult['metadata'] ?? []),
                            ...(!empty($aiResult['metadata']['unavailable']) ? [] : app(KnowledgeChat::class)->metadata($knowledge, $reply))],
                    ]);
                    AiChatSessions::record($chat, '');
                    return $answer;
                });
                if ($assistantMessage) {
                    $result['assistant'] = $this->messageData($assistantMessage);
                } else {
                    $result['superseded'] = true;
                }
            }
        }

        return response()->json(['message' => 'Đã gửi tin nhắn.', ...$result], 201);
    }

    private function authorizeParticipant(Request $request, Conversation $conversation): void
    {
        if ($conversation->type === 'assistant') {
            abort_unless(Conversation::assistantOf($request->user()->id)->whereKey($conversation->id)->exists(), 403);
            return;
        }
        abort_unless(Conversation::inbox()->whereKey($conversation->id)->exists(),
            404, 'Cuộc trò chuyện này đã được lưu trữ.');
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
            'type' => $conversation->type === 'support' ? 'direct' : $conversation->type,
            'title' => match ($conversation->type) {
                'assistant' => 'Trợ lý Helpdesk',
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
        unset($metadata['voice_brief'], $metadata['voice_location'], $metadata['voice_session'],
            $metadata['reported_room'], $metadata['reported_campus'], $metadata['reset_brief'], $metadata['context_event'],
            $metadata['context_prompt'], $metadata['request_digest'], $metadata['reply_to']);
        $body = $message->body;
        if ($message->sender_type === 'assistant' && AssistantReply::claimsTicketCreated($body)) {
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
}
