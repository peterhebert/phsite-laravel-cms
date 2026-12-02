<?php

declare(strict_types=1);

namespace App\Support\Media;

enum PresetMode: string
{
    case Scale = 'scale';
    case Crop = 'crop';
}
