<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportRow;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Bulk product import: upload → validate & preview → commit.
 *
 * Rules:
 *  - Products are matched by SKU only. Nothing is matched by name.
 *  - For updates, blank cells mean "leave unchanged"; only filled cells change.
 *  - Categories and units must already exist; the import never invents them.
 *  - Price changes and publishing require the matching permissions.
 *  - Every row is validated again at commit time against current data.
 */
class ProductImportService
{
    public const COLUMNS = [
        'sku' => 'Required. Unique product code (letters, numbers, - _ .).',
        'name' => 'Required for new products. English name.',
        'name_sw' => 'Optional. Swahili name.',
        'category' => 'Required for new products. Category code (e.g. BEV, PAN), name or slug; use "Parent > Child" for subcategories.',
        'unit' => 'Required for new products. Unit code, e.g. kg, g, l, ml, packet, bottle, piece.',
        'price' => 'Required for new products. Whole Tanzanian shillings, e.g. 12500.',
        'compare_at_price' => 'Optional. Previous price in TZS, shown as a strike-through.',
        'pack_size' => 'Optional. e.g. "5 kg" or "6 x 500 ml".',
        'brand' => 'Optional.',
        'barcode' => 'Optional. Must be unique.',
        'short_description' => 'Optional. Up to 500 characters.',
        'description' => 'Optional.',
        'status' => 'Optional. draft (default for new), published or archived.',
        'is_featured' => 'Optional. yes / no.',
        'max_per_order' => 'Optional. Whole number.',
        'tags' => 'Optional. Search tags separated by | e.g. rice|mchele|basmati.',
        'opening_stock' => 'Optional, new products only. Initial quantity on hand.',
        'low_stock_threshold' => 'Optional. Quantity at which a low-stock alert is raised.',
        'images' => 'Optional. Image filenames from the uploaded ZIP and/or https:// links, separated by | (first = main photo). Only used for new products and products without photos: existing photos are never replaced by an import. If a ZIP is uploaded, photos named after the SKU (SKU.jpg, SKU_2.jpg …) are used automatically.',
    ];

    private ?ImportImageResolver $images = null;

    /** Prepare image lookup (ZIP index) for an import. */
    public function useImagesFrom(ProductImport $import): void
    {
        $this->images = new ImportImageResolver(
            $import->images_zip_path ? Storage::disk('local')->path($import->images_zip_path) : null
        );
    }

    private const REQUIRED_HEADERS = ['sku'];
    private const REQUIRED_FOR_CREATE = ['name', 'category', 'unit', 'price'];

    /** @var array<string, int>|null */
    private ?array $categoryLookup = null;

    /** @var array<string, int>|null */
    private ?array $unitLookup = null;

    public function __construct(private InventoryService $inventory) {}

    // ── 1. Parse & validate ───────────────────────────────────

    public function validate(ProductImport $import): void
    {
        $import->update(['status' => 'validating', 'message' => null]);

        try {
            $this->useImagesFrom($import);
            $rows = $this->readFile(Storage::disk('local')->path($import->path));
        } catch (Throwable $e) {
            $import->update(['status' => 'failed', 'message' => 'The file could not be read: '.$e->getMessage()]);

            return;
        }

        if ($rows === []) {
            $import->update(['status' => 'failed', 'message' => 'The file has no data rows.']);

            return;
        }

        $headers = array_keys($rows[0]['data']);
        $missing = array_diff(self::REQUIRED_HEADERS, $headers);
        if ($missing) {
            $import->update(['status' => 'failed', 'message' => 'Missing required column(s): '.implode(', ', $missing).'. Download the template for the expected columns.']);

            return;
        }
        $unknown = array_diff($headers, array_keys(self::COLUMNS));

        DB::transaction(function () use ($import, $rows) {
            $import->rows()->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                ProductImportRow::insert(array_map(fn ($r) => [
                    'product_import_id' => $import->id,
                    'row_number' => $r['row'],
                    'data' => json_encode($r['data'], JSON_UNESCAPED_UNICODE),
                    'status' => 'valid',
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $chunk));
            }
        });

        $this->revalidateRows($import, $import->user);

        if ($unknown) {
            $import->update(['message' => 'Ignored unknown column(s): '.implode(', ', $unknown).'.']);
        }
    }

