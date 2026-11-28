<?php

declare(strict_types=1);

use App\Actions\Content\ToggleTranslationStatus;
use App\Enums\PublishStatus;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->types = contentFixtures();
    $this->actor = User::factory()->editor()->create();
    $this->actingAs($this->actor);
});

it('publishes and unpublishes one locale independently', function (): void {
    $content = savePage(['en' => ['title' => 'Page', 'slug' => 'page'], 'fr' => ['title' => 'Page', 'slug' => 'page']]);
    $en = $content->translations()->where('locale', 'en')->firstOrFail();
    $fr = $content->translations()->where('locale', 'fr')->firstOrFail();

    $this->travelTo(now()->startOfSecond());
    app(ToggleTranslationStatus::class)->handle($en, PublishStatus::Published);

    expect($en->fresh()->isPublished())->toBeTrue()
        ->and($en->fresh()->published_at?->equalTo(now()))->toBeTrue()
        ->and($fr->fresh()->isPublished())->toBeFalse();

    app(ToggleTranslationStatus::class)->handle($en, PublishStatus::Draft);
    expect($en->fresh()->isPublished())->toBeFalse();
});

it('validates dates and status when saving a translation', function (array $attrs): void {
    expect(fn () => savePage(['en' => ['title' => 'Page', ...$attrs]]))->toThrow(ValidationException::class);
})->with([
    'bad status' => [['status' => 'archived']],
    'expires before publish' => [['status' => 'published', 'published_at' => '2030-01-02 00:00:00', 'expires_at' => '2030-01-01 00:00:00']],
    'long meta' => [['meta_description' => str_repeat('x', 321)]],
    'long title' => [['title' => str_repeat('x', 256)]],
]);

it('stores dates in UTC from the user timezone', function (): void {
    $content = savePage(['en' => ['title' => 'Page', 'status' => 'published', 'published_at' => '2030-06-01 12:00:00']]);

    expect($content->translations()->firstOrFail()->published_at?->toDateTimeString())->toBe('2030-06-01 12:00:00');
});

it('bulk toggling reports rows without that locale', function (): void {
    $withFr = savePage(['en' => ['title' => 'A'], 'fr' => ['title' => 'A']]);
    $enOnly = savePage(['en' => ['title' => 'B']]);

    $result = app(ToggleTranslationStatus::class)->forLocale([$withFr, $enOnly], 'fr', PublishStatus::Published);

    expect($result['changed'])->toBe(1)->and($result['missing'])->toBe([$enOnly->id])
        ->and(ContentTranslation::query()->where('locale', 'fr')->firstOrFail()->status)->toBe(PublishStatus::Published);
});

it('saves content_blocks only when the type has blocks', function (): void {
    $block = [['type' => 'rich_text', 'data' => ['body' => '<p>Hello</p>']]];
    $with = savePage(['en' => ['title' => 'With', 'content_blocks' => $block]]);
    $without = savePage(['en' => ['title' => 'Without', 'content_blocks' => $block]], null, $this->types['blog']->id);

    expect($with->translations()->firstOrFail()->content_blocks)->toHaveCount(1)
        ->and($without->translations()->firstOrFail()->content_blocks)->toBeNull();
});

it('rolls everything back when a locale fails validation', function (): void {
    expect(fn () => savePage([
        'en' => ['title' => 'Fine'],
        'fr' => ['title' => str_repeat('x', 300)],
    ]))->toThrow(ValidationException::class);

    expect(Content::query()->count())->toBe(0)->and(ContentTranslation::query()->count())->toBe(0);
});
