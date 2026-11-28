<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Content;
use App\Models\ContentType;
use Closure;
use DomainException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

/**
 * Form-facing wrapper around ContentParentValidator (spec 04 section 4.2).
 */
class ContentParentRules implements ValidationRule
{
    /**
     * @param  list<string>  $locales
     */
    public function __construct(
        private readonly ?Content $content,
        private readonly int $contentTypeId,
        private readonly array $locales = [],
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = ContentType::query()->find($this->contentTypeId);
        $parent = filled($value) ? Content::withTrashed()->find($value) : null;

        if ($type === null || (filled($value) && $parent === null)) {
            $fail(__('cms.content.parent_missing'));

            return;
        }

        try {
            app(ContentParentValidator::class)->assert($this->content, $type, $parent, $this->locales);
        } catch (ValidationException $e) {
            $fail((string) collect($e->errors())->flatten()->first());
        } catch (DomainException $e) {
            $fail($e->getMessage());
        }
    }
}
