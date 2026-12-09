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
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(20480)->storeFileNamesIn('original_filename')
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => now()->format('Ymd_His').'_'.str()->random(6).'.'.strtolower($file->getClientOriginalExtension())),
                    FileUpload::make('images_zip')->label('Product photos (optional ZIP)')
                        ->helperText('Name each photo after its SKU — e.g. RICE-5.jpg, RICE-5_2.jpg — and they are attached automatically. Or list filenames / https links in an "images" column. JPG, PNG or WebP, up to 4 MB each.')
                        ->disk('local')->directory('imports/images')->visibility('private')
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'multipart/x-zip'])
                        ->maxSize(102400)->storeFileNamesIn('images_zip_filename')
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => now()->format('Ymd_His').'_'.str()->random(6).'.zip'),
                    Select::make('mode')->required()->default('upsert')->options(ProductImport::MODES)->native(false),
                ])
                ->action(function (array $data) {
                    $ext = strtolower(pathinfo($data['file'], PATHINFO_EXTENSION));
                    if (! in_array($ext, ['csv', 'xlsx', 'txt'], true)) {
                        Storage::disk('local')->delete($data['file']);
                        \Filament\Notifications\Notification::make()->danger()->title('Upload a .csv or .xlsx file.')->send();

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
                    ValidateProductImport::dispatch($import);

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
