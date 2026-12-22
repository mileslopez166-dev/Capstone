<?php

namespace App\Models;

use App\Support\NumeracyWorksheets;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Assessment extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (self $assessment): void {
            if ($assessment->asset_path) {
                Storage::disk('public')->delete($assessment->asset_path);
            }
        });
    }

    public const UNLIMITED_RETRY_LIMIT = 65535;

    public const DEFAULT_QUESTION_TIME_LIMIT_SECONDS = 120;

    public const MIN_QUESTION_TIME_LIMIT_SECONDS = 10;

    public const MAX_QUESTION_TIME_LIMIT_SECONDS = 3600;

    protected $fillable = [
        'title',
        'competency_id',
        'leaderboard_enabled',
        'subject',
        'quiz_type',
        'delivery_method',
        'target_section',
        'assessment_type',
        'focus_areas',
        'asset_path',
        'manual_questions',
        'question_selection',
        'instructions',
        'story_title',
        'story_description',
        'status',
        'retry_limit',
        'question_time_limit_seconds',
        'expiration_value',
        'expiration_unit',
        'expires_at',
        'created_by',
        'worksheet_number',
        'worksheet_total',
    ];

    protected $casts = [
        'leaderboard_enabled' => 'boolean',
        'retry_limit' => 'integer',
        'question_time_limit_seconds' => 'integer',
        'expiration_value' => 'integer',
        'expires_at' => 'datetime',
        'worksheet_number' => 'integer',
        'worksheet_total' => 'integer',
        'focus_areas' => 'array',
        'manual_questions' => 'array',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssessmentSubmission::class);
    }

    public function worksheetAttempts(): HasMany
    {
        return $this->hasMany(WorksheetAttempt::class);
    }

    public function scopeInActivityCatalog(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('subject', '!=', 'numeracy')
            ->orWhereIn('worksheet_number', NumeracyWorksheets::gameEnabledNumbers()));
    }

    public static function retryLimitOptions(): array
    {
        $options = [];

        foreach (range(0, 10) as $limit) {
            $options[(string) $limit] = $limit === 0
                ? 'No retries'
                : $limit.' '.($limit === 1 ? 'retry' : 'retries');
        }

        $options['unlimited'] = 'Unlimited retries';

        return $options;
    }

    public static function normalizeRetryLimit(mixed $value): int
    {
        return $value === 'unlimited' ? self::UNLIMITED_RETRY_LIMIT : (int) $value;
    }

    public function hasUnlimitedRetries(): bool
    {
        return (int) $this->retry_limit >= self::UNLIMITED_RETRY_LIMIT;
    }

    /**
     * Return the passage used by reading assessments, including legacy records
     * that stored it in the instructions column before story_description was
     * required by the builder.
     */
    public function readingPassage(): string
    {
        $description = trim((string) ($this->story_description ?? ''));

        return $description !== ''
            ? $description
            : trim((string) ($this->instructions ?? ''));
    }

    public function retryLimitFormValue(): string
    {
        return $this->hasUnlimitedRetries() ? 'unlimited' : (string) (int) $this->retry_limit;
    }

    public function remainingIncludedAttempts(int $completedAttempts): int
    {
        if ($this->hasUnlimitedRetries()) {
            return PHP_INT_MAX;
        }

        return max(0, 1 + (int) $this->retry_limit - $completedAttempts);
    }

    public function questionTimeLimitParts(): array
    {
        $seconds = (int) ($this->question_time_limit_seconds ?: self::DEFAULT_QUESTION_TIME_LIMIT_SECONDS);

        return [
            'minutes' => intdiv($seconds, 60),
            'seconds' => $seconds % 60,
        ];
    }

    public static function expirationAt(?int $value, ?string $unit, ?Carbon $from = null): ?Carbon
    {
        if (! $value || ! in_array($unit, ['hours', 'days'], true)) {
            return null;
        }

        $date = ($from ?? now())->copy();

        return $unit === 'days' ? $date->addDays($value) : $date->addHours($value);
    }

    public function isExpired(?Carbon $at = null): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte($at ?? now());
    }

    public function expirationLabel(): ?string
    {
        if (! $this->expires_at) {
            return null;
        }

        return 'Expires '.$this->expires_at->format('M j, Y g:i A');
    }
}
