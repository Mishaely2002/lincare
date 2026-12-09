<?php

namespace App\Services;

use App\Models\Product;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Writes the product catalogue (or a blank template) in the import column format. */
class ProductExportService
{
    public function template(string $path): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();
        $writer->getCurrentSheet()->setName('Products');
        $writer->addRow(Row::fromValues($this->headers(), $bold));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');
        $writer->addRow(Row::fromValues(['Column', 'How to fill it'], $bold));
        foreach (ProductImportService::COLUMNS as $col => $help) {
            $writer->addRow(Row::fromValues([$col, $help]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Notes', 'Products are matched by SKU. For existing products, blank cells are left unchanged. Categories and units must already exist.']));
        $writer->addRow(Row::fromValues(['Photos', 'Easiest: name each photo after its SKU (RICE-5.jpg, RICE-5_2.jpg for extra photos), put them in one ZIP file and upload it with this spreadsheet. Photos in the "images" column replace the product\'s current photos.']));
        $writer->close();
    }

    public function export(string $path, string $format = 'xlsx'): int
    {
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($this->headers()));

        $count = 0;
        Product::with(['category.parent', 'unit', 'inventory', 'images'])->orderBy('sku')->chunk(500, function ($products) use ($writer, &$count) {
            foreach ($products as $p) {
                $writer->addRow(Row::fromValues([
                    $p->sku,
                    $p->name,
                    $p->name_sw,
                    $p->category?->parent ? $p->category->parent->name.' > '.$p->category->name : $p->category?->name,
                    $p->unit?->code,
                    $p->price,
                    $p->compare_at_price,
                    $p->pack_size,
                    $p->brand,
                    $p->barcode,
                    $p->short_description,
                    $p->description,
                    $p->status,
                    $p->is_featured ? 'yes' : 'no',
                    $p->max_per_order,
                    implode('|', $p->tags ?? []),
                    $p->inventory?->quantity_on_hand ?? 0, // exported as current stock for reference
                    $p->inventory?->low_stock_threshold,
                    $p->images->map(fn ($i) => $i->url)->implode('|'),
                ]));
                $count++;
            }
        });

        $writer->close();

        return $count;
    }

    private function headers(): array
    {
        return array_keys(ProductImportService::COLUMNS);
    }
}
