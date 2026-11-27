<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class InactiveLanguageException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('cms.exceptions.language_inactive'));
    }
}
