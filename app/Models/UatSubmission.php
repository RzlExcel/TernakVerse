<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UatSubmission extends Model
{
    use HasFactory;

    protected $table = 'uat_submissions';

    /**
     * Atribut yang dapat diisi secara mass-assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'respondent_name',
        'organization',
        'tester_role',
        'browser',
        'go_live_recommendation',
        'technical_findings',
        'development_feedback',
        'sus_score',
        'sus_grade',
        'passed_count',
        'passed_with_notes_count',
        'failed_count',
        'blocked_count',
        'status',
        'ip_address',
        'user_agent',
        'submitted_at',
    ];

    /**
     * Atribut sensitif yang disembunyikan dari serialisasi JSON/Inertia publik.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'ip_address',
        'user_agent',
    ];

    /**
     * Atribut casting tipe data.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sus_score' => 'float',
            'passed_count' => 'integer',
            'passed_with_notes_count' => 'integer',
            'failed_count' => 'integer',
            'blocked_count' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke daftar perangkat yang digunakan penguji.
     *
     * @return HasMany<UatSubmissionDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UatSubmissionDevice::class, 'uat_submission_id');
    }

    /**
     * Relasi ke hasil pengujian per skenario kasus uji.
     *
     * @return HasMany<UatTestResult, $this>
     */
    public function testResults(): HasMany
    {
        return $this->hasMany(UatTestResult::class, 'uat_submission_id');
    }

    /**
     * Relasi ke daftar jawaban instrumen kuesioner SUS (10 pertanyaan).
     *
     * @return HasMany<UatSusResponse, $this>
     */
    public function susResponses(): HasMany
    {
        return $this->hasMany(UatSusResponse::class, 'uat_submission_id');
    }
}
