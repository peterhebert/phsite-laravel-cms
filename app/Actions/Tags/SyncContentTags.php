<?php

declare(strict_types=1);

namespace App\Actions\Tags;

use App\Models\Content;
use App\Models\Language;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SyncContentTags
{
    /**
     * Sync the content's tags. Integers are existing tag ids; strings are slugs, created on demand
     * with the slug as default-locale name (spec 04 section 3.3).
     *
     * @param  array<int, int|string>  $tags
     *
     * @throws ValidationException
     */
    public function handle(Content $content, array $tags): void
    {
        $ids = [];
        $slugs = [];

        foreach ($tags as $tag) {
            if (is_int($tag) || (ctype_digit($tag) && Tag::query()->whereKey((int) $tag)->exists())) {
                $ids[] = (int) $tag;
            } else {
                $slugs[] = (string) $tag;
            }
        }

        $slugs = array_values(array_unique($slugs));

        Validator::make(['tags' => $slugs], ['tags.*' => ['string', 'max:100', 'alpha_dash', 'lowercase']])->validate();

        DB::transaction(function () use ($content, $ids, $slugs): void {
            foreach ($slugs as $slug) {
                $ids[] = Tag::query()->firstOrCreate(['slug' => $slug], ['name' => [Language::defaultCode() => $slug]])->id;
            }

            $content->tags()->sync(array_values(array_unique($ids)));
        });
    }
}
