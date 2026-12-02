<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\SiteSettings;
use App\Support\Media\ImagePreset;
use Filament\Forms\Components\Field;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Focal point picker for image media (spec 05 section 3.2).
 * Shown only when the record represents a raster image.
 * Bound to the state paths `focal_x` and `focal_y`.
 */
class FocalPointPicker extends Field
{
    protected string $view = 'filament.forms.components.focal-point-picker';

    protected ?string $description = 'Click the image to set the focal point, or use the numeric inputs. Arrow keys move by 0.01 (Shift: 0.1).';

    protected ?string $label = 'Focal point';

    /**
     * @return Collection<string, ImagePreset>
     */
    protected function getCropPresets(): Collection
    {
        return collect(SiteSettings::get()->imagePresets())
            ->filter(fn (ImagePreset $preset) => $preset->isCrop());
    }

    protected function getRenderable(): View|string
    {
        $record = $this->getOwnerRecord();
        $isImage = $record?->isImage();

        if (! $isImage) {
            return '';
        }

        return view($this->getView(), [
            'field' => $this,
            'record' => $record,
            'cropPresets' => $this->getCropPresets(),
        ]);
    }

    protected function mutateStateFromArray(array $data): void
    {
        //
    }

    protected function mutateStateFromSingleMixed(mixed $data): void
    {
        //
    }
}