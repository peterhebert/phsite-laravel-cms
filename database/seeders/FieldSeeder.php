<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FieldType;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use Illuminate\Database\Seeder;

class FieldSeeder extends Seeder
{
    /**
     * Seed the starter custom fields and their assignments. Idempotent on `handle`
     * and `(field, owner_type, owner_id)`; edited labels are never overwritten.
     */
    public function run(): void
    {
        $body = $this->field('body', FieldType::Richtext, 'Body');
        $description = $this->field('description', FieldType::Text, 'Description');
        $copyright = $this->field('copyright', FieldType::Text, 'Copyright');

        foreach (ContentType::query()->orderBy('id')->pluck('id') as $typeId) {
            $this->assign($body, 'content_type', $typeId, false, 1);
            $this->assign($description, 'content_type', $typeId, false, 2);
        }

        $this->assign($copyright, 'site', 1, true, 1);
    }

    private function field(string $handle, FieldType $type, string $label): Field
    {
        return Field::query()->firstOrCreate(['handle' => $handle], [
            'type' => $type,
            'label' => ['en' => $label],
            'translatable' => true,
            'multiple' => false,
        ]);
    }

    private function assign(Field $field, string $ownerType, int $ownerId, bool $required, int $position): void
    {
        FieldAssignment::query()->firstOrCreate(
            ['field_id' => $field->id, 'owner_type' => $ownerType, 'owner_id' => $ownerId],
            ['required' => $required, 'position' => $position],
        );
    }
}
