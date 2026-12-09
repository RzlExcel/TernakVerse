<?php

declare(strict_types=1);

namespace App\Services\Chatbot;

use App\Models\PuskeswanCsContact;
use App\Models\User;
use App\Services\Chatbot\Contracts\ChatbotToolInterface;
use App\Services\Chatbot\Tools\GeospatialVeterinaryTools;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Service orchestrating ReAct function calling tools, JSON Schema generation,
 * parameter validation, safe execution, and RBAC PII masking.
 */
class ToolExecutionService
{
    /**
     * Registered chatbot database tools keyed by tool name.
     *
     * @var array<string, ChatbotToolInterface>
     */
    protected array $tools = [];

    /**
     * Create a new ToolExecutionService instance and register tools.
     *
     * @param  array<int|string, ChatbotToolInterface>  $tools
     */
    public function __construct(array $tools = [])
    {
        if (empty($tools)) {
            foreach (GeospatialVeterinaryTools::all() as $tool) {
                $this->registerTool($tool);
            }
        } else {
            foreach ($tools as $tool) {
                $this->registerTool($tool);
            }
        }
    }

    /**
     * Register a new tool implementing ChatbotToolInterface.
     */
    public function registerTool(ChatbotToolInterface $tool): self
    {
        $this->tools[$tool->getName()] = $tool;

        return $this;
    }

    /**
     * Check if a tool is registered by name.
     */
    public function hasTool(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * Retrieve a registered tool by its unique name.
     */
    public function getTool(string $name): ?ChatbotToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * Get all registered tools.
     *
     * @return array<string, ChatbotToolInterface>
     */
    public function getRegisteredTools(): array
    {
        return $this->tools;
    }

    /**
     * Get definitions formatted for LLM Function Calling.
     * Supports 'openai' (standard function spec) and 'gemini' (declarations format).
     *
     * @param  string  $format  'openai' | 'gemini'
     * @return array<int, array<string, mixed>>
     */
    public function getToolsSchema(string $format = 'openai'): array
    {
        if (strtolower($format) === 'gemini') {
            return array_map(function (ChatbotToolInterface $tool): array {
                return [
                    'name' => $tool->getName(),
                    'description' => $tool->getDescription(),
                    'parameters' => $tool->getParametersSchema(),
                ];
            }, array_values($this->tools));
        }

        return array_map(function (ChatbotToolInterface $tool): array {
            return [
                'type' => 'function',
                'function' => [
                    'name' => $tool->getName(),
                    'description' => $tool->getDescription(),
                    'parameters' => $tool->getParametersSchema(),
                ],
            ];
        }, array_values($this->tools));
    }

    /**
     * Safely execute a registered tool by name with arguments and RBAC PII protection.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function executeTool(string $name, array $arguments, ?User $user = null): array
    {
        $tool = $this->getTool($name);
        if (! $tool) {
            return [
                'status' => 'error',
                'message' => "Tool '{$name}' tidak ditemukan atau belum terdaftar dalam registry.",
            ];
        }

        // Validate required arguments based on tool JSON Schema
        $schema = $tool->getParametersSchema();
        $requiredFields = $schema['required'] ?? [];
        $missingFields = [];

        foreach ($requiredFields as $field) {
            if (! array_key_exists($field, $arguments) || $arguments[$field] === null || trim((string) $arguments[$field]) === '') {
                $missingFields[] = $field;
            }
        }

        if (! empty($missingFields)) {
            return [
                'status' => 'error',
                'message' => "Parameter wajib tidak lengkap untuk '{$name}': ".implode(', ', $missingFields),
            ];
        }

        try {
            $rawResult = $tool->execute($arguments);

            return $this->applyRbacAndMaskPii($rawResult, $user);
        } catch (\Throwable $e) {
            Log::error("Chatbot tool execution failed for '{$name}': ".$e->getMessage(), [
                'tool' => $name,
                'arguments' => $arguments,
                'user_id' => $user?->id,
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'status' => 'error',
                'message' => 'Terjadi kendala saat mengambil data dari alat sistem.',
            ];
        }
    }

    /**
     * Apply Role-Based Access Control (RBAC) and mask sensitive Personally Identifiable Information (PII).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyRbacAndMaskPii(array $data, ?User $user): array
    {
        if ($this->isAuthorizedForPii($user)) {
            return $data;
        }

        if ($user === null || $user->aktif === false) {
            $data = $this->redactPublicGranularFields($data);
        }

        $whitelistedDigits = $this->loadWhitelistedOfficialPhoneDigits();

        /** @var array<string, mixed> $masked */
        $masked = $this->maskPii($data, $whitelistedDigits);

        return $masked;
    }

