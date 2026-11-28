<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class InvalidParentTypeException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('cms.exceptions.invalid_parent_type'));
    }
}
