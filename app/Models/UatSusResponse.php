<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UatSusResponse extends Model
{
    use HasFactory;

    protected $table = 'uat_sus_responses';

    /**
     * Atribut yang dapat diisi secara mass-assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'uat_submission_id',
        'question_number',
        'answer',
        'contribution_score',
    ];

    /**
     * Atribut casting tipe data.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'question_number' => 'integer',
            'answer' => 'integer',
            'contribution_score' => 'float',
        ];
    }

    /**
     * Relasi ke rekaman formulir UAT induk.
     *
     * @return BelongsTo<UatSubmission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(UatSubmission::class, 'uat_submission_id');
    }
}
