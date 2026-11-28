<?php

declare(strict_types=1);

namespace App\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Richtext = 'richtext';
    case List = 'list';
    case Media = 'media';
    case Directory = 'directory';

    public function supportsDataType(): bool
    {
        return $this === self::Text;
    }

    public function supportsLength(): bool
    {
        return in_array($this, [self::Text, self::Textarea, self::Richtext], true);
    }

    public function usesOptionList(): bool
    {
        return $this === self::List;
    }
}
