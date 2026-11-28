<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Mirrors the legacy `data_types` list (spec 03 section 2.2). Only meaningful for `text` fields.
 */
enum FieldDataType: string
{
    case Alpha = 'alpha';
    case AlphaNumeric = 'alpha_numeric';
    case AlphaDash = 'alpha_dash';
    case AlphaNumSpaces = 'alpha_num_spaces';
    case Numeric = 'numeric';
    case Integer = 'integer';
    case Natural = 'natural';
    case NaturalNoZero = 'natural_no_zero';
    case Email = 'email';
    case Emails = 'emails';
    case Ip = 'ip';
    case Date = 'date';
    case Timezone = 'timezone';
    case Language = 'language';
    case Url = 'url';
    case PathDir = 'path_dir';
    case PathFile = 'path_file';
}
