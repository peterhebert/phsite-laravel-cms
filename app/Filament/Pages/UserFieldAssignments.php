<?php

declare(strict_types=1);

namespace App\Filament\Pages;

class UserFieldAssignments extends FieldAssignmentsPage
{
    protected static ?string $slug = 'user-fields';

    protected static ?string $title = 'User fields';

    protected static ?int $navigationSort = 40;

    protected function owner(): array
    {
        return ['user', null];
    }
}
