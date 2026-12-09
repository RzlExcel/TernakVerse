<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemLogService
{
    /**
     * Maximum tail chunk read size in bytes (2 MB).
     */
    protected const MAX_READ_BYTES = 2097152;

    /**
     * Parse and retrieve logs from storage/logs/laravel.log safely.
     *
     * @return array<int, array{
     *     timestamp: string,
     *     environment: string,
     *     level: string,
     *     message: string,
     *     context: mixed
     * }>
     */
    public function getLogs(int $limit = 200, ?string $level = null, ?string $search = null): array
    {
        $logPath = storage_path('logs/laravel.log');

        if (! file_exists($logPath) || ! is_readable($logPath)) {
            return [];
        }

        $fileSize = (int) filesize($logPath);
        if ($fileSize === 0) {
            return [];
        }

        try {
            $bytesToRead = min($fileSize, self::MAX_READ_BYTES);
            $handle = fopen($logPath, 'rb');
            if (! $handle) {
                return [];
            }

            if ($fileSize > $bytesToRead) {
                fseek($handle, -$bytesToRead, SEEK_END);
            }

            $content = (string) stream_get_contents($handle);
            fclose($handle);

            $lines = explode("\n", $content);
            // Drop potential partial line from the beginning if reading from a middle offset
            if ($fileSize > $bytesToRead && count($lines) > 1) {
                array_shift($lines);
            }

            $pattern = '/^\[(\d{4}-\d{2}-\d{2}[^\]]{1,100})\]\s+([a-zA-Z0-9_-]+)\.([A-Z]+):\s+(.*)$/';
            $entries = [];
            $currentEntry = null;

            foreach ($lines as $rawLine) {
                $line = rtrim($rawLine, "\r");
                if (preg_match($pattern, $line, $matches)) {
                    if ($currentEntry !== null) {
                        $entries[] = $currentEntry;
                    }
                    $currentEntry = [
                        'timestamp' => $matches[1],
                        'environment' => $matches[2],
                        'level' => strtoupper($matches[3]),
                        'message' => $matches[4],
                        'context' => '',
                    ];
                } elseif ($currentEntry !== null) {
                    if ($currentEntry['context'] === '') {
                        $currentEntry['context'] = $line;
                    } else {
                        $currentEntry['context'] .= "\n".$line;
                    }
                }
            }

            if ($currentEntry !== null) {
                $entries[] = $currentEntry;
            }

            // Extract trailing embedded JSON payload iteratively (no recursive regex backtracking)
            foreach ($entries as &$entry) {
                $extracted = $this->extractTrailingJson($entry['message']);
                if ($extracted !== null) {
                    $entry['message'] = $extracted['message'];
                    if (empty($entry['context'])) {
                        $entry['context'] = $extracted['payload'];
                    } else {
                        $entry['context'] = [
                            'payload' => $extracted['payload'],
                            'trace' => $entry['context'],
                        ];
                    }
                }
            }
            unset($entry);

            // Reverse to display newest first
            $entries = array_reverse($entries);

            // Filter by level
            if ($level !== null && trim($level) !== '' && strtolower($level) !== 'all') {
                $targetLevel = strtoupper(trim($level));
                $entries = array_filter($entries, fn ($e) => $e['level'] === $targetLevel);
            }

            $maxLimit = max(1, $limit);

            // Filter by search term (redact first so search cannot act as a secret oracle)
            if ($search !== null && trim($search) !== '') {
                $term = trim($search);
                $entries = array_map(fn (array $e): array => $this->redactEntry($e), $entries);
                $entries = array_filter($entries, function ($e) use ($term) {
                    $contextStr = is_array($e['context']) ? (string) json_encode($e['context']) : (string) $e['context'];

                    return stripos($e['message'], $term) !== false
                        || stripos($e['timestamp'], $term) !== false
                        || stripos($e['level'], $term) !== false
                        || stripos($e['environment'], $term) !== false
                        || stripos($contextStr, $term) !== false;
                });

                return array_values(array_slice($entries, 0, $maxLimit));
            }

            $sliced = array_slice(array_values($entries), 0, $maxLimit);

            return array_map(fn (array $e): array => $this->redactEntry($e), $sliced);
        } catch (Throwable $e) {
            Log::error('SystemLogService::getLogs error: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Extract a trailing JSON object/array from a log message iteratively in O(n) time.
     *
     * @return array{message: string, payload: mixed}|null
     */
    protected function extractTrailingJson(string $message): ?array
    {
        $trimmed = rtrim($message);
        $len = strlen($trimmed);
        if ($len < 2) {
            return null;
        }

        $closeChar = $trimmed[$len - 1];
        if ($closeChar !== '}' && $closeChar !== ']') {
            return null;
        }

        $openChar = $closeChar === '}' ? '{' : '[';
        $depth = 0;
        $inString = false;

        for ($i = $len - 1; $i >= 0; $i--) {
            $ch = $trimmed[$i];

            if ($ch === '"') {
                $backslashes = 0;
                $k = $i - 1;
                while ($k >= 0 && $trimmed[$k] === '\\') {
                    $backslashes++;
                    $k--;
                }
                if ($backslashes % 2 === 0) {
                    $inString = ! $inString;
                }

                continue;
            }

            if ($inString) {
                continue;
            }

            if ($ch === $closeChar) {
                $depth++;
            } elseif ($ch === $openChar) {
                $depth--;
                if ($depth === 0) {
                    $candidate = substr($trimmed, $i);
                    $decoded = json_decode($candidate, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        return [
                            'message' => trim(substr($trimmed, 0, $i)),
                            'payload' => $decoded,
                        ];
                    }

                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Redact sensitive secrets and credentials from a parsed log entry.
     *
     * @param  array{timestamp: string, environment: string, level: string, message: string, context: mixed}  $entry
     * @return array{timestamp: string, environment: string, level: string, message: string, context: mixed}
     */
    protected function redactEntry(array $entry): array
    {
        $entry['message'] = $this->redactSecrets($entry['message']);
        $entry['context'] = $this->redactContext($entry['context']);

        return $entry;
    }

    /**
     * Recursively redact secrets from parsed log context arrays or raw trace strings.
     */
    protected function redactContext(mixed $context): mixed
    {
        if (is_string($context)) {
            return $this->redactSecrets($context);
        }

        if (is_array($context)) {
            $redacted = [];
            foreach ($context as $k => $v) {
                if (is_string($k) && preg_match('/^(?:password|passwd|pwd|secret|token|api_?key|api_?token|access_?token|refresh_?token|session_?token|remember_?token|two_factor_secret|two_factor_recovery_codes|private_?key|client_?secret|secret_?key|key|db_password|gemini_api_key|openai_api_key|anthropic_api_key|groq_api_key|app_key)$/i', $k) === 1) {
                    $redacted[$k] = is_array($v) ? $this->redactContext($v) : '[REDACTED]';
                } else {
                    $redacted[$k] = $this->redactContext($v);
                }
            }

            return $redacted;
        }

        return $context;
    }

    /**
     * Redact credentials, tokens, and sensitive env/query parameters from raw log text.
     */
    protected function redactSecrets(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // 1. Authorization headers and Bearer tokens
        $text = (string) preg_replace(
            '/\b(Authorization\s*[:=]\s*["\']?(?:Bearer|Basic|Token)\s+)([^\s"\',;\]}]+)/i',
            '$1[REDACTED]',
            $text
        );
        $text = (string) preg_replace(
            '/\b(Bearer\s+)([A-Za-z0-9._~+\/-]{8,}=*)/i',
            '$1[REDACTED]',
            $text
        );

        // 2. Credentialed DSNs (e.g. pgsql://user:secret@host/db)
        $text = (string) preg_replace(
            '/((?:https?|postgres(?:ql)?|mysql|redis|amqp):\/\/[^:\s\/@]+:)([^@\s\/]+)(@)/i',
            '$1[REDACTED]$3',
            $text
        );

        // 3. Quoted sensitive key/value pairs (env, JSON, PHP dumps, query/header logs)
        $sensitiveKeys = 'DB_PASSWORD|GEMINI_API_KEY|OPENAI_API_KEY|ANTHROPIC_API_KEY|GROQ_API_KEY|APP_KEY|AWS_SECRET_ACCESS_KEY|JWT_SECRET|MAIL_PASSWORD|REDIS_PASSWORD|PUSHER_APP_SECRET|api_key|apikey|api_token|access_token|refresh_token|session_token|remember_token|two_factor_secret|two_factor_recovery_codes|client_secret|private_key|secret_key|password|passwd|pwd|key';

        $text = (string) preg_replace(
            '/(["\']?\b(?:'.$sensitiveKeys.')\b["\']?\s*(?:=>|=|:)\s*)(?:"[^"\r\n]*"|\'[^\'\r\n]*\')/i',
            '$1"[REDACTED]"',
            $text
        );

        // 4. Unquoted sensitive key/value pairs
        $text = (string) preg_replace(
            '/(["\']?\b(?:'.$sensitiveKeys.')\b["\']?\s*(?:=>|=|:)\s*)([^\s"\',;\]}&]+)/i',
            '$1[REDACTED]',
            $text
        );

        // 5. Standalone API key tokens (Google Gemini AIza..., OpenAI/Groq sk-...)
        $text = (string) preg_replace('/\bAIza[0-9A-Za-z\-_]{35}\b/', '[REDACTED]', $text);
        $text = (string) preg_replace('/\bsk-[A-Za-z0-9_\-]{20,}\b/', '[REDACTED]', $text);

        return $text;
    }

    /**
     * Retrieve comprehensive system health status across database, cache, queues, and storage.
     *
     * @return array{
     *     status: string,
     *     database: array{
     *         status: string,
     *         latency_ms: float,
     *         database_name: string|null,
     *         driver: string
     *     },
     *     cache: array{
     *         status: string,
     *         driver: string
     *     },
     *     queue: array{
     *         failed_jobs: int,
     *         pending_jobs: int
     *     },
     *     storage: array{
     *         free_bytes: int,
     *         total_bytes: int,
     *         free_percentage: float
     *     },
     *     server: array{
     *         php_version: string,
     *         laravel_version: string,
     *         server_time: string,
     *         memory_usage: int,
     *         memory_usage_formatted: string
     *     }
     * }
     */
    public function getSystemHealth(): array
    {
        // 1. Database Health Check
        $dbStatus = 'ok';
        $dbLatency = 0.0;
        $dbName = null;
        $dbDriver = (string) config('database.default', 'pgsql');

        try {
            $start = microtime(true);
            DB::select('SELECT 1');
            $dbLatency = round((microtime(true) - $start) * 1000, 2);
            $dbName = (string) DB::connection()->getDatabaseName();
            $dbDriver = (string) DB::getDriverName();
        } catch (Throwable $e) {
            $dbStatus = 'error';
            Log::warning('SystemLogService health check: Database unreachable: '.$e->getMessage());
        }

        // 2. Cache Health Check
        $cacheStatus = 'ok';
        $cacheDriver = (string) config('cache.default', 'file');

        try {
            $testKey = '_healthcheck_ping_'.uniqid();
            Cache::put($testKey, '1', 5);
            $cachedVal = Cache::get($testKey);
            Cache::forget($testKey);

            if ($cachedVal !== '1') {
                $cacheStatus = 'error';
            }
        } catch (Throwable $e) {
            $cacheStatus = 'error';
            Log::warning('SystemLogService health check: Cache error: '.$e->getMessage());
        }

        // 3. Queue Health Check
        $failedJobs = 0;
        $pendingJobs = 0;

        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobs = (int) DB::table('failed_jobs')->count();
            }
            if (Schema::hasTable('jobs')) {
                $pendingJobs = (int) DB::table('jobs')->count();
            }
        } catch (Throwable $e) {
            Log::warning('SystemLogService health check: Queue query error: '.$e->getMessage());
        }

        // 4. Storage Health Check
        $storagePath = storage_path();
        $freeBytes = (int) (@disk_free_space($storagePath) ?: 0);
        $totalBytes = (int) (@disk_total_space($storagePath) ?: 0);
        $freePercentage = $totalBytes > 0 ? round(($freeBytes / $totalBytes) * 100, 2) : 0.0;

        // 5. Server Information
        $serverTime = now()->toIso8601String();
        $memoryUsage = memory_get_usage(true);
        $memoryFormatted = round($memoryUsage / (1024 * 1024), 2).' MB';

        $overallStatus = ($dbStatus === 'ok' && $cacheStatus === 'ok') ? 'healthy' : 'degraded';

        return [
            'status' => $overallStatus,
            'database' => [
                'status' => $dbStatus,
                'latency_ms' => $dbLatency,
                'database_name' => $dbName,
                'driver' => $dbDriver,
            ],
            'cache' => [
                'status' => $cacheStatus,
                'driver' => $cacheDriver,
            ],
            'queue' => [
                'failed_jobs' => $failedJobs,
                'pending_jobs' => $pendingJobs,
            ],
            'storage' => [
                'free_bytes' => $freeBytes,
                'total_bytes' => $totalBytes,
                'free_percentage' => $freePercentage,
            ],
            'server' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'server_time' => $serverTime,
                'memory_usage' => $memoryUsage,
                'memory_usage_formatted' => $memoryFormatted,
            ],
        ];
    }
}
