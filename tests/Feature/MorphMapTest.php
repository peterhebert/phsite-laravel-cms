<?php

declare(strict_types=1);

use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Media;
use App\Models\MediaType;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;

it('registers the enforced morph map from the spec', function (): void {
    expect(Relation::morphMap())->toBe([
        'content' => Content::class,
        'content_translation' => ContentTranslation::class,
        'content_type' => ContentType::class,
        'media' => Media::class,
        'media_type' => MediaType::class,
        'user' => User::class,
        'site' => SiteSettings::class,
    ])->and(Relation::requiresMorphMap())->toBeTrue();
});
