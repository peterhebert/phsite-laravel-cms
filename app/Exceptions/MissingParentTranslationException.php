<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class MissingParentTranslationException extends DomainException
{
    public function __construct(?string $locale = null)
    {
        parent::__construct(__('cms.exceptions.missing_parent_translation', ['locale' => $locale ?? '']));
    }
}
