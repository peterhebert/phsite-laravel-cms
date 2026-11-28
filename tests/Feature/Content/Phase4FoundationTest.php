<?php

declare(strict_types=1);

use App\Exceptions\ContentHasChildrenException;
use App\Exceptions\ContentTypeRuleException;
use App\Exceptions\InvalidParentTypeException;
use App\Exceptions\MissingParentTranslationException;
use App\Exceptions\ParentCycleException;
use App\Exceptions\ReservedSlugException;

it('configures reserved slugs, content limits and nav cache ttl', function (): void {
    expect(config('cms.reserved_slugs'))->toBe(['admin', 'search', 'feed', 'media', 'tag', 'storage', 'build', 'up', 'livewire', 'login'])
        ->and(config('cms.content'))->toBe(['max_depth' => 8, 'recent_limit' => 5, 'nav_depth' => 2])
        ->and(config('cms.nav_cache_ttl'))->toBe(3600);
});

it('defines translated domain exceptions', function (string $class): void {
    $exception = new $class;

    expect($exception)->toBeInstanceOf(DomainException::class)
        ->and($exception->getMessage())->not->toStartWith('cms.');
})->with([
    ParentCycleException::class,
    InvalidParentTypeException::class,
    MissingParentTranslationException::class,
    ReservedSlugException::class,
    ContentHasChildrenException::class,
    ContentTypeRuleException::class,
]);
