<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasPushSubscriptions, Notifiable;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::updated(function (self $user): void {
            if (filled($user->student_number) && $user->wasChanged(['name', 'section'])) {
                $changes = ['section' => (string) $user->section];
                if ($user->wasChanged('name') && ! str_starts_with($user->name, 'Learner ')) {
                    $changes['name'] = $user->name;
                }
                StudentEnrollment::where('user_id', $user->id)->first()?->update($changes);
            }
        });

        static::saved(fn (self $user) => \App\Support\StudentPrivacy::capture($user));

        static::deleting(function (self $user): void {
            if ($user->isTeacher()) {
                $user->createdAssessments()->get()->each->delete();
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'student_number',
        'email',
        'role',
        'section',
        'gender',
        'teacher_token',
        'approval_status',
        'approved_at',
        'approved_by',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'teacher_photo_path',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'avatar_config' => 'array',
        'email_verified_at' => 'datetime',
        'approved_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSystemAdministrator(): bool
    {
        $systemEmail = config('auth.bootstrap_admin.email');

        return filled($systemEmail) && strcasecmp($this->email, $systemEmail) === 0;
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    public function dashboardRouteName(): string
    {
        return match ($this->role) {
            'admin' => 'admin.dashboard',
            'teacher' => 'teacher.dashboard',
            default => 'student.dashboard',
        };
    }

    public function createdAssessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'created_by');
    }

    public function assessmentSubmissions(): HasMany
    {
        return $this->hasMany(AssessmentSubmission::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function profileChangeRequests(): HasMany
    {
        return $this->hasMany(ProfileChangeRequest::class);
    }

    public function practiceCoinTransactions(): HasMany
    {
        return $this->hasMany(PracticeCoinTransaction::class);
    }

    public function practiceCoinBalance(): int
    {
        return (int) $this->practiceCoinTransactions()->sum('amount');
    }

    public function unlockedAvatarItems(): array
    {
        return $this->practiceCoinTransactions()->whereNotNull('item_key')->pluck('item_key')->all();
    }
}
