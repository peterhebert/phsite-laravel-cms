<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCustomFields;
use App\Models\Contracts\CustomFieldOwner;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * `role` is deliberately not mass assignable: only admin-side code sets it explicitly.
 */
#[Fillable(['name', 'email', 'password', 'locale', 'timezone', 'fields'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements CustomFieldOwner, FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasCustomFields, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'fields' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && in_array($this->role, [Role::Admin, Role::Editor], true);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isLastAdmin(): bool
    {
        return $this->isAdmin() && static::query()->where('role', Role::Admin)->count() === 1;
    }

    /**
     * @return HasMany<Content, $this>
     */
    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }

    /**
     * @return BelongsTo<Language, $this>
     */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'locale', 'code');
    }

    public function customFieldOwnerType(): string
    {
        return 'user';
    }

    public function customFieldOwnerId(): ?int
    {
        return null;
    }

    /**
     * @return HasMany<Model, $this>|null
     */
    public function customFieldTranslations(): ?HasMany
    {
        return null;
    }
}
