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
use Illuminate\Support\Facades\RateLimiter;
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

        $user = $this->resolveAuthenticatedUser($request);
        if ($throttled = $this->enforceRateLimit($request, 'chat', $user)) {
            return $throttled;
        }

        $validated = $request->validated();
        $message = (string) $validated['message'];
        $conversationId = ! empty($validated['conversation_id']) ? (string) $validated['conversation_id'] : null;
        $rawHeaderToken = $request->header('X-Session-Token');
        $headerToken = is_string($rawHeaderToken) && trim($rawHeaderToken) !== '' ? trim($rawHeaderToken) : '';
        $bodyToken = isset($validated['session_token']) && is_string($validated['session_token']) ? trim($validated['session_token']) : '';
        $sessionTokenInput = $headerToken !== '' ? $headerToken : $bodyToken;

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

            $sessionToken = $existing->user_id === null ? (string) $existing->session_token : '';
        } else {
            $sessionToken = $user === null ? Str::random(40) : '';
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

        $user = $this->resolveAuthenticatedUser($request);
        if ($throttled = $this->enforceRateLimit($request, 'feedback', $user)) {
            return $throttled;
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

        $rawHeaderToken = $request->header('X-Session-Token');
        $headerToken = is_string($rawHeaderToken) && trim($rawHeaderToken) !== '' ? trim($rawHeaderToken) : '';
        $bodyToken = isset($validated['session_token']) && is_string($validated['session_token']) ? trim($validated['session_token']) : '';
        $sessionToken = $headerToken !== '' ? $headerToken : $bodyToken;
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

        $user = $this->resolveAuthenticatedUser($request);
        if ($throttled = $this->enforceRateLimit($request, 'history', $user)) {
            return $throttled;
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

        $rawHeaderToken = $request->header('X-Session-Token');
        $sessionToken = is_string($rawHeaderToken) && trim($rawHeaderToken) !== ''
            ? trim($rawHeaderToken)
            : '';

        // Query-string session_token is deprecated in production to prevent token leakage in logs/Referer headers
        if ($sessionToken === '' && ! app()->environment('production')) {
            $rawQueryToken = $request->query('session_token');
            if (is_string($rawQueryToken) && trim($rawQueryToken) !== '') {
                $sessionToken = trim($rawQueryToken);
            }
        }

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
     * Resolve authenticated user from Laravel guard or active web session fallback.
     */
    private function resolveAuthenticatedUser(Request $request): ?User
    {
        $user = $request->user();
        if ($user instanceof User) {
            return (bool) $user->aktif !== false ? $user : null;
        }

        if ($request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $sessionUser = User::query()
                    ->whereKey($request->session()->get('authenticated_user_id'))
                    ->where('aktif', true)
                    ->first();

                if ($sessionUser instanceof User) {
                    return $sessionUser;
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Enforce dynamic rate limiting configured via config('chatbot.rate_limits').
     */
    private function enforceRateLimit(Request $request, string $bucket, ?User $user): ?JsonResponse
    {
        $limits = (array) config('chatbot.rate_limits', []);
        $isAuth = $user !== null;
        $maxAttempts = max(1, (int) ($isAuth ? ($limits['auth'] ?? 60) : ($limits['public'] ?? 20)));
        $decayMinutes = max(1, (int) ($limits['decay_minutes'] ?? 10));
        $decaySeconds = $decayMinutes * 60;

        $actorKey = $isAuth
            ? 'user:'.$user->getAuthIdentifier()
            : 'ip:'.($request->ip() ?? 'unknown');
        $limiterKey = "chatbot:{$bucket}:{$actorKey}";

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            $retryAfter = max(1, RateLimiter::availableIn($limiterKey));

            return response()->json([
                'status' => 'error',
                'error_code' => 'RATE_LIMIT_EXCEEDED',
                'message' => 'Terlalu banyak permintaan ke layanan asisten VETA. Silakan coba kembali beberapa saat lagi.',
                'retry_after' => $retryAfter,
            ], 429, [
                'Retry-After' => (string) $retryAfter,
                'X-RateLimit-Limit' => (string) $maxAttempts,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        RateLimiter::hit($limiterKey, $decaySeconds);

        return null;
    }

    /**
     * Verify whether the current caller owns the target conversation by session token or user ID.
     */
    private function isConversationOwnedBy(
        ChatbotConversation $conversation,
        mixed $user,
        string $sessionToken,
    ): bool {
        if ($conversation->user_id !== null) {
            return $user instanceof User
                && (bool) $user->aktif !== false
                && $user->id !== null
                && (int) $conversation->user_id === (int) $user->id;
        }

        $storedToken = (string) ($conversation->session_token ?? '');

        return $sessionToken !== '' && $storedToken !== '' && hash_equals($storedToken, $sessionToken);
    }
}
