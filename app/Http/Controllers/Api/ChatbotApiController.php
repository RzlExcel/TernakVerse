<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatbotChatRequest;
use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\User;
use App\Services\Chatbot\AgentOrchestratorService;
use App\Services\SystemGovernanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatbotApiController extends Controller
{
    /**
     * Handle incoming streaming chat conversation via Server-Sent Events (SSE).
     */
    public function chat(ChatbotChatRequest $request, AgentOrchestratorService $orchestrator): StreamedResponse|JsonResponse
    {
        if (! app(SystemGovernanceService::class)->isFeatureEnabled('ai_chatbot')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Layanan AI Chatbot Tanya Ternak sedang dinonaktifkan oleh administrator.',
            ], 403);
        }

        $validated = $request->validated();
        $message = (string) $validated['message'];
        $conversationId = ! empty($validated['conversation_id']) ? (string) $validated['conversation_id'] : null;
        $rawHeaderToken = $request->header('X-Session-Token');
        $sessionTokenInput = (string) ($validated['session_token'] ?? (is_string($rawHeaderToken) ? $rawHeaderToken : ''));
        $user = $request->user();

        if ($conversationId !== null) {
            $existing = ChatbotConversation::find($conversationId);

            if (! $existing) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Percakapan tidak ditemukan.',
                ], 404);
            }

            if (! $this->isConversationOwnedBy($existing, $user, $sessionTokenInput)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak ke percakapan ini.',
                ], 403);
            }

            $sessionToken = (string) $existing->session_token;
        } else {
            $sessionToken = Str::random(40);
        }

        $canOverrideProvider = ($user instanceof User && $user->isAdmin()) || app()->environment(['local', 'testing']);
        $provider = ($canOverrideProvider && ! empty($validated['provider']))
            ? (string) $validated['provider']
            : null;

        $headers = [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ];

        return response()->stream(function () use ($orchestrator, $message, $conversationId, $sessionToken, $user, $provider): void {
            try {
                $stream = $orchestrator->handleChatStream(
                    userMessage: $message,
                    conversationId: $conversationId,
                    sessionToken: $sessionToken,
                    user: $user,
                    provider: $provider,
                );

                foreach ($stream as $item) {
                    if (connection_aborted()) {
                        break;
                    }

                    echo 'event: '.$item['event']."\n";
                    echo 'data: '.json_encode($item['data'], JSON_UNESCAPED_UNICODE)."\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
            } catch (\Throwable $e) {
                Log::error('Chatbot SSE stream error', [
                    'conversation_id' => $conversationId,
                    'user_id' => $user?->getAuthIdentifier(),
                    'exception' => $e,
                ]);

                echo "event: error\n";
                echo 'data: '.json_encode([
                    'message' => 'Terjadi kesalahan pada layanan asisten cerdas.',
                    'error' => 'Terjadi gangguan internal pada server asisten.',
                ], JSON_UNESCAPED_UNICODE)."\n\n";

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, 200, $headers);
    }

    /**
     * Store user feedback rating on a specific chatbot message.
     */
    public function feedback(Request $request): JsonResponse
    {
        if (! app(SystemGovernanceService::class)->isFeatureEnabled('ai_chatbot')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Layanan AI Chatbot Tanya Ternak sedang dinonaktifkan oleh administrator.',
            ], 403);
        }

        $validated = $request->validate([
            'message_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'in:-1,0,1'],
            'conversation_id' => ['nullable', 'string', 'uuid'],
            'session_token' => ['nullable', 'string', 'max:80'],
        ]);

        $message = ChatbotMessage::with('conversation')->find($validated['message_id']);
        if (
            ! $message
            || ! $message->conversation
            || (! empty($validated['conversation_id']) && (string) $message->conversation_id !== (string) $validated['conversation_id'])
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesan percakapan tidak ditemukan.',
            ], 404);
        }

        $user = $request->user();
        $rawHeaderToken = $request->header('X-Session-Token');
        $sessionToken = (string) ($validated['session_token'] ?? (is_string($rawHeaderToken) ? $rawHeaderToken : ''));
        $conversation = $message->conversation;

        if (! $this->isConversationOwnedBy($conversation, $user, $sessionToken)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak untuk memberikan umpan balik pada pesan ini.',
            ], 403);
        }

        $message->update([
            'feedback_rating' => $validated['rating'],
        ]);

        return response()->json([
            'status' => 'success',
        ]);
    }

    /**
     * Retrieve conversation history along with its messages.
     */
    public function history(Request $request, string $conversationId): JsonResponse
    {
        if (! app(SystemGovernanceService::class)->isFeatureEnabled('ai_chatbot')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Layanan AI Chatbot Tanya Ternak sedang dinonaktifkan oleh administrator.',
            ], 403);
        }

        if (! Str::isUuid($conversationId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $conversation = ChatbotConversation::with('messages')->find($conversationId);

        if (! $conversation) {
            return response()->json([
                'status' => 'error',
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $user = $request->user();
        $rawInputToken = $request->input('session_token');
        $rawHeaderToken = $request->header('X-Session-Token');
        $sessionToken = is_string($rawInputToken)
            ? $rawInputToken
            : (is_string($rawHeaderToken) ? $rawHeaderToken : '');

        if (! $this->isConversationOwnedBy($conversation, $user, $sessionToken)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak ke riwayat percakapan ini.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'conversation' => $conversation,
        ]);
    }

    /**
     * Verify whether the current caller owns the target conversation by session token or user ID.
     */
    private function isConversationOwnedBy(
        ChatbotConversation $conversation,
        mixed $user,
        string $sessionToken,
    ): bool {
        $storedToken = (string) ($conversation->session_token ?? '');

        if ($sessionToken !== '' && $storedToken !== '' && hash_equals($storedToken, $sessionToken)) {
            return true;
        }

        return $user instanceof User
            && $user->id !== null
            && $conversation->user_id !== null
            && (int) $conversation->user_id === (int) $user->id;
    }
}
