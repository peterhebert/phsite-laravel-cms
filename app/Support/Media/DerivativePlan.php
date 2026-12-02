<?php

declare(strict_types=1);

namespace App\Support\Media;

/**
 * The source window and output size of one derivative (spec 05 section 3.3).
 */
final readonly class DerivativePlan
{
    public function __construct(
        public int $cropX,
        public int $cropY,
        public int $cropW,
        public int $cropH,
        public int $outW,
        public int $outH,
        public bool $passthrough,
    ) {}
}
