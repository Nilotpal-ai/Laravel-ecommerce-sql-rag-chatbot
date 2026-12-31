<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\ChatbotContextService;
use App\Services\GeminiChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ChatbotController extends Controller
{
    public function __construct(
        protected ChatbotContextService $contextService,
        protected GeminiChatService $geminiService,
    ) {}

    /**
     * Return existing chat messages for the current session/user.
     */
    public function history(Request $request): JsonResponse
    {
        $conversation = $this->findActiveConversation($request);

        if (!$conversation) {
            return response()->json(['messages' => []]);
        }

        $messages = $conversation->messages()
            ->select(['role', 'content', 'created_at'])
            ->get();

        return response()->json(['messages' => $messages]);
    }

    /**
     * Handle an incoming user message and return the AI reply.
     */
    public function reply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $userMessage = trim($validated['message']);
        $user        = $request->user();

        $conversation = $this->getOrCreateConversation($request, $userMessage);

        // Save user message
        $conversation->messages()->create([
            'role'    => 'user',
            'content' => $userMessage,
        ]);

        // Load last 10 messages so context stays fast and token-efficient
        $history = $conversation->messages()
            ->latest('id')
            ->take(10)
            ->get()
            ->reverse()
            ->map(fn ($msg) => [
                'role'    => $msg->role,
                'content' => $msg->content,
            ])
            ->values()
            ->all();

        $systemInstruction = $this->contextService->buildSystemInstruction($userMessage, $user);

        try {
            $replyText = $this->geminiService->generateReply($history, $systemInstruction);

            $conversation->messages()->create([
                'role'    => 'assistant',
                'content' => $replyText,
            ]);

            return response()->json([
                'reply' => $replyText,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'error' => 'Sorry, I am having trouble responding right now. Please try again in a moment.',
            ], 500);
        }
    }

    /**
     * Clear the current user/session conversation history.
     */
    public function clear(Request $request): JsonResponse
    {
        $conversation = $this->findActiveConversation($request);

        if ($conversation) {
            $conversation->messages()->delete();
        }

        return response()->json(['status' => 'cleared']);
    }

    protected function findActiveConversation(Request $request): ?Conversation
    {
        $sessionId = $request->session()->getId();
        $user      = $request->user();

        return Conversation::query()
            ->when(
                $user,
                fn ($q) => $q->where('user_id', $user->id),
                fn ($q) => $q->where('session_id', $sessionId)->whereNull('user_id')
            )
            ->latest('id')
            ->first();
    }

    protected function getOrCreateConversation(Request $request, string $firstMessage): Conversation
    {
        $conversation = $this->findActiveConversation($request);

        if ($conversation) {
            return $conversation;
        }

        return Conversation::create([
            'user_id'    => $request->user()?->id,
            'session_id' => $request->session()->getId(),
            'title'      => Str::limit($firstMessage, 60),
        ]);
    }
}
