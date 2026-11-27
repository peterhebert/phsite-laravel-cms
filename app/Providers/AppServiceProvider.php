<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Role;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Media;
use App\Models\MediaType;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'content' => Content::class,
            'content_translation' => ContentTranslation::class,
            'content_type' => ContentType::class,
            'media' => Media::class,
            'media_type' => MediaType::class,
            'user' => User::class,
            'site' => SiteSettings::class,
        ]);

        foreach (['manage-users', 'manage-settings', 'manage-structure'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->role === Role::Admin);
        }
    }
}
