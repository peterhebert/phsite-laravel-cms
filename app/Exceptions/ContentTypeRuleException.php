<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

class ContentTypeRuleException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('cms.exceptions.content_type_rule'));
    }
}