    /** Validate (or re-validate) every not-yet-imported row. */
    public function revalidateRows(ProductImport $import, ?User $actor): void
    {
        $this->useImagesFrom($import);
        $rows = $import->rows()->whereIn('status', ['valid', 'invalid', 'failed'])->get();
        $all = $import->rows()->get();

        // In-file duplicate detection across the whole file.
        $skuCounts = $all->countBy(fn ($r) => Str::upper(trim((string) ($r->data['sku'] ?? ''))));
        $barcodeCounts = $all->countBy(fn ($r) => trim((string) ($r->data['barcode'] ?? '')));

        foreach ($rows as $row) {
            $result = $this->validateRow($row->data, $import->mode, $actor);

            $sku = Str::upper(trim((string) ($row->data['sku'] ?? '')));
            if ($sku !== '' && ($skuCounts[$sku] ?? 0) > 1) {
                $result['errors'][] = "SKU {$sku} appears more than once in this file.";
            }
            $barcode = trim((string) ($row->data['barcode'] ?? ''));
            if ($barcode !== '' && ($barcodeCounts[$barcode] ?? 0) > 1) {
                $result['errors'][] = "Barcode {$barcode} appears more than once in this file.";
            }

            $row->update([
                'action' => $result['action'],
                'status' => $result['errors'] ? 'invalid' : 'valid',
                'errors' => $result['errors'] ?: null,
                'warnings' => $result['warnings'] ?: null,
                'changes' => $result['changes'] ?: null,
                'product_id' => $result['product']?->id,
            ]);
        }

        $this->refreshCounts($import);
        if (in_array($import->status, ['validating', 'uploaded'], true)) {
            $import->update(['status' => 'validated']);
        }
    }

