<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Access;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Individual product photos (Products → Photos), local "public" disk storage,
 * the /storage fallback for hosts without symbolic links, and public display.
 */
class ProductPhotoStorageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function jpegBytes(): string
    {
        $im = imagecreatetruecolor(12, 12);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    private function photo(string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->jpegBytes());
    }

    private function publishedProduct(array $attributes = []): Product
    {
        $category = Category::factory()->create(['is_active' => true]);

        return Product::factory()->create(['status' => 'published', 'category_id' => $category->id] + $attributes);
    }

    public function test_storage_uses_the_local_public_disk_without_cloud_credentials(): void
    {
        $this->assertSame('local', config('filesystems.disks.public.driver'));
        $this->assertSame(storage_path('app/public'), config('filesystems.disks.public.root'));
        $this->assertStringEndsWith('/storage', config('filesystems.disks.public.url'));
        $this->assertFalse(config('filesystems.disks.local.serve'), 'Private files are never served over the web');
        $this->assertSame('local', config('livewire.temporary_file_upload.disk'), 'Unvalidated uploads stay private');
        $this->assertSame(4096, config('lincare.product_images.max_kb'));
        $this->assertFalse(class_exists(\Aws\S3\S3Client::class) && filled(env('AWS_ACCESS_KEY_ID')), 'No AWS keys needed');
    }

    public function test_manager_uploads_a_photo_for_a_product_without_one(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->assertActionVisible(TestAction::make('managePhotos')->table($product))
            ->callAction(TestAction::make('managePhotos')->table($product), ['photos' => [$this->photo()]])
            ->assertHasNoFormErrors();

        $image = $product->images()->sole();
        $this->assertMatchesRegularExpression('#^products/[A-Za-z0-9]{40}\.jpg$#', $image->path, 'Unique generated name under products/');
        Storage::disk('public')->assertExists($image->path);
        $this->assertStringEndsWith('/storage/'.$image->path, $product->fresh()->primary_image_url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.photos_updated', 'auditable_id' => $product->id]);
    }

    public function test_changing_a_photo_deletes_the_old_file_only_after_saving(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/old.jpg', $this->jpegBytes());
        $product->images()->create(['path' => 'products/old.jpg']);

        // Replace: the old photo is removed from the field and a new one is added.
        Livewire::actingAs($manager)->test(ListProducts::class)
            ->mountAction(TestAction::make('managePhotos')->table($product))
            ->setActionData(['photos' => [$this->photo('new.jpg')]])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $image = $product->images()->sole();
        $this->assertNotSame('products/old.jpg', $image->path);
        Storage::disk('public')->assertExists($image->path);
        Storage::disk('public')->assertMissing('products/old.jpg');
    }

    public function test_removing_all_photos_deletes_the_records_and_files(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/a.jpg', $this->jpegBytes());
        $product->images()->create(['path' => 'products/a.jpg']);

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->mountAction(TestAction::make('managePhotos')->table($product))
            ->setActionData(['photos' => []])
            ->callMountedAction();

        $this->assertSame(0, $product->images()->count());
        Storage::disk('public')->assertMissing('products/a.jpg');
    }

    public function test_a_failed_save_keeps_the_old_photo_and_discards_the_new_upload(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/old.jpg', $this->jpegBytes());
        $product->images()->create(['path' => 'products/old.jpg']);
        ProductImage::creating(fn () => throw new \RuntimeException('database unavailable'));

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->mountAction(TestAction::make('managePhotos')->table($product))
            ->setActionData(['photos' => [$this->photo('new.jpg')]])
            ->callMountedAction()
            ->assertNotified('Photos not saved');

        $this->assertSame(['products/old.jpg'], $product->images()->pluck('path')->all());
        Storage::disk('public')->assertExists('products/old.jpg');
        $this->assertSame(['products/old.jpg'], Storage::disk('public')->allFiles('products'), 'The new upload was cleaned up');
    }

    public function test_a_script_disguised_as_an_image_is_refused(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        $disguised = UploadedFile::fake()->createWithContent('photo.jpg', "<?php echo shell_exec(\$_GET['c']); ?>");

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->callAction(TestAction::make('managePhotos')->table($product), ['photos' => [$disguised]])
            ->assertHasFormErrors(['photos']);

        $this->assertSame(0, $product->images()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('products'));
    }

    public function test_oversized_photos_are_refused_using_the_configured_limit(): void
    {
        config(['lincare.product_images.max_kb' => 100]);
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        $big = UploadedFile::fake()->createWithContent('big.jpg', $this->jpegBytes())->size(500);

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->callAction(TestAction::make('managePhotos')->table($product), ['photos' => [$big]])
            ->assertHasFormErrors(['photos']);

        $this->assertSame(0, $product->images()->count());
    }

    public function test_staff_without_product_rights_and_customers_cannot_manage_photos(): void
    {
        $product = Product::factory()->create();

        Livewire::actingAs($this->userWithRole(Access::CUSTOMER_CARE))->test(ListProducts::class)
            ->assertActionHidden(TestAction::make('managePhotos')->table($product));

        $customer = $this->userWithRole(Access::CUSTOMER);
        $this->actingAs($customer)->get('/admin/products')->assertForbidden();
    }

    public function test_storage_fallback_serves_public_images_only(): void
    {
        Storage::disk('public')->put('products/ok.jpg', $this->jpegBytes());
        Storage::disk('public')->put('products/evil.php', '<?php phpinfo();');
        Storage::disk('public')->put('products/fake.jpg', '<?php phpinfo();');
        Storage::disk('local')->put('imports/secret.jpg', $this->jpegBytes());

        $this->get('/storage/products/ok.jpg')->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/storage/products/evil.php')->assertNotFound();
        $this->get('/storage/products/fake.jpg')->assertNotFound();
        $this->get('/storage/products/missing.jpg')->assertNotFound();
        $this->get('/storage/../private/imports/secret.jpg')->assertNotFound();
        $this->get('/storage/products/..%2F..%2Fprivate%2Fimports%2Fsecret.jpg')->assertNotFound();
        $this->get('/storage/.htaccess')->assertNotFound();
    }

    public function test_public_pages_show_photos_and_a_placeholder_when_missing(): void
    {
        $withPhoto = $this->publishedProduct(['name' => 'Photo Rice']);
        Storage::disk('public')->put('products/rice.jpg', $this->jpegBytes());
        $withPhoto->images()->create(['path' => 'products/rice.jpg', 'alt' => 'Photo Rice']);
        $without = $this->publishedProduct(['name' => 'Plain Beans']);

        $this->get(route('shop.product', $withPhoto->slug))->assertOk()->assertSee('/storage/products/rice.jpg', false);
        $this->get(route('shop.product', $without->slug))->assertOk()->assertSee('No photo yet')->assertDontSee('<img src=""', false);

        // A photo whose file went missing on the server falls back to the placeholder in the browser.
        $this->assertFileExists(public_path('images/product-placeholder.svg'));
        $this->assertStringContainsString('product-placeholder.svg', file_get_contents(public_path('js/app.js')));
    }

    public function test_public_storage_folder_refuses_to_run_scripts(): void
    {
        $htaccess = file_get_contents(storage_path('app/public/.htaccess'));
        $this->assertStringContainsString('php', $htaccess);
        $this->assertStringContainsString('Require all denied', $htaccess);
    }
}
