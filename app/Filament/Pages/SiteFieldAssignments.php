<?php

declare(strict_types=1);

namespace App\Filament\Pages;

class SiteFieldAssignments extends FieldAssignmentsPage
{
    protected static ?string $slug = 'site-fields';

    protected static ?string $title = 'Site fields';

    protected static ?int $navigationSort = 30;

    protected function owner(): array
    {
        return ['site', 1];
    }
}
