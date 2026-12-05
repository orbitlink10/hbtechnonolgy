<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    public function test_uploaded_product_image_is_served_without_a_storage_link(): void
    {
        Storage::fake('public');
        $image = UploadedFile::fake()->image('photo.png', 20, 20);
        Storage::disk('public')->put('products/123/photo.png', file_get_contents($image->getRealPath()));

        $this->get('/storage/products/123/photo.png')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_missing_images_and_non_image_files_are_not_served(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/123/script.php', '<?php echo "private";');

        $this->get('/storage/products/123/missing.webp')->assertNotFound();
        $this->get('/storage/products/123/script.php')->assertForbidden();
    }
}
