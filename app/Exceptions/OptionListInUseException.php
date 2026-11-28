<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class OptionListInUseException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('cms.exceptions.option_list_in_use'));
    }
}
