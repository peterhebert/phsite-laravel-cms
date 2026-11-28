<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class ReservedSlugException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('cms.exceptions.reserved_slug'));
    }
}
