<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;

it('registers the enforced morph map from the spec', function (): void {
    expect(Relation::morphMap())->toBe([
        'content' => App\Models\Content::class,
        'content_translation' => App\Models\ContentTranslation::class,
        'content_type' => App\Models\ContentType::class,
        'media' => App\Models\Media::class,
        'media_type' => App\Models\MediaType::class,
        'user' => App\Models\User::class,
        'site' => App\Models\SiteSettings::class,
    ])->and(Relation::requiresMorphMap())->toBeTrue();
});