    /**
     * Strip granular mortality counts and desa-level breakdowns for unauthenticated public users.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function redactPublicGranularFields(array $data): array
    {
        $restrictedKeys = [
            'total_mati',
            'total_potong_bersyarat',
            'rincian_desa',
            'desa_terbanyak',
        ];

        $filtered = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $restrictedKeys, true)) {
                continue;
            }

            $filtered[$key] = is_array($value) ? $this->redactPublicGranularFields($value) : $value;
        }

        return $filtered;
    }

    /**
     * Determine if the user has authorization to view unmasked PII.
     */
    protected function isAuthorizedForPii(?User $user): bool
    {
        if ($user === null || $user->isStaff() || $user->aktif === false) {
            return false;
        }

        // Super Admin, Dinas Admin, or general Admin
        if ($user->isAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        // Check dynamic operational write permission if available for custom roles
        try {
            if ($user->hasPermission('disease.update') || $user->hasPermission('population.update')) {
                return true;
            }
        } catch (\Throwable) {
            // Permission service unavailable or tables not yet seeded
        }

        return false;
    }

    /**
     * Normalize a phone number into canonical Indonesian leading-zero digits.
     */
    protected function normalizePhoneDigits(string $value): string
    {
        $digits = (string) preg_replace('/\D+/', '', $value);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * Load normalized digits of active official Puskeswan CS phone/WhatsApp contacts.
     *
     * @return array<string, true>
     */
    protected function loadWhitelistedOfficialPhoneDigits(): array
    {
        $whitelisted = [];

        try {
            if (! Schema::hasTable('puskeswan_cs_contacts')) {
                return [];
            }

            $contacts = PuskeswanCsContact::query()
                ->aktif()
                ->get(['nomor_whatsapp', 'nomor_telepon']);

            foreach ($contacts as $contact) {
                foreach ([$contact->nomor_whatsapp, $contact->nomor_telepon] as $raw) {
                    if (is_string($raw) && trim($raw) !== '') {
                        $normalized = $this->normalizePhoneDigits($raw);
                        if ($normalized !== '') {
                            $whitelisted[$normalized] = true;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $whitelisted;
    }

    /**
     * Check whether a phone string is an official (0281) office landline or active Puskeswan CS hotline.
     *
     * @param  array<string, true>  $whitelistedDigits
     */
    protected function isWhitelistedOfficialPhone(string $value, array $whitelistedDigits): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }

        if (preg_match('/^\(?(\+?62[\s.-]*281|0281)\)?[\s.-]*\d{5,8}$/', $trimmed) === 1) {
            return true;
        }

        $digits = $this->normalizePhoneDigits($trimmed);

        return $digits !== '' && isset($whitelistedDigits[$digits]);
    }

    /**
     * Recursively mask sensitive fields and embedded phone numbers while preserving whitelisted official hotlines.
     *
     * @param  array<string, true>  $whitelistedDigits
     */
    protected function maskPii(mixed $data, array $whitelistedDigits = []): mixed
    {
        if (! is_array($data)) {
            if (is_string($data)) {
                // Mask private telephone numbers embedded in text while preserving official (0281) & active CS Puskeswan numbers
                return (string) preg_replace_callback(
                    '/(?:\+62|62|0)8[1-9][0-9.\- ]{7,13}\b/',
                    function (array $matches) use ($whitelistedDigits): string {
                        $matched = $matches[0];
                        if ($this->isWhitelistedOfficialPhone($matched, $whitelistedDigits)) {
                            return $matched;
                        }

                        return '[NOMOR KONTAK DISEMBUNYIKAN]';
                    },
                    $data
                );
            }

            return $data;
        }

        $masked = [];
        $phoneSensitiveKeys = [
            'nomor_kontak',
            'kontak',
            'telepon',
            'no_telepon',
            'no_telp',
            'no_hp',
            'phone',
        ];
        $piiSensitiveKeys = [
            'penanggung_jawab',
            'nama_pemilik',
            'nama_peternak',
            'nik',
            'nik_peternak',
        ];

        foreach ($data as $key => $value) {
            $lowerKey = is_string($key) ? strtolower($key) : null;

            if ($lowerKey !== null && in_array($lowerKey, $phoneSensitiveKeys, true)) {
                if ($value === null || $value === '') {
                    $masked[$key] = null;
                } elseif (is_string($value) && $this->isWhitelistedOfficialPhone($value, $whitelistedDigits)) {
                    $masked[$key] = $value;
                } else {
                    $masked[$key] = '[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]';
                }
            } elseif ($lowerKey !== null && in_array($lowerKey, $piiSensitiveKeys, true)) {
                if ($value !== null && $value !== '') {
                    $masked[$key] = '[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]';
                } else {
                    $masked[$key] = null;
                }
            } elseif (is_array($value)) {
                $masked[$key] = $this->maskPii($value, $whitelistedDigits);
            } elseif (is_string($value)) {
                $masked[$key] = $this->maskPii($value, $whitelistedDigits);
            } else {
                $masked[$key] = $value;
            }
        }

        return $masked;
    }
}
