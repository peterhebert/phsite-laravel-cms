<?php

declare(strict_types=1);

use App\Actions\Content\SaveContentBlocks;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\OptionList;
use App\Models\OptionListItem;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

it('has no EAV table or fieldable columns and keeps the morph map', function (): void {
    expect(Schema::hasTable('field_values'))->toBeFalse();

    foreach (Schema::getTableListing() as $table) {
        expect(Schema::hasColumns($table, ['fieldable_type']))->toBeFalse("{$table} has fieldable_type")
            ->and(Schema::hasColumns($table, ['fieldable_id']))->toBeFalse("{$table} has fieldable_id");
    }

    expect(array_keys(Relation::morphMap()))->toBe(['content', 'content_translation', 'content_type', 'media', 'media_type', 'user', 'site']);
});

it('has no legacy field concepts in code, views, config or seeders', function (): void {
    $needles = ['c_metadata', 's_fields', 'r_fields', 'field_ref_name', 'exact_length[', "explode('|'", 'explode("|"'];

    foreach (['app', 'resources', 'routes', 'config', 'database', 'lang'] as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            if (str_ends_with($file->getFilename(), '.sqlite')) {
                continue;
            }

            foreach ($needles as $needle) {
                expect(str_contains($file->getContents(), $needle))->toBeFalse("{$file->getPathname()} references {$needle}");
            }
        }
    }
});

it('seeds fields, assignments and lists idempotently with contiguous positions', function (): void {
    config()->set('cms.admin', ['name' => 'Root', 'email' => 'root@example.com', 'password' => 'secret-pass']);
    $counts = fn (): array => [Field::query()->count(), FieldAssignment::query()->count(), OptionList::query()->count(), OptionListItem::query()->count()];

    $this->seed(DatabaseSeeder::class);
    $first = $counts();
    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($first)
        ->and(Field::query()->where('handle', 'body')->first()->assignments()->where('owner_type', 'content_type')->count())->toBe(4)
        ->and(Field::query()->where('handle', 'copyright')->first()->assignments()->where('owner_type', 'site')->count())->toBe(1);

    $owners = FieldAssignment::query()->get()->groupBy(fn (FieldAssignment $a): string => $a->owner_type.':'.$a->owner_id);

    foreach ($owners as $key => $assignments) {
        expect($assignments->pluck('position')->sort()->values()->all())->toBe(range(1, $assignments->count()), "positions of {$key}");
    }
});

it('seeds a blocks demo page that passes the block rules', function (): void {
    config()->set('cms.admin', ['name' => 'Root', 'email' => 'root@example.com', 'password' => 'secret-pass']);
    $this->seed(DatabaseSeeder::class);
    $page = ContentTranslation::query()->where('locale', 'en')->where('path', 'blocks-demo')->firstOrFail();

    expect(collect($page->content_blocks)->pluck('type')->all())->toBe(['hero', 'rich_text', 'call_to_action']);

    $stored = app(SaveContentBlocks::class)->handle($page, $page->content_blocks);

    expect($stored)->toBe($page->content_blocks);
});
