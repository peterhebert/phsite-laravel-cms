<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class FieldInUseException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('cms.exceptions.field_in_use'));
    }
}
