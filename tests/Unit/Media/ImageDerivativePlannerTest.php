<?php

declare(strict_types=1);

use App\Services\Media\ImageDerivativeService;
use App\Support\Media\DerivativePlan;
use App\Support\Media\ImagePreset;

function planFor(int $w, int $h, array $preset, float $fx = 0.5, float $fy = 0.5): DerivativePlan
{
    return app(ImageDerivativeService::class)->plan($w, $h, ImagePreset::fromArray('p', $preset), $fx, $fy);
}

it('plans crop windows around the focal point (spec 05 section 3.3 examples)', function (int $w, int $h, array $preset, float $fx, float $fy, array $expected): void {
    $plan = planFor($w, $h, $preset, $fx, $fy);

    expect([$plan->cropX, $plan->cropY, $plan->cropW, $plan->cropH, $plan->outW, $plan->outH, $plan->passthrough])->toBe($expected);
})->with([
    'centre' => [1000, 500, ['mode' => 'crop', 'width' => 120, 'height' => 120], 0.5, 0.5, [250, 0, 500, 500, 120, 120, false]],
    'clamped right' => [1000, 500, ['mode' => 'crop', 'width' => 120, 'height' => 120], 0.9, 0.5, [500, 0, 500, 500, 120, 120, false]],
    'clamped left' => [1000, 500, ['mode' => 'crop', 'width' => 120, 'height' => 120], 0.1, 0.5, [0, 0, 500, 500, 120, 120, false]],
    'clamped top' => [800, 600, ['mode' => 'crop', 'width' => 400, 'height' => 200], 0.5, 0.25, [0, 0, 800, 400, 400, 200, false]],
    'clamped bottom' => [800, 600, ['mode' => 'crop', 'width' => 400, 'height' => 200], 0.5, 1.0, [0, 200, 800, 400, 400, 200, false]],
    'never upscaled' => [100, 100, ['mode' => 'crop', 'width' => 120, 'height' => 120], 0.5, 0.5, [0, 0, 100, 100, 100, 100, false]],
]);

it('plans proportional scale derivatives and never upscales', function (int $w, int $h, array $expected): void {
    $plan = planFor($w, $h, ['mode' => 'scale', 'width' => 480, 'height' => null]);

    expect([$plan->outW, $plan->outH, $plan->passthrough])->toBe($expected);
})->with([
    'landscape' => [1000, 500, [480, 240, false]],
    'passthrough' => [300, 200, [300, 200, true]],
    'tall' => [600, 3000, [480, 2400, false]],
]);

it('rejects invalid presets', function (array $data): void {
    ImagePreset::fromArray('p', $data);
})->with([
    'crop without height' => [['mode' => 'crop', 'width' => 100, 'height' => null]],
    'unknown mode' => [['mode' => 'zoom', 'width' => 100, 'height' => null]],
    'non integer width' => [['mode' => 'scale', 'width' => 'abc', 'height' => null]],
])->throws(InvalidArgumentException::class);

it('rejects a malformed handle', function (): void {
    ImagePreset::fromArray('Big Size', ['mode' => 'scale', 'width' => 100, 'height' => null]);
})->throws(InvalidArgumentException::class);

it('has an 8 character signature that changes with the geometry', function (): void {
    $a = ImagePreset::fromArray('a', ['mode' => 'crop', 'width' => 120, 'height' => 120]);
    $b = ImagePreset::fromArray('a', ['mode' => 'crop', 'width' => 150, 'height' => 150]);

    expect($a->signature())->toMatch('/^[0-9a-f]{8}$/')
        ->and($a->signature())->not->toBe($b->signature());
});
