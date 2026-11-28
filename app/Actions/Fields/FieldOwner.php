<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\ContentType;
use App\Models\MediaType;
use Illuminate\Validation\ValidationException;

/**
 * The four owner kinds a field can be assigned to (spec 03 section 3.3).
 */
final class FieldOwner
{
    public const TYPES = ['content_type', 'media_type', 'site', 'user'];

    /**
     * @throws ValidationException
     */
    public static function validate(string $ownerType, ?int $ownerId): void
    {
        $valid = match ($ownerType) {
            'content_type' => $ownerId !== null && ContentType::query()->whereKey($ownerId)->exists(),
            'media_type' => $ownerId !== null && MediaType::query()->whereKey($ownerId)->exists(),
            'site' => $ownerId === 1,
            'user' => $ownerId === null,
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages(['owner' => __('cms.exceptions.invalid_owner')]);
        }
    }
}
