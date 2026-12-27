<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'username', 'mobile_role', 'participant_id', 'workspace_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const MOBILE_ROLE_OWNER = 'owner';

    public const MOBILE_ROLE_PARTICIPANT = 'participant';

    public const MOBILE_ROLE_STANDALONE = 'standalone';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isMobileOwner(): bool
    {
        return $this->mobile_role === self::MOBILE_ROLE_OWNER;
    }

    public function canAccessFullWorkspace(): bool
    {
        return in_array($this->mobile_role, [self::MOBILE_ROLE_OWNER, self::MOBILE_ROLE_STANDALONE], true);
    }

    public function getConnectionName(): ?string
    {
        return config('mobile.primary_database')
            ? parent::getConnectionName() ?? (string) config('mobile.auth_connection', 'sqlite')
            : parent::getConnectionName();
    }
}
