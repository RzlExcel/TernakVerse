<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UatTestResult extends Model
{
    use HasFactory;

    protected $table = 'uat_test_results';

    /**
     * Atribut yang dapat diisi secara mass-assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'uat_submission_id',
        'test_case_code',
        'result',
        'notes',
    ];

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
