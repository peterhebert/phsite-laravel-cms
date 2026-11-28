<?php

declare(strict_types=1);

use App\Exceptions\InvalidParentTypeException;
use App\Exceptions\MissingParentTranslationException;
use App\Exceptions\ParentCycleException;
use App\Models\Content;
use App\Rules\ContentParentRules;
use App\Rules\ContentParentValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->types = contentFixtures();
    $this->validator = app(ContentParentValidator::class);
});

it('requires a parent of the configured type for a typed child', function (): void {
    $blog = makeContent($this->types['blog'], 'news');
    $page = makeContent($this->types['page'], 'about');

    $this->validator->assert(null, $this->types['entry'], $blog);

    expect(fn () => $this->validator->assert(null, $this->types['entry'], $page))->toThrow(InvalidParentTypeException::class)
        ->and(fn () => $this->validator->assert(null, $this->types['entry'], null))->toThrow(InvalidParentTypeException::class);
});

it('keeps pages out of index contents but allows them under other pages and at the root', function (): void {
    $blog = makeContent($this->types['blog'], 'news');
    $gallery = makeContent($this->types['gallery'], 'pics');
    $page = makeContent($this->types['page'], 'about');

    $this->validator->assert(null, $this->types['page'], null);
    $this->validator->assert(null, $this->types['page'], $page);

    expect(fn () => $this->validator->assert(null, $this->types['page'], $blog))->toThrow(InvalidParentTypeException::class)
        ->and(fn () => $this->validator->assert(null, $this->types['page'], $gallery))->toThrow(InvalidParentTypeException::class);
});

it('rejects cycles through self and descendants', function (): void {
    $a = makeContent($this->types['page'], 'a');
    $b = makeContent($this->types['page'], 'b', $a);
    $c = makeContent($this->types['page'], 'c', $b);

    expect(fn () => $this->validator->assert($a, $this->types['page'], $c))->toThrow(ParentCycleException::class)
        ->and(fn () => $this->validator->assert($a, $this->types['page'], $a))->toThrow(ParentCycleException::class);

    $this->validator->assert($c, $this->types['page'], $a);
});

it('enforces the maximum depth including the content subtree', function (): void {
    config()->set('cms.content.max_depth', 3);
    $a = makeContent($this->types['page'], 'a');
    $b = makeContent($this->types['page'], 'b', $a);
    $c = makeContent($this->types['page'], 'c', $b);
    $loose = makeContent($this->types['page'], 'loose');
    $loneChild = makeContent($this->types['page'], 'child', $loose);

    expect(fn () => $this->validator->assert(null, $this->types['page'], $c))->toThrow(ValidationException::class)
        ->and(fn () => $this->validator->assert($loose, $this->types['page'], $b))->toThrow(ValidationException::class);

    $this->validator->assert($loneChild, $this->types['page'], $a);
});

it('rejects a trashed parent', function (): void {
    $parent = makeContent($this->types['page'], 'gone');
    $parent->delete();

    expect(fn () => $this->validator->assert(null, $this->types['page'], $parent))->toThrow(ValidationException::class);
});

it('requires the parent to be translated in every saved locale', function (): void {
    $parent = makeContent($this->types['page'], 'about');

    $this->validator->assert(null, $this->types['page'], $parent, ['en']);

    expect(fn () => $this->validator->assert(null, $this->types['page'], $parent, ['en', 'fr']))
        ->toThrow(MissingParentTranslationException::class, 'fr');
});

it('exposes the validator as a form rule', function (): void {
    $blog = makeContent($this->types['blog'], 'news');
    $page = makeContent($this->types['page'], 'about');

    $ok = Validator::make(['parent_id' => $blog->id], ['parent_id' => new ContentParentRules(null, $this->types['entry']->id)]);
    $bad = Validator::make(['parent_id' => $page->id], ['parent_id' => new ContentParentRules(null, $this->types['entry']->id)]);

    expect($ok->passes())->toBeTrue()->and($bad->passes())->toBeFalse();
});

it('limits allowed parents by type', function (): void {
    $blog = makeContent($this->types['blog'], 'news');
    $page = makeContent($this->types['page'], 'about');
    $gallery = makeContent($this->types['gallery'], 'pics');

    expect($this->types['entry']->allowedParentQuery()->pluck('id')->all())->toBe([$blog->id])
        ->and($this->types['page']->allowedParentQuery()->pluck('id')->all())->toBe([$page->id]);

    expect(Content::query()->roots()->count())->toBe(3)->and($gallery->isDescendantOf($page))->toBeFalse();
});
