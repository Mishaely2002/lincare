<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\Unit;
use App\Services\ProductExportService;
use App\Services\ProductImportService;
use App\Support\Access;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    private ProductImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(ProductImportService::class);
        $parent = Category::factory()->create(['name' => 'Grains', 'slug' => 'grains']);
        Category::factory()->create(['name' => 'Rice', 'slug' => 'rice', 'parent_id' => $parent->id]);
        Unit::factory()->create(['code' => 'kg', 'name' => 'Kilogram']);
    }

    private function makeImport(string $csv, string $mode = 'upsert', ?\App\Models\User $user = null): ProductImport
    {
        Storage::disk('local')->put('imports/test.csv', $csv);

        return ProductImport::create([
            'user_id' => ($user ?? $this->userWithRole(Access::PRODUCT_MANAGER))->id,
            'original_filename' => 'test.csv', 'path' => 'imports/test.csv', 'mode' => $mode,
        ]);
    }

    public function test_validation_reports_row_level_errors_and_nothing_is_written(): void
    {
        $csv = "sku,name,category,unit,price,barcode\n"
            ."R-1,Rice 1kg,Grains > Rice,kg,3800,111\n"           // valid
            ."R-2,Rice 2kg,Unknown,kg,abc,\n"                     // bad category + price
            ."R-1,Duplicate,rice,kg,100,\n"                       // duplicate SKU in file
            .",No sku,rice,kg,100,\n"                             // missing SKU
            ."R-3,Rice 3kg,rice,litres,500,111\n";                // unknown unit + duplicate barcode

        $import = $this->makeImport($csv);
        $this->service->validate($import);
        $import->refresh();

        $this->assertSame('validated', $import->status);
        $this->assertSame(5, $import->total_rows);
        $this->assertSame(0, $import->valid_rows); // R-1 is invalid because it is duplicated
        $this->assertSame(5, $import->invalid_rows);
        $this->assertSame(0, Product::count(), 'Validation must not write products');

        $errors = $import->rows()->pluck('errors', 'row_number');
        $this->assertStringContainsString('Category "Unknown" was not found', implode(' ', $errors[3]));
        $this->assertStringContainsString('Price must be a whole number', implode(' ', $errors[3]));
        $this->assertStringContainsString('appears more than once', implode(' ', $errors[4]));
        $this->assertStringContainsString('SKU is required', implode(' ', $errors[5]));
        $this->assertStringContainsString('Unit "litres" was not found', implode(' ', $errors[6]));
    }

    public function test_commit_creates_and_updates_by_sku_only(): void
    {
        $unrelated = Product::factory()->create(['sku' => 'OTHER-1', 'name' => 'Rice 1kg', 'price' => 999]);
        $existing = Product::factory()->create(['sku' => 'R-EXIST', 'name' => 'Old name', 'price' => 1000, 'brand' => 'Keep me']);

        $csv = "sku,name,category,unit,price,status,opening_stock,brand\n"
            ."R-NEW,Rice 5kg,rice,kg,17500,published,40,\n"
            ."R-EXIST,New name,,,1200,,,\n";

        $admin = $this->userWithRole(Access::PRODUCT_MANAGER);
        $import = $this->makeImport($csv, 'upsert', $admin);
        $this->service->validate($import);

        $row = $import->rows()->where('row_number', 3)->first();
        $this->assertSame('update', $row->action);
        $this->assertSame(['from' => 1000, 'to' => 1200], $row->changes['price']);

        $this->service->commit($import->fresh(), $admin);
        $import->refresh();

        $this->assertSame('completed', $import->status);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(1, $import->updated_count);

        $new = Product::where('sku', 'R-NEW')->firstOrFail();
        $this->assertSame('published', $new->status);
        $this->assertSame(40, $new->inventory->quantity_on_hand);

        $existing->refresh();
        $this->assertSame('New name', $existing->name);
        $this->assertSame(1200, $existing->price);
        $this->assertSame('Keep me', $existing->brand, 'Blank cells leave existing values unchanged');

        $this->assertSame(999, $unrelated->fresh()->price, 'Unrelated products are never touched');
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.price_changed', 'auditable_id' => $existing->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.committed']);
    }

    public function test_create_only_mode_rejects_existing_skus_and_flags_likely_duplicates(): void
    {
        Product::factory()->create(['sku' => 'R-1', 'name' => 'Rice 1kg']);
        $import = $this->makeImport("sku,name,category,unit,price\nR-1,X,rice,kg,1\nR-9,Rice 1kg,rice,kg,1\n", 'create');
        $this->service->validate($import);

        $rows = $import->rows()->get()->keyBy('row_number');
        $this->assertSame('invalid', $rows[2]->status);
        $this->assertSame('valid', $rows[3]->status);
        $this->assertStringContainsString('Possible duplicate', implode(' ', $rows[3]->warnings));
    }

    public function test_importer_without_price_permission_cannot_change_prices(): void
    {
        Product::factory()->create(['sku' => 'R-1', 'price' => 1000]);
        $inventoryUser = $this->userWithRole(Access::INVENTORY_MANAGER);
        $import = $this->makeImport("sku,price\nR-1,1\n", 'update', $inventoryUser);
        $this->service->validate($import);

        $this->assertStringContainsString('permission to set or change prices', implode(' ', $import->rows()->first()->errors));
    }

    public function test_fixed_rows_can_be_revalidated_and_committed(): void
    {
        $admin = $this->userWithRole(Access::PRODUCT_MANAGER);
        $import = $this->makeImport("sku,name,category,unit,price\nR-1,Rice,nope,kg,100\n", 'upsert', $admin);
        $this->service->validate($import);
        $row = $import->rows()->first();
        $this->assertSame('invalid', $row->status);

        $row->update(['data' => array_merge($row->data, ['category' => 'rice'])]);
        $this->service->revalidateRows($import->fresh(), $admin);
        $this->assertSame('valid', $row->fresh()->status);

        $this->service->commit($import->fresh(), $admin);
        $this->assertDatabaseHas('products', ['sku' => 'R-1']);
    }

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    /** @param array<string, string> $files */
    private function makeZip(array $files): string
    {
        $path = 'imports/images/test.zip';
        Storage::disk('local')->makeDirectory('imports/images');
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($path), \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return $path;
    }

    public function test_images_from_zip_are_matched_by_sku_and_listed_filenames(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole(Access::PRODUCT_MANAGER);
        $import = $this->makeImport(
            "sku,name,category,unit,price,images\n"
            ."R-1,Rice 1,rice,kg,100,\n"                          // auto-match R-1.jpg + R-1_2.jpg
            ."R-2,Rice 2,rice,kg,100,photos/front.png|R-2.jpg\n"  // explicit list, in this order
            ."R-3,Rice 3,rice,kg,100,\n",                        // no photos: still imported
            'upsert', $admin);
        $import->update(['images_zip_path' => $this->makeZip([
            'R-1_2.jpg' => $this->jpeg(), 'R-1.jpg' => $this->jpeg(),
            'photos/front.png' => (function () { $im = imagecreatetruecolor(5, 5); ob_start(); imagepng($im); return ob_get_clean(); })(),
            'R-2.jpg' => $this->jpeg(), 'notes.txt' => 'ignore me',
        ])]);

        $this->service->validate($import->fresh());
        $this->assertSame(3, $import->fresh()->valid_rows);
        $this->assertStringContainsString('R-1.jpg | R-1_2.jpg', $import->rows()->where('row_number', 2)->first()->changes['images']['to']);

        $this->service->commit($import->fresh(), $admin);

        $r1 = Product::where('sku', 'R-1')->first();
        $this->assertCount(2, $r1->images);
        Storage::disk('public')->assertExists($r1->images[0]->path);
        $r2 = Product::where('sku', 'R-2')->first();
        $this->assertStringEndsWith('.png', $r2->images[0]->path, 'Listed order is kept: front.png is the main photo');
        $this->assertCount(0, Product::where('sku', 'R-3')->first()->images);
        $this->assertSame(4, $import->fresh()->images_added); // R-1: 2 photos, R-2: 2 photos
    }

    public function test_missing_or_fake_images_are_reported_and_nothing_is_written_for_that_row(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole(Access::PRODUCT_MANAGER);
        $import = $this->makeImport(
            "sku,name,category,unit,price,images\n"
            ."R-1,Rice 1,rice,kg,100,missing.jpg\n"
            ."R-2,Rice 2,rice,kg,100,fake.jpg\n"
            ."R-3,Rice 3,rice,kg,100,ftp://example.com/a.jpg\n",
            'upsert', $admin);
        $import->update(['images_zip_path' => $this->makeZip(['fake.jpg' => 'this is not an image'])]);

        $this->service->validate($import->fresh());
        $rows = $import->rows()->get()->keyBy('row_number');
        $this->assertStringContainsString('was not found in the uploaded ZIP', implode(' ', $rows[2]->errors));
        $this->assertSame('valid', $rows[3]->status, 'Content is only checked when the file is read at commit');
        $this->assertStringContainsString('must be an http(s) link', implode(' ', $rows[4]->errors));

        $this->service->commit($import->fresh(), $admin);
        $this->assertSame('failed', $rows[3]->fresh()->status);
        $this->assertStringContainsString('not a valid JPG, PNG or WebP', implode(' ', $rows[3]->fresh()->errors));
        $this->assertDatabaseMissing('products', ['sku' => 'R-2']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_images_without_zip_are_rejected_at_validation(): void
    {
        $import = $this->makeImport("sku,name,category,unit,price,images\nR-1,Rice,rice,kg,100,R-1.jpg\n");
        $this->service->validate($import);
        $this->assertStringContainsString('no images ZIP was uploaded', implode(' ', $import->rows()->first()->errors));
    }

    public function test_import_never_replaces_existing_photos_but_fills_products_without_photos(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole(Access::PRODUCT_MANAGER);
        $withPhoto = Product::factory()->create(['sku' => 'R-1', 'price' => 1000]);
        Storage::disk('public')->put('products/old.jpg', $this->jpeg());
        $withPhoto->images()->create(['path' => 'products/old.jpg']);
        $noPhoto = Product::factory()->create(['sku' => 'R-2']);

        // Updated CSV data (new price) with a ZIP holding photos for both SKUs, and an explicit list for R-1.
        $import = $this->makeImport("sku,price,images\nR-1,1200,R-1.jpg\nR-2,,\n", 'update', $admin);
        $import->update(['images_zip_path' => $this->makeZip(['R-1.jpg' => $this->jpeg(), 'R-2.jpg' => $this->jpeg()])]);
        $this->service->validate($import->fresh());
        $row1 = $import->rows()->where('row_number', 2)->first();
        $this->assertArrayNotHasKey('images', $row1->changes);
        $this->assertStringContainsString('Photos kept', implode(' ', $row1->warnings));
        $this->assertSame('0 current image(s)', $import->rows()->where('row_number', 3)->first()->changes['images']['from']);
        $this->service->commit($import->fresh(), $admin);

        // R-1: data updated, photo untouched.
        $withPhoto->refresh();
        $this->assertSame(1200, (int) $withPhoto->price);
        $this->assertSame(['products/old.jpg'], $withPhoto->images->pluck('path')->all());
        Storage::disk('public')->assertExists('products/old.jpg');
        // R-2 had no photo: it gets the one from the ZIP.
        $noPhoto->refresh();
        $this->assertCount(1, $noPhoto->images);
        Storage::disk('public')->assertExists($noPhoto->images[0]->path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.images_imported', 'auditable_id' => $noPhoto->id]);

        $product = $noPhoto;

        // Exported image URLs fed back in are recognised as "no change".
        $urls = $product->images->map->url->implode('|');
        $again = $this->makeImport("sku,images\nR-2,{$urls}\n", 'update', $admin);
        $this->service->validate($again);
        $this->assertSame('skip', $again->rows()->first()->action);
    }

    public function test_template_and_export_round_trip(): void
    {
        Product::factory()->create(['sku' => 'EXP-1', 'name' => 'Exported', 'tags' => ['a', 'b']]);
        $dir = storage_path('framework/testing');
        @mkdir($dir, 0775, true);

        app(ProductExportService::class)->template("$dir/t.xlsx");
        $this->assertFileExists("$dir/t.xlsx");

        $count = app(ProductExportService::class)->export("$dir/e.csv", 'csv');
        $this->assertSame(1, $count);
        $rows = $this->service->readFile("$dir/e.csv");
        $this->assertSame('EXP-1', $rows[0]['data']['sku']);
        $this->assertSame('a|b', $rows[0]['data']['tags']);
        @unlink("$dir/t.xlsx");
        @unlink("$dir/e.csv");
    }
    /** The real admin form: a CSV saved with a UTF-8 BOM (as Excel and the sample file do) plus a photo ZIP. */
    public function test_admin_can_upload_a_csv_and_photo_zip_through_the_import_form(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        $admin = $this->userWithRole(Access::SUPER_ADMIN);

        $dir = sys_get_temp_dir();
        file_put_contents("$dir/products-sample.csv", "\xEF\xBB\xBF"."sku,name,category,unit,price,images\nR-9,Rice 9,rice,kg,1000,R-9.jpg\n");
        $zipPath = "$dir/product-images.zip";
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString("R-9.jpg", $this->jpeg());
        $zip->close();

        $this->actingAs($admin);
        \Livewire\Livewire::test(\App\Filament\Resources\ProductImports\Pages\ListProductImports::class)
            ->callAction("upload", data: [
                "file" => \Illuminate\Http\UploadedFile::fake()->createWithContent("products-sample.csv", file_get_contents("$dir/products-sample.csv")),
                "images_zip" => \Illuminate\Http\UploadedFile::fake()->createWithContent("product-images.zip", file_get_contents($zipPath)),
                "mode" => "upsert",
            ])
            ->assertHasNoActionErrors();

        $import = ProductImport::latest("id")->firstOrFail();
        $this->assertSame("products-sample.csv", $import->original_filename);
        $this->assertSame("product-images.zip", $import->images_zip_filename);
        Storage::disk("local")->assertExists($import->path);
        Storage::disk("local")->assertExists($import->images_zip_path);
        // Checked right after the response: works without a queue worker (shared hosting).
        \Illuminate\Support\Facades\Bus::assertDispatchedAfterResponse(\App\Jobs\ValidateProductImport::class);
    }
}
