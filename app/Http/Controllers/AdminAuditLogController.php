<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminAuditLogController extends Controller
{
    /**
     * Halaman Rekam Jejak Forensik Audit Trail (Inertia v2 + Vue 3).
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_*]+$/'],
            'module' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]+$/'],
            'table_name' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]+$/'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $action = trim((string) ($validated['action'] ?? ''));
        $module = trim((string) ($validated['module'] ?? $validated['table_name'] ?? ''));

        $query = AuditLog::with('user:id,nama,email,role')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search));
            $likePattern = "%{$escapedSearch}%";
            $query->where(function ($q) use ($likePattern): void {
                $q->whereRaw("LOWER(CAST(action AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                    ->orWhereRaw("LOWER(CAST(table_name AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                    ->orWhereRaw("LOWER(CAST(record_id AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                    ->orWhereRaw("LOWER(CAST(ip_address AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                    ->orWhereHas('user', function ($uq) use ($likePattern): void {
                        $uq->whereRaw("LOWER(CAST(nama AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                            ->orWhereRaw("LOWER(CAST(email AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern]);
                    });
            });
        }

        if ($action !== '' && strtoupper($action) !== 'ALL') {
            $normalizedAction = strtoupper($action);
            if (str_contains($normalizedAction, '*')) {
                $collapsedAction = (string) preg_replace('/\*+/', '*', $normalizedAction);
                if (substr_count($collapsedAction, '*') > 2) {
                    throw ValidationException::withMessages([
                        'action' => 'Filter action maksimal mengandung 2 wildcard (*).',
                    ]);
                }
                $escapedAction = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $collapsedAction);
                $actionPattern = str_replace('*', '%', $escapedAction);
                $query->whereRaw("UPPER(CAST(action AS TEXT)) LIKE ? ESCAPE '!'", [$actionPattern]);
            } else {
                $query->where('action', $normalizedAction);
            }
        }

        if ($module !== '' && strtoupper($module) !== 'ALL') {
            $query->where('table_name', $module);
        }

        $logs = $query->paginate(30)->withQueryString();

        return Inertia::render('Admin/AuditLogs', [
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'action' => $action,
                'module' => $module,
            ],
        ]);
    }
}
