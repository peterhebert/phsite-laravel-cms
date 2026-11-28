<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PublishStatus;
use App\Enums\Role;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\Media;
use App\Models\MediaType;
use App\Models\SiteSettings;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local/testing demo data. Idempotent on `(locale, path)`; never run in production.
 */
class DemoContentSeeder extends Seeder
{
    private User $author;

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->author = $this->author();
            Language::query()->firstOrCreate(['code' => 'fr'], ['is_default' => false, 'is_active' => true, 'position' => 2]);

            $page = $this->type('static_page');
            $blogType = $this->type('blog');
            $entryType = $this->type('blog_entry');

            $home = $this->page($page, null, 'home', 'Home');
            $about = $this->page($page, null, 'about', 'About');
            $this->page($page, $about, 'team', 'Team', 'about/team');
            $blog = $this->page($blogType, null, 'blog', 'Blog');
            $this->page($this->type('gallery'), null, 'gallery', 'Gallery');

            $first = $this->entry($entryType, $blog, 'first-entry', 'First entry', now()->subDays(3));
            $this->entry($entryType, $blog, 'scheduled-entry', 'Scheduled entry', now()->addDays(7));
            $this->entry($entryType, $blog, 'expired-entry', 'Expired entry', now()->subDays(14), now()->subDay());
            $bilingual = $this->entry($entryType, $blog, 'bilingual-entry', 'Bilingual entry', now()->subDays(2));
            $this->translation($bilingual, 'fr', 'bilingual-entry', 'Entrée bilingue', 'blog/bilingual-entry', PublishStatus::Draft);

            $blocks = $this->page($page, null, 'blocks-demo', 'Blocks demo');
            ContentTranslation::query()->where('content_id', $blocks->id)->where('locale', 'en')->whereNull('content_blocks')->get()
                ->each(fn (ContentTranslation $t) => $t->update(['content_blocks' => $this->demoBlocks()]));

            $tag = Tag::query()->firstOrCreate(['slug' => 'demo'], ['name' => ['en' => 'Demo', 'fr' => 'Démo']]);
            $tag->contents()->syncWithoutDetaching([$first->id, $bilingual->id]);

            $this->attachImage($first);

            SiteSettings::query()->updateOrCreate(['id' => 1], [
                'home_content_id' => $home->id,
                'webmaster_id' => $this->author->id,
                'editor_id' => $this->author->id,
            ]);
        });
    }

    /**
     * One hero, one rich text and one call-to-action block (spec 03 section 5.3).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private function demoBlocks(): array
    {
        return [
            ['type' => 'hero', 'data' => ['heading' => 'Welcome', 'subheading' => 'Lorem demonstrationem ipsum dolor sit amet.', 'alignment' => 'center']],
            ['type' => 'rich_text', 'data' => ['body' => '<p>Lorem demonstrationem ipsum dolor sit amet, consectetur adipiscing elit.</p>']],
            ['type' => 'call_to_action', 'data' => ['heading' => 'Get in touch', 'button_label' => 'Contact', 'button_url' => '/about', 'style' => 'primary']],
        ];
    }

    private function author(): User
    {
        $admin = User::query()->where('role', Role::Admin->value)->orderBy('id')->first();
        if ($admin !== null) {
            return $admin;
        }

        $admin = new User(['name' => 'Demo Admin', 'email' => 'demo-admin@example.com', 'password' => 'password']);
        $admin->role = Role::Admin;
        $admin->save();

        return $admin;
    }

    private function type(string $handle): ContentType
    {
        return ContentType::query()->where('handle', $handle)->firstOrFail();
    }

    /**
     * Find or create a published English content by its `(locale, path)`.
     */
    private function page(ContentType $type, ?Content $parent, string $slug, string $title, ?string $path = null): Content
    {
        $path ??= $slug;
        $existing = ContentTranslation::query()->where('locale', 'en')->where('path', $path)->first();
        if ($existing !== null) {
            return $existing->content;
        }

        $content = $this->createContent($type, $parent);
        $this->translation($content, 'en', $slug, $title, $path, PublishStatus::Published);

        return $content;
    }

    private function entry(ContentType $type, Content $blog, string $slug, string $title, CarbonInterface $publishedAt, ?CarbonInterface $expiresAt = null): Content
    {
        $path = 'blog/'.$slug;
        $existing = ContentTranslation::query()->where('locale', 'en')->where('path', $path)->first();
        if ($existing !== null) {
            return $existing->content;
        }

        $content = $this->createContent($type, $blog);
        $this->translation($content, 'en', $slug, $title, $path, PublishStatus::Published, $publishedAt, $expiresAt);

        return $content;
    }

    private function createContent(ContentType $type, ?Content $parent): Content
    {
        return Content::query()->create([
            'content_type_id' => $type->id,
            'parent_id' => $parent?->id,
            'user_id' => $this->author->id,
            'position' => Content::query()->where('parent_id', $parent?->id)->count() + 1,
        ]);
    }

    private function translation(Content $content, string $locale, string $slug, string $title, string $path, PublishStatus $status, ?CarbonInterface $publishedAt = null, ?CarbonInterface $expiresAt = null): void
    {
        ContentTranslation::query()->firstOrCreate(['locale' => $locale, 'path' => $path], [
            'content_id' => $content->id,
            'title' => $title,
            'slug' => $slug,
            'status' => $status,
            'published_at' => $publishedAt,
            'expires_at' => $expiresAt,
        ]);
    }

    private function attachImage(Content $content): void
    {
        $image = Media::query()->firstOrCreate(['disk' => 'media', 'path' => 'demo/demo-image.jpg'], [
            'media_type_id' => MediaType::query()->where('handle', 'image')->value('id'),
            'directory' => 'demo',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 800,
            'height' => 600,
            'uploaded_by' => $this->author->id,
        ]);
        $content->media()->syncWithoutDetaching([$image->id => ['position' => 1]]);
    }
}
