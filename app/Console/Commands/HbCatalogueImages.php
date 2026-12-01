<?php

namespace App\Console\Commands;

use App\Services\ImageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HbCatalogueImages extends Command
{
    protected $signature = 'hb:catalogue:images
        {--file= : Catalogue snapshot path (default: storage/app/imports/hb/catalogue.json)}
        {--out= : Image manifest path (default: storage/app/imports/hb/images.json)}
        {--limit= : Limit product images (for testing)}
        {--only-missing : Skip files that already exist}
        {--sleep=20 : Milliseconds between image requests}';

    protected $description = 'Download HB source images into public storage and write a verified image manifest for the importer';

    private array $failures = [];

    private array $manifest = [
        'meta' => [],
        'brands' => [],
        'categories' => [],
        'products' => [],
    ];

    public function handle(): int
    {
        $snapshotPath = $this->option('file') ?: storage_path('app/imports/hb/catalogue.json');

        if (! File::exists($snapshotPath)) {
            $this->error('Catalogue snapshot not found at '.$snapshotPath.'. Run hb:catalogue:fetch first.');

            return self::FAILURE;
        }

        $snapshot = json_decode((string) File::get($snapshotPath), true);

        if (! is_array($snapshot)) {
            $this->error('The catalogue snapshot is not valid JSON.');

            return self::FAILURE;
        }

        $sleep = max(0, (int) $this->option('sleep'));
        $onlyMissing = (bool) $this->option('only-missing');
        $limit = (int) $this->option('limit');

        $this->downloadSiteAssets($onlyMissing, $sleep);
        $this->downloadBrandLogos($snapshot['brands'] ?? [], $onlyMissing, $sleep);
        $this->downloadCategoryImages($snapshot['categories'] ?? [], $onlyMissing, $sleep);
        $this->downloadProductImages($snapshot['products'] ?? [], $onlyMissing, $sleep, $limit);

        $path = $this->option('out') ?: storage_path('app/imports/hb/images.json');
        File::ensureDirectoryExists(dirname($path));
        $this->manifest['meta'] = [
            'source_snapshot' => $snapshotPath,
            'downloaded_at' => now()->toIso8601String(),
            'failures' => $this->failures,
        ];
        File::put($path, json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->newLine();
        $this->info('Image manifest written to '.$path);
        $this->table(['Metric', 'Count'], [
            ['Brand logos', count($this->manifest['brands'])],
            ['Category images', count($this->manifest['categories'])],
            ['Product images', count($this->manifest['products'])],
            ['Failures', count($this->failures)],
        ]);

        return self::SUCCESS;
    }

    private function downloadSiteAssets(bool $onlyMissing, int $sleep): void
    {
        $assets = [
            'logo' => ['https://hbtechnology.co.ke/assets/img/logos/logo.png', public_path('images/hb-logo.png')],
            'favicon' => ['https://hbtechnology.co.ke/assets/img/logos/favicon.ico', public_path('images/hb-favicon.ico')],
        ];

        foreach ($assets as $name => [$url, $destination]) {
            if ($onlyMissing && File::exists($destination)) {
                continue;
            }

            try {
                $response = $this->request($url);
                File::ensureDirectoryExists(dirname($destination));
                File::put($destination, $response->body());
                $this->line('  Site asset saved: '.$name);
            } catch (RuntimeException $exception) {
                $this->failures[] = 'site asset '.$name.': '.$exception->getMessage();
                $this->warn('  Site asset '.$name.' failed: '.$exception->getMessage());
            }

            $this->pause($sleep);
        }

        $og = public_path('images/hb-og.jpg');
        if (! $onlyMissing || ! File::exists($og)) {
            try {
                $response = $this->request('https://hbtechnology.co.ke/uploads/img/slides/laptops.jpg');
                $temporary = tempnam(sys_get_temp_dir(), 'hbog');
                File::put($temporary, $response->body());
                $this->makeOpenGraphImage($temporary, $og);
                @unlink($temporary);
                $this->line('  Site asset saved: og image');
            } catch (RuntimeException $exception) {
                $this->failures[] = 'og image: '.$exception->getMessage();
                $this->warn('  OG image failed: '.$exception->getMessage());
            }
        }
    }

    private function makeOpenGraphImage(string $source, string $destination): void
    {
        $contents = File::get($source);
        $image = @imagecreatefromstring($contents);

        if (! $image) {
            throw new RuntimeException('Could not decode the OG source image.');
        }

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);
        $targetWidth = 1200;
        $targetHeight = 630;
        $sourceRatio = $sourceWidth / $sourceHeight;
        $targetRatio = $targetWidth / $targetHeight;

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $srcX = (int) round(($sourceWidth - $cropWidth) / 2);
            $srcY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $srcX = 0;
            $srcY = (int) round(($sourceHeight - $cropHeight) / 2);
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $targetWidth, $targetHeight, $cropWidth, $cropHeight);
        File::ensureDirectoryExists(dirname($destination));
        imagejpeg($canvas, $destination, 82);
        imagedestroy($canvas);
        imagedestroy($image);
    }

    private function downloadBrandLogos(array $brands, bool $onlyMissing, int $sleep): void
    {
        foreach ($brands as $brand) {
            $slug = (string) ($brand['slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            $existing = $this->manifest['brands'][$slug] ?? null;

            if ($onlyMissing && $existing && File::exists(public_path('storage/'.$existing['path']))) {
                continue;
            }

            $candidates = $brand['logo_candidates'] ?? [];

            foreach ($candidates as $url) {
                try {
                    $response = $this->request($url);
                    $result = $this->storeRaster($response, 'brands/hb', $slug);
                    $this->manifest['brands'][$slug] = $result + [
                        'source_url' => $url,
                        'credit' => 'HB Technology Limited brand asset',
                    ];
                    $this->line('  Brand logo: '.$slug);
                    break;
                } catch (RuntimeException) {
                    continue;
                }
            }

            if (! isset($this->manifest['brands'][$slug])) {
                $this->failures[] = 'brand logo '.$slug.': no usable source file';
                $this->warn('  Brand logo unavailable: '.$slug);
            }

            $this->pause($sleep);
        }
    }

    private function downloadCategoryImages(array $categories, bool $onlyMissing, int $sleep): void
    {
        foreach ($categories as $category) {
            $slug = (string) ($category['slug'] ?? '');
            $url = $category['source_image'] ?? null;

            if ($slug === '' || ! $url) {
                continue;
            }

            $existing = $this->manifest['categories'][$slug] ?? null;

            if ($onlyMissing && $existing && File::exists(public_path('storage/'.$existing['path']))) {
                continue;
            }

            try {
                $response = $this->request($url);
                $result = $this->storeRaster($response, 'categories/hb', $slug);
                $this->manifest['categories'][$slug] = $result + [
                    'source_url' => $url,
                    'credit' => 'HB Technology Limited category image',
                ];
                $this->line('  Category image: '.$slug);
            } catch (RuntimeException $exception) {
                $this->failures[] = 'category image '.$slug.': '.$exception->getMessage();
                $this->warn('  Category image failed: '.$slug);
            }

            $this->pause($sleep);
        }
    }

    private function downloadProductImages(array $products, bool $onlyMissing, int $sleep, int $limit = 0): void
    {
        $processed = 0;

        foreach ($products as $product) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }

            $sourceId = (int) ($product['source_id'] ?? 0);

            if ($sourceId <= 0) {
                continue;
            }

            $existing = $this->manifest['products'][$sourceId] ?? null;
            $mainUrl = $product['image_url'] ?? $product['thumbnail_url'] ?? null;

            if ($mainUrl === null || $mainUrl === '') {
                $this->manifest['products'][$sourceId] = ['missing' => true];
                $this->failures[] = 'product '.$sourceId.': no image URL';
                continue;
            }

            if ($onlyMissing && $existing && ! empty($existing['main']) && File::exists(public_path('storage/'.$existing['main']['path']))) {
                continue;
            }

            try {
                $response = $this->request($mainUrl);
                $main = $this->storeRaster($response, 'products/hb/'.$sourceId, 'main');
                $entry = [
                    'main' => $main + [
                        'source_url' => $mainUrl,
                        'credit' => 'HB Technology Limited catalogue image',
                        'rights_note' => 'Source image published on the HB Technology product listing.',
                    ],
                    'gallery' => [],
                ];

                foreach (array_slice($product['gallery'] ?? [], 0, 5) as $index => $galleryUrl) {
                    if (! is_string($galleryUrl) || $galleryUrl === '' || $galleryUrl === $mainUrl) {
                        continue;
                    }

                    try {
                        $galleryResponse = $this->request($galleryUrl);
                        $gallery = $this->storeRaster($galleryResponse, 'products/hb/'.$sourceId, 'gallery-'.($index + 1));
                        $entry['gallery'][] = $gallery + [
                            'source_url' => $galleryUrl,
                            'credit' => 'HB Technology Limited catalogue image',
                        ];
                    } catch (RuntimeException $exception) {
                        $this->failures[] = 'product gallery '.$sourceId.': '.$exception->getMessage();
                    }

                    $this->pause($sleep);
                }

                $this->manifest['products'][$sourceId] = $entry;
                $processed++;

                if ($processed % 50 === 0) {
                    $this->line('  Product images processed: '.$processed);
                }
            } catch (RuntimeException $exception) {
                $this->failures[] = 'product '.$sourceId.': '.$exception->getMessage();
                $this->warn('  Product image failed: '.$sourceId.' — '.$exception->getMessage());
            }

            $this->pause($sleep);
        }
    }

    /**
     * @return array{path:string,width:int,height:int,size:int,mime:string}
     */
    private function storeRaster(\Illuminate\Http\Client\Response $response, string $directory, string $basename): array
    {
        $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/x-icon', 'image/vnd.microsoft.icon'], true)) {
            throw new RuntimeException('Unexpected content type '.$mime);
        }

        $extension = match ($mime) {
            'image/webp' => 'webp',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/x-icon', 'image/vnd.microsoft.icon' => 'ico',
            default => 'jpg',
        };

        $temporary = tempnam(sys_get_temp_dir(), 'hbimg');
        File::put($temporary, $response->body());

        try {
            $dimensions = @getimagesize($temporary);
            $width = (int) ($dimensions[0] ?? 0);
            $height = (int) ($dimensions[1] ?? 0);

            if ($width < 10 || $height < 10) {
                throw new RuntimeException('Image dimensions are invalid.');
            }

            $destinationDirectory = storage_path('app/public/'.$directory);
            File::ensureDirectoryExists($destinationDirectory);
            $filename = $basename.'.'.$extension;
            $destination = $destinationDirectory.'/'.$filename;

            if ($mime === 'image/jpeg' || $mime === 'image/png' || $mime === 'image/webp') {
                $image = @imagecreatefromstring(File::get($temporary));

                if ($image) {
                    $max = 1600;
                    if ($width > $max || $height > $max) {
                        $ratio = min($max / $width, $max / $height);
                        $newWidth = (int) round($width * $ratio);
                        $newHeight = (int) round($height * $ratio);
                        $resized = imagecreatetruecolor($newWidth, $newHeight);
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                        imagedestroy($image);
                        $image = $resized;
                        $width = $newWidth;
                        $height = $newHeight;
                    }

                    if (! imageistruecolor($image)) {
                        imagepalettetotruecolor($image);
                    }
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                    $webpDestination = $destinationDirectory.'/'.$basename.'.webp';
                    $written = imagewebp($image, $webpDestination, 82);
                    imagedestroy($image);

                    if ($written && File::exists($webpDestination)) {
                        $extension = 'webp';
                        $filename = $basename.'.webp';
                        $destination = $webpDestination;
                        $mime = 'image/webp';
                    } else {
                        File::copy($temporary, $destination);
                    }
                } else {
                    File::copy($temporary, $destination);
                }
            } else {
                File::copy($temporary, $destination);
            }

            if (! File::exists($destination)) {
                throw new RuntimeException('The image could not be written to public storage.');
            }

            return [
                'path' => $directory.'/'.$filename,
                'width' => $width,
                'height' => $height,
                'size' => (int) filesize($destination),
                'mime' => $mime,
            ];
        } finally {
            @unlink($temporary);
        }
    }

    private function request(string $url): \Illuminate\Http\Client\Response
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (! in_array($host, (array) config('hb.source_hosts'), true)) {
            throw new RuntimeException('Blocked non-source host: '.$host);
        }

        $response = Http::withHeaders([
            'User-Agent' => (string) config('hb.user_agent'),
            'Accept' => 'image/avif,image/webp,image/png,image/jpeg,image/*;q=0.8',
        ])->timeout(60)->retry(1, 400)->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status().' for '.$url);
        }

        return $response;
    }

    private function pause(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
