<?php

namespace App\Filament\Resources\ProductImports\Pages;

use App\Filament\Resources\ProductImports\ProductImportResource;
use App\Jobs\CommitProductImport;
use App\Services\ProductImportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewProductImport extends ViewRecord
{
    protected static string $resource = ProductImportResource::class;

    public function getTitle(): string
    {
        return 'Import: '.$this->record->original_filename;
    }

    public function getSubheading(): ?string
    {
        return match ($this->record->status) {
            'uploaded', 'validating' => 'Checking the file… this page refreshes automatically.',
            'validated' => 'Review the rows below. Only rows marked "valid" will be imported when you confirm.',
            'importing' => 'Importing… this page refreshes automatically.',
            'completed_with_errors' => 'Some rows were not imported. Fix them below, re-check, and import again.',
            default => null,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addPhotos')->label('Add photos to products')->icon(Heroicon::OutlinedPhoto)->color('gray')
                ->visible(fn () => in_array($this->record->status, ['completed', 'completed_with_errors'], true))
                ->url(fn () => \App\Filament\Resources\Products\ProductResource::getUrl('index', [
                    'filters' => ['no_images' => ['isActive' => true]],
                ])),
            Action::make('refresh')->label('Refresh')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->action(fn () => $this->record->refresh()),
            Action::make('revalidate')->label('Re-check rows')->icon(Heroicon::OutlinedCheckBadge)->color('gray')
                ->visible(fn () => in_array($this->record->status, ['validated', 'completed_with_errors'], true))
                ->action(function () {
                    app(ProductImportService::class)->revalidateRows($this->record, auth()->user());
                    $this->record->refresh();
                    Notification::make()->success()->title('Rows re-checked')->send();
                }),
            Action::make('commit')->label(fn () => 'Import '.$this->record->valid_rows.' valid row(s)')
                ->icon(Heroicon::OutlinedCloudArrowUp)->color('primary')
                ->visible(fn () => $this->record->canCommit())
                ->requiresConfirmation()
                ->modalHeading('Import products?')
                ->modalDescription(function () {
                    $rows = $this->record->rows()->where('status', 'valid');
                    $create = (clone $rows)->where('action', 'create')->count();
                    $update = (clone $rows)->where('action', 'update')->count();

                    return "This will create {$create} product(s) and update {$update} existing product(s). "
                        .'Rows with errors are skipped. Every change is recorded in the audit log.';
                })
                ->action(function () {
                    $this->record->update(['status' => 'importing']);
                    // Runs straight after this response (no queue worker needed, e.g. on shared hosting).
                    CommitProductImport::dispatchAfterResponse($this->record, auth()->user());
                    Notification::make()->success()->title('Import started')->body('Press Refresh in a few seconds to see the result.')->send();
                }),
        ];
    }
}
