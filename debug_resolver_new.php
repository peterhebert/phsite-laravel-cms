<?php

require_once __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Media;
use App\Services\Media\RichtextMediaResolver;

$media = Media::factory()->image()->create();
echo "Created media: id={$media->id}, is_published={$media->is_published}, mime_type={$media->mime_type}\n";

$resolver = new RichtextMediaResolver();
$reflection = new ReflectionClass(RichtextMediaResolver::class);
$method = $reflection->getMethod('loadPublishedMedia');
$method->setAccessible(true);
$mediaMap = $method->invoke($resolver, [$media->id], 'en');

echo "Media map keys: " . implode(', ', array_keys($mediaMap)) . "\n";
echo "Media map for our id: ";
var_dump($mediaMap[$media->id] ?? 'NOT FOUND');
echo "Full media model: ";
var_dump(Media::find($media->id));

<?php

require_once __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Media;
use App\Services\Media\RichtextMediaResolver;

$media = Media::factory()->image()->create();
echo "Created media: id={$media->id}, is_published={$media->is_published}, mime_type={$media->mime_type}\n";

$raster = [ $media->id => ['id' => $media->id, 'is_published' => true] ];
$external = [];
$local = [];

$merged = array_merge($raster, $external, $local);
echo "array_merge result keys: " . implode(', ', array_keys($merged)) . "\n";
echo "array_merge lookup by id: ";
var_dump(isset($merged[$media->id]));
echo "Direct lookup by id: ";
var_dump($merged[$media->id] ?? 'NOT FOUND');
echo "Union result keys: " . implode(', ', array_keys($raster + $external + $local)) . "\n";

// Now test the resolve method
$html = '<p>Hello <cms-media id="' . $media->id . '" size="medium"></cms-media> world</p>';
$result = RichtextMediaResolver::resolve($html, app()->getLocale());
echo "Result: " . $result->toHtml() . "\n";

// Now test the resolve method
$html = '<p>Hello <cms-media id="' . $media->id . '" size="medium"></cms-media> world</p>';
$result = $resolver->resolve($html, app()->getLocale());
echo "Result: " . $result->toHtml() . "\n";
