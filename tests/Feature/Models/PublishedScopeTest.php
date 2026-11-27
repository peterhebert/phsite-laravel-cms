<?php

declare(strict_types=1);

use App\Enums\PublicationState;
use App\Enums\PublishStatus;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\Language;
use Carbon\Carbon;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true]);
    Language::factory()->create(['code' => 'fr']);
});

/**
 * @return array<string, array{PublishStatus, ?string, ?string, bool}>
 */
function visibilityCases(): array
{
    return [
        'A published, no dates' => [PublishStatus::Published, null, null, true],
        'B published, past' => [PublishStatus::Published, '-1 day', null, true],
        'C published, exactly now' => [PublishStatus::Published, 'now', null, true],
        'D published, future' => [PublishStatus::Published, '+1 day', null, false],
        'E published, past + expired' => [PublishStatus::Published, '-2 days', '-1 day', false],
        'F published, expires exactly now' => [PublishStatus::Published, null, 'now', false],
        'G published, expires future' => [PublishStatus::Published, null, '+1 day', true],
        'H draft, past' => [PublishStatus::Draft, '-1 day', null, false],
    ];
}

function frozenNow(): Carbon
{
    return Carbon::parse('2030-06-15 12:00:00');
}

function makeCase(PublishStatus $status, ?string $publishedAt, ?string $expiresAt): ContentTranslation
{
    $now = frozenNow();

    return ContentTranslation::factory()->create([
        'locale' => 'en',
        'status' => $status,
        'published_at' => $publishedAt === null ? null : $now->copy()->modify($publishedAt),
        'expires_at' => $expiresAt === null ? null : $now->copy()->modify($expiresAt),
    ]);
}

it('returns exactly the visible translations from scopePublished', function (): void {
    $visible = [];
    foreach (visibilityCases() as [$status, $publishedAt, $expiresAt, $isVisible]) {
        $translation = makeCase($status, $publishedAt, $expiresAt);
        if ($isVisible) {
            $visible[] = $translation->id;
        }
    }

    $ids = ContentTranslation::published(frozenNow())->pluck('id')->all();

    expect($ids)->toEqualCanonicalizing($visible)->and($ids)->toHaveCount(4);
});

it('mirrors the scope with isPublished and agrees with publicationState', function (): void {
    foreach (visibilityCases() as [$status, $publishedAt, $expiresAt, $isVisible]) {
        $translation = makeCase($status, $publishedAt, $expiresAt);
        $now = frozenNow();

        expect($translation->isPublished($now))->toBe($isVisible)
            ->and(ContentTranslation::published($now)->whereKey($translation->id)->exists())->toBe($isVisible)
            ->and($translation->publicationState($now) === PublicationState::Live)->toBe($isVisible);
    }
});

it('derives the publication state', function (): void {
    $now = frozenNow();

    expect(makeCase(PublishStatus::Draft, null, null)->publicationState($now))->toBe(PublicationState::Draft)
        ->and(makeCase(PublishStatus::Published, '+1 day', null)->publicationState($now))->toBe(PublicationState::Scheduled)
        ->and(makeCase(PublishStatus::Published, '-2 days', '-1 day')->publicationState($now))->toBe(PublicationState::Expired)
        ->and(makeCase(PublishStatus::Published, null, null)->publicationState($now))->toBe(PublicationState::Live);
});

it('treats the publish window as inclusive at start and exclusive at end', function (): void {
    $translation = ContentTranslation::factory()->create([
        'locale' => 'en',
        'status' => PublishStatus::Published,
        'published_at' => Carbon::parse('2029-12-31 00:00:00'),
        'expires_at' => Carbon::parse('2030-01-02 00:00:00'),
    ]);

    $included = fn (string $at): bool => ContentTranslation::published(Carbon::parse($at))->whereKey($translation->id)->exists();

    expect($included('2029-12-30 00:00:00'))->toBeFalse()
        ->and($included('2030-01-01 00:00:00'))->toBeTrue()
        ->and($included('2030-01-02 00:00:00'))->toBeFalse();
});

it('finds contents published in a locale only', function (): void {
    $content = Content::factory()->create();
    ContentTranslation::factory()->published()->for($content)->create(['locale' => 'en']);
    ContentTranslation::factory()->draft()->for($content)->create(['locale' => 'fr']);

    expect(Content::publishedIn('fr')->get())->toBeEmpty()
        ->and(Content::publishedIn('en')->pluck('id')->all())->toBe([$content->id]);
});

it('does not resolve a soft-deleted content by path', function (): void {
    $content = Content::factory()->create();
    ContentTranslation::factory()->published()->for($content)->create(['locale' => 'en', 'path' => 'gone', 'slug' => 'gone']);
    $content->delete();

    $found = ContentTranslation::query()->published()->where('locale', 'en')->where('path', 'gone')->whereHas('content')->first();

    expect($found)->toBeNull();
});

it('casts status, dates, fields and content_blocks', function (): void {
    $translation = ContentTranslation::factory()->published()->create([
        'locale' => 'en',
        'fields' => ['body' => '<p>Hi</p>'],
        'content_blocks' => [['type' => 'hero', 'data' => ['title' => 'Hello']]],
    ])->fresh();

    expect($translation->status)->toBe(PublishStatus::Published)
        ->and($translation->published_at)->toBeInstanceOf(Carbon::class)
        ->and($translation->fields)->toBe(['body' => '<p>Hi</p>'])
        ->and($translation->content_blocks)->toBe([['type' => 'hero', 'data' => ['title' => 'Hello']]])
        ->and($translation->language->code)->toBe('en');
});

it('hides search_text and does not make it mass assignable', function (): void {
    $translation = ContentTranslation::factory()->create(['locale' => 'en']);
    $translation->forceFill(['search_text' => 'secret'])->save();

    expect($translation->fresh()->toArray())->not->toHaveKey('search_text')
        ->and($translation->isFillable('search_text'))->toBeFalse();
});
