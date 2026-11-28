<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class ParentCycleException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('cms.exceptions.parent_cycle'));
    }
}