    /**
     * @return array{action: ?string, errors: list<string>, warnings: list<string>, changes: array, product: ?Product, attributes: array}
     */
    public function validateRow(array $data, string $mode, ?User $actor): array
    {
        $errors = [];
        $warnings = [];
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $filled = fn (string $k) => isset($data[$k]) && $data[$k] !== '' && $data[$k] !== null;

        $sku = Str::upper((string) ($data['sku'] ?? ''));
        if ($sku === '') {
            return ['action' => null, 'errors' => ['SKU is required.'], 'warnings' => [], 'changes' => [], 'product' => null, 'attributes' => []];
        }
        if (! preg_match('/^[A-Z0-9][A-Z0-9\-_.]{0,63}$/', $sku)) {
            $errors[] = 'SKU may contain only letters, numbers, hyphen, underscore and dot (max 64).';
        }

        $existing = Product::withTrashed()->where('sku', $sku)->first();
        $action = $existing ? 'update' : 'create';

        if ($mode === 'create' && $existing) {
            $errors[] = "SKU {$sku} already exists; this import is set to create new products only.";
        }
        if ($mode === 'update' && ! $existing) {
            $errors[] = "SKU {$sku} does not exist; this import is set to update existing products only.";
        }
        if ($existing?->trashed()) {
            $errors[] = "SKU {$sku} belongs to a deleted product. Restore it first.";
        }

        if ($action === 'create') {
            foreach (self::REQUIRED_FOR_CREATE as $field) {
                if (! $filled($field)) {
                    $errors[] = Str::headline($field).' is required for a new product.';
                }
            }
        }

        $attrs = [];

        if ($filled('name')) {
            $attrs['name'] = Str::limit($data['name'], 255, '');
        }
        if ($filled('name_sw')) {
            $attrs['name_sw'] = Str::limit($data['name_sw'], 255, '');
        }

        if ($filled('category')) {
            $categoryId = $this->resolveCategory((string) $data['category']);
            $categoryId ? $attrs['category_id'] = $categoryId
                : $errors[] = "Category \"{$data['category']}\" was not found. Create it first or check the spelling.";
        }

        if ($filled('unit')) {
            $unitId = $this->resolveUnit((string) $data['unit']);
            $unitId ? $attrs['unit_id'] = $unitId
                : $errors[] = "Unit \"{$data['unit']}\" was not found. Use a configured unit code.";
        }

        foreach (['price', 'compare_at_price'] as $field) {
            if ($filled($field)) {
                $amount = Money::parse($data[$field]);
                if ($amount === null) {
                    $errors[] = Str::headline($field).' must be a whole number of shillings (e.g. 12500).';
                } elseif ($field === 'price' && $amount === 0) {
                    $errors[] = 'Price must be greater than zero.';
                } else {
                    $attrs[$field] = $amount;
                }
            }
        }
        if (isset($attrs['compare_at_price'], $attrs['price']) && $attrs['compare_at_price'] <= $attrs['price']) {
            $warnings[] = 'Compare-at price is not higher than the price and will not show as a discount.';
        }

        foreach (['pack_size' => 50, 'brand' => 255, 'short_description' => 500] as $field => $max) {
            if ($filled($field)) {
                if (mb_strlen((string) $data[$field]) > $max) {
                    $errors[] = Str::headline($field)." must be at most {$max} characters.";
                } else {
                    $attrs[$field] = (string) $data[$field];
                }
            }
        }
        if ($filled('description')) {
            $attrs['description'] = (string) $data['description'];
        }

        if ($filled('barcode')) {
            $barcode = (string) $data['barcode'];
            $owner = Product::withTrashed()->where('barcode', $barcode)->value('sku');
            if ($owner && $owner !== $sku) {
                $errors[] = "Barcode {$barcode} is already used by SKU {$owner}.";
            } else {
                $attrs['barcode'] = $barcode;
            }
        }

        if ($filled('status')) {
            $status = Str::lower((string) $data['status']);
            if (! in_array($status, ['draft', 'published', 'archived'], true)) {
                $errors[] = 'Status must be draft, published or archived.';
            } else {
                $attrs['status'] = $status;
            }
        } elseif ($action === 'create') {
            $attrs['status'] = 'draft';
        }

        if ($filled('is_featured')) {
            $flag = Str::lower((string) $data['is_featured']);
            if (in_array($flag, ['yes', 'y', 'true', '1'], true)) {
                $attrs['is_featured'] = true;
            } elseif (in_array($flag, ['no', 'n', 'false', '0'], true)) {
                $attrs['is_featured'] = false;
            } else {
                $errors[] = 'Is featured must be yes or no.';
            }
        }

        foreach (['max_per_order', 'opening_stock', 'low_stock_threshold'] as $field) {
            if ($filled($field) && ! preg_match('/^\d+$/', (string) $data[$field])) {
                $errors[] = Str::headline($field).' must be a whole number.';
            }
        }
        if ($filled('max_per_order')) {
            $attrs['max_per_order'] = max(1, (int) $data['max_per_order']) ?: null;
        }

        if ($filled('tags')) {
            $attrs['tags'] = array_values(array_unique(array_filter(array_map(
                fn ($t) => Str::lower(trim($t)), preg_split('/[|;]/', (string) $data['tags'])
            ))));
        }

        if ($filled('opening_stock') && $action === 'update') {
            $warnings[] = 'Opening stock is ignored for existing products. Record stock changes in Inventory.';
        }

        // Permission checks (enforced again at commit time).
        if ($actor) {
            $priceChanges = $action === 'create'
                || (isset($attrs['price']) && $existing && $attrs['price'] !== $existing->price)
                || (isset($attrs['compare_at_price']) && $existing && $attrs['compare_at_price'] !== $existing->compare_at_price);
            if ($priceChanges && ! $actor->can('products.price')) {
                $errors[] = 'You do not have permission to set or change prices.';
            }
            $statusChanges = isset($attrs['status']) && $attrs['status'] !== 'draft' && $attrs['status'] !== $existing?->status;
            if ($statusChanges && ! $actor->can('products.publish')) {
                $errors[] = 'You do not have permission to publish or archive products.';
            }
        }

        // Likely duplicate: a different SKU with the same name already exists.
        if ($action === 'create' && isset($attrs['name'])) {
            $twin = Product::where('sku', '!=', $sku)->whereRaw('LOWER(name) = ?', [Str::lower($attrs['name'])])->value('sku');
            if ($twin) {
                $warnings[] = "Possible duplicate: SKU {$twin} already has the name \"{$attrs['name']}\".";
            }
        }

        // Images: listed in the "images" column, or matched from the ZIP by SKU.
        $this->images ??= new ImportImageResolver;
        $imageTokens = $filled('images')
            ? ImportImageResolver::parse((string) $data['images'])
            : ($this->images->hasZip() ? $this->images->autoMatch($sku) : []);
        // Re-importing an export lists the product's current image URLs: that is not a change.
        if ($imageTokens && $existing) {
            $currentPaths = $existing->images()->pluck('path')->all();
            $same = count($imageTokens) === count($currentPaths);
            foreach ($imageTokens as $i => $token) {
                $same = $same && str_ends_with(rawurldecode((string) parse_url($token, PHP_URL_PATH) ?: $token), '/'.$currentPaths[$i]);
            }
            if ($same) {
                $imageTokens = [];
            }
        }
        // An import never replaces photos a product already has: those are managed
        // one product at a time from Products → Photos. Photo-less products still get them.
        if ($imageTokens && $existing && ($current = $existing->images()->count()) > 0) {
            $warnings[] = "Photos kept: this product already has {$current} photo(s). To change them, use Products → Photos.";
            $imageTokens = [];
        }
        if ($imageTokens) {
            $errors = array_merge($errors, $this->images->check($imageTokens));
        }

        // Preview of what an update will change.
        $changes = [];
        if ($existing) {
            foreach ($attrs as $key => $value) {
                $old = $existing->getAttribute($key);
                if ($old != $value) {
                    $changes[$key] = ['from' => $old, 'to' => $value];
                }
            }
            if ($imageTokens) {
                $changes['images'] = [
                    'from' => $existing->images()->count().' current image(s)',
                    'to' => implode(' | ', $imageTokens),
                ];
            }
            if ($changes === [] && ! $errors) {
                $action = 'skip';
                $warnings[] = 'No changes compared with the current product.';
            }
        } elseif ($imageTokens) {
            $changes['images'] = ['from' => null, 'to' => implode(' | ', $imageTokens)];
        }

        return [
            'action' => $action,
            'errors' => array_values(array_unique($errors)),
            'warnings' => $warnings,
            'changes' => $changes,
            'product' => $existing,
            'attributes' => $attrs + ['sku' => $sku],
            'images' => $imageTokens,
        ];
    }

