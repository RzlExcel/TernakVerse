<?php

declare(strict_types=1);

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PuskeswanCsContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class PuskeswanCsContactController extends Controller
{
    /**
     * Daftar publik kontak CS Puskeswan aktif.
     */
    public function publicIndex(): JsonResponse
    {
        if (! Schema::hasTable('puskeswan_cs_contacts')) {
            return response()->json([
                'status' => 'success',
                'data' => [],
            ]);
        }

        $contacts = PuskeswanCsContact::query()
            ->aktif()
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->each(fn (PuskeswanCsContact $contact) => $contact->append('whatsapp_url'));

        return response()->json([
            'status' => 'success',
            'data' => $contacts,
        ]);
    }

    /**
     * Daftar seluruh kontak CS Puskeswan untuk Super Admin.
     */
    public function index(): JsonResponse
    {
        if (! Schema::hasTable('puskeswan_cs_contacts')) {
            return response()->json([
                'status' => 'success',
                'data' => [],
            ]);
        }

        $contacts = PuskeswanCsContact::query()
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->each(fn (PuskeswanCsContact $contact) => $contact->append('whatsapp_url'));

        return response()->json([
            'status' => 'success',
            'data' => $contacts,
        ]);
    }

    /**
     * Tambah kontak CS Puskeswan baru.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_puskeswan' => ['required', 'string', 'max:150'],
            'nama_petugas' => ['required', 'string', 'max:150'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'nomor_whatsapp' => ['required', 'string', 'max:30'],
            'nomor_telepon' => ['nullable', 'string', 'max:30'],
            'wilayah_layanan' => ['nullable', 'string'],
            'jam_layanan' => ['nullable', 'string', 'max:100'],
            'aktif' => ['nullable', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0'],
        ]);

        $contact = PuskeswanCsContact::create([
            'nama_puskeswan' => trim($validated['nama_puskeswan']),
            'nama_petugas' => trim($validated['nama_petugas']),
            'jabatan' => isset($validated['jabatan']) ? trim((string) $validated['jabatan']) : null,
            'nomor_whatsapp' => trim($validated['nomor_whatsapp']),
            'nomor_telepon' => isset($validated['nomor_telepon']) ? trim((string) $validated['nomor_telepon']) : null,
            'wilayah_layanan' => isset($validated['wilayah_layanan']) ? trim((string) $validated['wilayah_layanan']) : null,
            'jam_layanan' => isset($validated['jam_layanan']) ? trim((string) $validated['jam_layanan']) : null,
            'aktif' => $request->boolean('aktif', true),
            'urutan' => (int) ($validated['urutan'] ?? 0),
        ]);

        $contact->append('whatsapp_url');

        AuditLog::catat('CREATE', 'puskeswan_cs_contacts', (int) $contact->id, null, $contact->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Kontak CS Puskeswan berhasil ditambahkan.',
            'data' => $contact,
        ], Response::HTTP_CREATED);
    }

    /**
     * Perbarui kontak CS Puskeswan.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $contact = PuskeswanCsContact::findOrFail($id);
        $old = $contact->toArray();

        $validated = $request->validate([
            'nama_puskeswan' => ['sometimes', 'required', 'string', 'max:150'],
            'nama_petugas' => ['sometimes', 'required', 'string', 'max:150'],
            'jabatan' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nomor_whatsapp' => ['sometimes', 'required', 'string', 'max:30'],
            'nomor_telepon' => ['sometimes', 'nullable', 'string', 'max:30'],
            'wilayah_layanan' => ['sometimes', 'nullable', 'string'],
            'jam_layanan' => ['sometimes', 'nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
            'urutan' => ['sometimes', 'integer', 'min:0'],
        ]);

        foreach (['nama_puskeswan', 'nama_petugas', 'jabatan', 'nomor_whatsapp', 'nomor_telepon', 'wilayah_layanan', 'jam_layanan'] as $field) {
            if (array_key_exists($field, $validated) && is_string($validated[$field])) {
                $validated[$field] = trim($validated[$field]);
            }
        }

        $contact->update($validated);
        $fresh = $contact->fresh()->append('whatsapp_url');

        AuditLog::catat('UPDATE', 'puskeswan_cs_contacts', (int) $contact->id, $old, $fresh->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Kontak CS Puskeswan berhasil diperbarui.',
            'data' => $fresh,
        ]);
    }

    /**
     * Hapus kontak CS Puskeswan.
     */
    public function destroy(int $id): JsonResponse
    {
        $contact = PuskeswanCsContact::findOrFail($id);
        $old = $contact->toArray();

        $contact->delete();

        AuditLog::catat('DELETE', 'puskeswan_cs_contacts', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Kontak CS Puskeswan berhasil dihapus.',
        ]);
    }
}
