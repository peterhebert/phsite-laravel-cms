<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class ContentHasChildrenException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('cms.exceptions.content_has_children'));
    }
}