    // ── 2. Commit ─────────────────────────────────────────────

    public function commit(ProductImport $import, User $actor): void
    {
        Auth::setUser($actor);
        $import->update(['status' => 'importing']);
        $this->useImagesFrom($import);

        $created = $updated = $failed = $imagesAdded = 0;

        $import->rows()->where('status', 'valid')->orderBy('row_number')->chunkById(200, function ($rows) use ($import, $actor, &$created, &$updated, &$failed, &$imagesAdded) {
            foreach ($rows as $row) {
                $result = $this->validateRow($row->data, $import->mode, $actor);

                if ($result['errors']) {
                    $row->update(['status' => 'invalid', 'errors' => $result['errors']]);
                    $failed++;
                    continue;
                }

                if ($result['action'] === 'skip') {
                    $row->update(['status' => 'imported', 'action' => 'skip', 'product_id' => $result['product']?->id]);
                    continue;
                }

                // Fetch and verify every image first; a bad image fails the row before anything is written.
                $newPaths = [];
                try {
                    foreach ($result['images'] ?? [] as $token) {
                        $newPaths[] = ImportImageResolver::store($result['attributes']['sku'], $this->images->fetch($token));
                    }
                } catch (Throwable $e) {
                    Storage::disk('public')->delete($newPaths);
                    $row->update(['status' => 'failed', 'errors' => [Str::limit($e->getMessage(), 250)]]);
                    $failed++;
                    continue;
                }

                $oldPaths = [];
                try {
                    $product = DB::transaction(function () use ($result, $row, $newPaths, &$oldPaths) {
                        $product = $this->saveRow($result, $row);

                        if ($newPaths) {
                            // Replace the product's images with the imported set, in the listed order.
                            $oldPaths = $product->images()->pluck('path')->all();
                            \App\Models\ProductImage::where('product_id', $product->id)->delete();
                            foreach ($newPaths as $i => $path) {
                                $product->images()->create(['path' => $path, 'alt' => $product->name, 'sort_order' => $i]);
                            }
                            AuditLogger::log('product.images_imported', $product, ['images' => count($oldPaths)], ['images' => count($newPaths)]);
                        }

                        return $product;
                    });

                    Storage::disk('public')->delete(array_diff($oldPaths, $newPaths));
                    $imagesAdded += count($newPaths);
                    $row->update(['status' => 'imported', 'action' => $result['action'], 'product_id' => $product->id, 'changes' => $result['changes'] ?: null]);
                    $result['action'] === 'create' ? $created++ : $updated++;
                } catch (Throwable $e) {
                    Storage::disk('public')->delete($newPaths);
                    report($e);
                    $row->update(['status' => 'failed', 'errors' => ['Could not save this row: '.Str::limit($e->getMessage(), 200)]]);
                    $failed++;
                }
            }
        });

        $import->refresh();
        $this->refreshCounts($import);
        $import->update([
            'created_count' => $import->created_count + $created,
            'updated_count' => $import->updated_count + $updated,
            'images_added' => $import->images_added + $imagesAdded,
            'failed_count' => $import->rows()->whereIn('status', ['invalid', 'failed'])->count(),
            'status' => $import->rows()->whereIn('status', ['invalid', 'failed'])->exists() ? 'completed_with_errors' : 'completed',
            'committed_at' => now(),
        ]);

        AuditLogger::log('import.committed', $import, null, [
            'file' => $import->original_filename, 'created' => $created, 'updated' => $updated,
            'images' => $imagesAdded, 'failed' => $failed,
        ]);
    }

