<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Support\EmailAddress;
use App\Support\Locales;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Domain\UserStatus;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use SensitiveParameter;

class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $primaryKey = 'uuid';

    protected $fillable = [
        'name',
        'email',
        'locale',
        'password',
        'role',
        'gender',
        'oauth_provider',
        'oauth_provider_id',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => UserStatus::class,
            'blocked_at' => 'datetime',
        ];
    }

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active'];

    /**
     * Always stored in lower case, whoever writes it (forms, factories, seeders).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (mixed $value) => EmailAddress::normalize($value));
    }

    /** E-mails and other notifications go out in the language the user chose */
    public function preferredLocale(): string
    {
        return Locales::isSupported($this->locale) ? $this->locale : Locales::DEFAULT;
    }

    /** @param string $token */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** Call AccountService::sendVerification() instead: it limits how many are sent */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function isBlocked(): bool
    {
        return $this->status === UserStatus::Blocked;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** @return HasOne<MakerProfile, $this> */
    public function makerProfile(): HasOne
    {
        return $this->hasOne(MakerProfile::class, 'user_uuid');
    }

    /** Full Maker capabilities require an approved Maker profile (domain-rules.md §3). */
    public function isApprovedMaker(): bool
    {
        return $this->makerProfile?->status->isActive() ?? false;
    }

    public function isMaster(): bool
    {
        return $this->role === Role::Master;
    }
}
