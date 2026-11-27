<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Derived (never stored) publication state of a content translation.
 * Must always agree with ContentTranslation::scopePublished().
 */
enum PublicationState: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Expired = 'expired';
}
