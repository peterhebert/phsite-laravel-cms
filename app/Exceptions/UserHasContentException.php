<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class UserHasContentException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('cms.exceptions.user_has_content'));
    }
}
