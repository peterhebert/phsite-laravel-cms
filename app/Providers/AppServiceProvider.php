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
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        RateLimiter::for('media-derivatives', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by((string) $request->ip()),
        ]);
        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('feeds', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->ip()));

        foreach (['manage-users', 'manage-settings', 'manage-structure'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->role === Role::Admin);
        }
    }
}
