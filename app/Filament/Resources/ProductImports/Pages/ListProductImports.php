<?php

namespace App\Filament\Resources\ProductImports\Pages;

use App\Filament\Resources\ProductImports\ProductImportResource;
use App\Jobs\ValidateProductImport;
use App\Models\ProductImport;
use App\Services\AuditLogger;
use App\Services\ProductExportService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListProductImports extends ListRecords
{
    protected static string $resource = ProductImportResource::class;

    /** CSV / Excel as reported by different browsers and operating systems. */
    private const SPREADSHEET_TYPES = [
        'text/csv', 'text/plain', 'text/x-csv', 'text/comma-separated-values', 'text/x-comma-separated-values',
        'application/csv', 'application/x-csv', 'application/vnd.ms-excel', 'application/octet-stream',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** ZIP as reported by different browsers and operating systems. */
    private const ZIP_TYPES = [
        'application/zip', 'application/x-zip-compressed', 'application/x-zip', 'multipart/x-zip', 'application/octet-stream',
    ];

    /** The smaller of our own limit and what this server's PHP accepts (upload_max_filesize / post_max_size), in KB. */
    public static function uploadLimitKb(int $ownLimitKb): int
    {
        $toKb = function (string $v): int {
            $v = trim($v);
            $n = (float) $v;

            return (int) match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 * 1024, 'm' => $n * 1024, 'k' => $n, default => $n / 1024,
            };
        };
        $limits = array_filter([$ownLimitKb, $toKb((string) ini_get('upload_max_filesize')), $toKb((string) ini_get('post_max_size'))], fn ($kb) => $kb > 0);

        return max(1, min($limits));
    }

    public static function uploadLimitLabel(int $ownLimitKb = 20480): string
    {
        $kb = self::uploadLimitKb($ownLimitKb);

        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB' : $kb.' KB';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')->label('Download template')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->action(function () {
                    $path = storage_path('app/private/exports/lincare-product-import-template.xlsx');
                    @mkdir(dirname($path), 0775, true);
                    app(ProductExportService::class)->template($path);

                    return response()->download($path)->deleteFileAfterSend();
                }),
            ActionGroup::make([
                Action::make('exportXlsx')->label('Excel (.xlsx)')->action(fn () => $this->export('xlsx')),
                Action::make('exportCsv')->label('CSV (.csv)')->action(fn () => $this->export('csv')),
            ])->label('Export products')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('gray'),
            Action::make('upload')->label('New import')->icon(Heroicon::OutlinedArrowUpTray)
                ->modalDescription('Upload a CSV or Excel file using the template columns. Nothing changes until you review the preview and confirm.')
                ->schema([
                    FileUpload::make('file')->label('CSV or Excel file')->required()
                        ->disk('local')->directory('imports')->visibility('private')
                        // Browsers report CSV files differently (depends on the programs installed), so accept
                        // all the usual types; the file extension is checked again when the import is created.
                        ->acceptedFileTypes(self::SPREADSHEET_TYPES)
                        ->maxSize(self::uploadLimitKb(20480))->storeFileNamesIn('original_filename')
                        ->helperText(fn () => 'This server accepts files up to '.self::uploadLimitLabel().'.')
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => now()->format('Ymd_His').'_'.str()->random(6).'.'.strtolower($file->getClientOriginalExtension())),
                    FileUpload::make('images_zip')->label('Product photos (optional ZIP)')
                        ->helperText(fn () => 'Name each photo after its SKU — e.g. RICE-5.jpg, RICE-5_2.jpg — and they are attached automatically. Or list filenames / https links in an "images" column. JPG, PNG or WebP, up to '.\App\Services\ImportImageResolver::maxLabel().' each. Products that already have photos keep them. ZIP up to '.self::uploadLimitLabel(102400).' on this server.')
                        ->disk('local')->directory('imports/images')->visibility('private')
                        ->acceptedFileTypes(self::ZIP_TYPES)
                        ->maxSize(self::uploadLimitKb(102400))->storeFileNamesIn('images_zip_filename')
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => now()->format('Ymd_His').'_'.str()->random(6).'.zip'),
                    Select::make('mode')->required()->default('upsert')->options(ProductImport::MODES)->native(false),
                ])
                ->action(function (array $data) {
                    $ext = strtolower(pathinfo($data['file'], PATHINFO_EXTENSION));
                    if (! in_array($ext, ['csv', 'xlsx', 'txt'], true)) {
                        Storage::disk('local')->delete(array_filter([$data['file'], $data['images_zip'] ?? null]));
                        \Filament\Notifications\Notification::make()->danger()->title('Upload a .csv or .xlsx file.')->send();

                        return;
                    }
                    if (filled($data['images_zip'] ?? null) && strtolower(pathinfo((string) ($data['images_zip_filename'] ?? ''), PATHINFO_EXTENSION)) !== 'zip') {
                        Storage::disk('local')->delete(array_filter([$data['file'], $data['images_zip']]));
                        \Filament\Notifications\Notification::make()->danger()->title('Product photos must be uploaded as one .zip file.')->send();

                        return;
                    }

                    $import = ProductImport::create([
                        'user_id' => auth()->id(),
                        'original_filename' => $data['original_filename'] ?? basename($data['file']),
                        'path' => $data['file'],
                        'images_zip_path' => $data['images_zip'] ?? null,
                        'images_zip_filename' => $data['images_zip_filename'] ?? null,
                        'mode' => $data['mode'],
                        'status' => 'uploaded',
                    ]);
                    AuditLogger::log('import.uploaded', $import, null, ['file' => $import->original_filename, 'mode' => $import->mode]);
                    // Checked straight after this response is sent, so it also works on shared hosting
                    // where no queue worker is running.
                    ValidateProductImport::dispatchAfterResponse($import);

                    $this->redirect(ProductImportResource::getUrl('view', ['record' => $import]));
                }),
        ];
    }

    private function export(string $format)
    {
        $path = storage_path('app/private/exports/lincare-products-'.now()->format('Ymd-His').'.'.$format);
        @mkdir(dirname($path), 0775, true);
        $count = app(ProductExportService::class)->export($path, $format);
        AuditLogger::log('products.exported', null, null, ['format' => $format, 'rows' => $count]);

        return response()->download($path)->deleteFileAfterSend();
    }
}
