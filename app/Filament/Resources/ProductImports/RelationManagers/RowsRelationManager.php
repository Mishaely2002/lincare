<?php

namespace App\Filament\Resources\ProductImports\RelationManagers;

use App\Models\ProductImportRow;
use App\Services\ProductImportService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class RowsRelationManager extends RelationManager
{
    protected static string $relationship = 'rows';

    protected static ?string $title = 'Rows';

    public function isReadOnly(): bool
    {
        return false;
    }

    private static function list(?array $items): string
    {
        return collect($items ?? [])->map(fn ($m) => e($m))->implode('<br>');
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('row_number')
            ->poll(fn () => in_array($this->getOwnerRecord()->status, ['uploaded', 'validating', 'importing'], true) ? '3s' : null)
            ->columns([
                TextColumn::make('row_number')->label('Row')->sortable(),
                TextColumn::make('sku')->label('SKU')->state(fn (ProductImportRow $r) => $r->data['sku'] ?? '—'),
                TextColumn::make('name')->state(fn (ProductImportRow $r) => $r->data['name'] ?? ($r->product?->name ?? '—'))->wrap(),
                TextColumn::make('action')->badge()->placeholder('—')
                    ->color(fn ($state) => match ($state) { 'create' => 'success', 'update' => 'info', default => 'gray' }),
                TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) { 'valid' => 'info', 'imported' => 'success', default => 'danger' }),
                TextColumn::make('errors')->label('Problems')->wrap()
                    ->state(fn (ProductImportRow $r) => new HtmlString(
                        '<span class="text-danger-600">'.self::list($r->errors).'</span>'
                        .($r->warnings ? '<br><span class="text-warning-600">'.self::list($r->warnings).'</span>' : '')
                    )),
                TextColumn::make('changes')->label('Changes')->wrap()
                    ->state(fn (ProductImportRow $r) => collect($r->changes ?? [])
                        ->map(fn ($c, $k) => $k.': '.(is_array($c['from']) ? json_encode($c['from']) : ($c['from'] ?? '∅')).' → '.(is_array($c['to']) ? json_encode($c['to']) : $c['to']))
                        ->implode(' · ') ?: null)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['valid' => 'Valid', 'invalid' => 'Has errors', 'imported' => 'Imported', 'failed' => 'Failed']),
                SelectFilter::make('action')->options(['create' => 'Create', 'update' => 'Update', 'skip' => 'No change']),
            ])
            ->recordActions([
                Action::make('fix')->label('Fix')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (ProductImportRow $r) => in_array($r->status, ['invalid', 'failed', 'valid'], true)
                        && in_array($this->getOwnerRecord()->status, ['validated', 'completed_with_errors'], true))
                    ->modalHeading(fn (ProductImportRow $r) => 'Fix row '.$r->row_number)
                    ->fillForm(fn (ProductImportRow $r) => $r->data)
                    ->schema(fn () => collect(array_keys(ProductImportService::COLUMNS))
                        ->map(fn ($col) => TextInput::make($col)->helperText(ProductImportService::COLUMNS[$col]))
                        ->all())
                    ->action(function (ProductImportRow $record, array $data) {
                        $record->update(['data' => array_map(fn ($v) => (string) ($v ?? ''), $data), 'status' => 'invalid']);
                        app(ProductImportService::class)->revalidateRows($this->getOwnerRecord(), auth()->user());
                        $record->refresh();
                        Notification::make()
                            ->{$record->status === 'valid' ? 'success' : 'warning'}()
                            ->title($record->status === 'valid' ? 'Row is now valid' : 'Row still has problems')
                            ->send();
                    }),
            ]);
    }
}
