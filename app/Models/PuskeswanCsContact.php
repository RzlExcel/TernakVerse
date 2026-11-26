<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PuskeswanCsContact extends Model
{
    use HasFactory;

    protected $table = 'puskeswan_cs_contacts';

    protected $fillable = [
        'nama_puskeswan',
        'nama_petugas',
        'jabatan',
        'nomor_whatsapp',
        'nomor_telepon',
        'wilayah_layanan',
        'jam_layanan',
        'aktif',
        'urutan',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'urutan' => 'integer',
    ];

    /**
     * Scope kontak CS Puskeswan yang aktif.
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }

    /**
     * URL tautan langsung WhatsApp (https://wa.me/{digits}).
     */
    public function getWhatsappUrlAttribute(): ?string
    {
        $raw = (string) ($this->attributes['nomor_whatsapp'] ?? '');
        $digits = (string) preg_replace('/\D+/', '', $raw);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }
}