    /** Create or update the product for one validated row (runs inside a transaction). */
    private function saveRow(array $result, ProductImportRow $row): Product
    {
        $threshold = $row->data['low_stock_threshold'] ?? '';

        if ($result['action'] === 'create') {
            $product = Product::create($result['attributes']);
            $inv = $product->inventory()->firstOrCreate([]);
            if ($threshold !== '') {
                $inv->update(['low_stock_threshold' => (int) $threshold]);
            }
            $opening = (int) ($row->data['opening_stock'] ?? 0);
            if ($opening > 0) {
                $this->inventory->record($product, 'import', $opening, 'Opening stock from import', null, 'import:'.$row->product_import_id);
            }

            return $product;
        }

        $product = Product::lockForUpdate()->findOrFail($result['product']->id);
        $product->update($result['attributes']);
        if ($threshold !== '') {
            $product->inventory()->firstOrCreate([])->update(['low_stock_threshold' => (int) $threshold]);
        }

        return $product;
    }

    // ── Helpers ───────────────────────────────────────────────

    /** @return list<array{row:int, data: array<string, string>}> */
    public function readFile(string $path): array
    {
        $ext = Str::lower(pathinfo($path, PATHINFO_EXTENSION));
        $reader = match ($ext) {
            'xlsx' => new XlsxReader,
            'csv', 'txt' => new CsvReader,
            default => throw new \InvalidArgumentException('Unsupported file type. Upload a .csv or .xlsx file.'),
        };

        $reader->open($path);
        $rows = [];
        $headers = null;
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_scalar($v) ? (string) $v : ''), $row->toArray());

                    if ($headers === null) {
                        $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0] ?? '');
                        $headers = array_map(fn ($h) => Str::snake(Str::lower(trim(preg_replace('/\s*\*$/', '', $h)))), $cells);
                        continue;
                    }

                    if (implode('', array_map('trim', $cells)) === '') {
                        continue;
                    }

                    $data = [];
                    foreach ($headers as $i => $h) {
                        if ($h !== '') {
                            $data[$h] = trim($cells[$i] ?? '');
                        }
                    }
                    $rows[] = ['row' => $line, 'data' => $data];
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function refreshCounts(ProductImport $import): void
    {
        $counts = $import->rows()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $import->update([
            'total_rows' => $counts->sum(),
            'valid_rows' => (int) ($counts['valid'] ?? 0),
            'invalid_rows' => (int) ($counts['invalid'] ?? 0) + (int) ($counts['failed'] ?? 0),
        ]);
    }

    private function resolveCategory(string $value): ?int
    {
        if ($this->categoryLookup === null) {
            $this->categoryLookup = [];
            foreach (Category::with('parent')->get() as $c) {
                $this->categoryLookup[Str::lower($c->slug)] = $c->id;
                if ($c->code) {
                    $this->categoryLookup[Str::lower($c->code)] = $c->id;
                }
                $this->categoryLookup[Str::lower($c->name)] ??= $c->id;
                if ($c->parent) {
                    $this->categoryLookup[Str::lower($c->parent->name.' > '.$c->name)] = $c->id;
                }
            }
        }

        $key = Str::lower(preg_replace('/\s*[>›\/]\s*/u', ' > ', trim($value)));

        return $this->categoryLookup[$key] ?? null;
    }

    private function resolveUnit(string $value): ?int
    {
        if ($this->unitLookup === null) {
            $this->unitLookup = [];
            foreach (Unit::where('is_active', true)->get() as $u) {
                $this->unitLookup[Str::lower($u->code)] = $u->id;
                $this->unitLookup[Str::lower($u->name)] ??= $u->id;
            }
        }

        return $this->unitLookup[Str::lower(trim($value))] ?? null;
    }
}
