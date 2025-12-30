<?php

namespace App\Livewire\Sales;

use App\Models\Sale;
use Livewire\Component;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Tables\Filters\Filter;
use Illuminate\Contracts\View\View;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;

class ListSales extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn(): Builder => Sale::query()->with(['customer', 'saleItems']))
            ->columns([
                TextColumn::make('customer.name')
                    ->sortable(),
                TextColumn::make('saleItems.item.name')
                    ->label('Sold Items')
                    ->bulleted()
                    ->limitList(2)
                    ->expandableLimitedList(),
                TextColumn::make('total')
                    ->money()
                    ->sortable(),
                TextColumn::make('discount')
                    ->money(),
                TextColumn::make('paid_amount')
                    ->money(),
                TextColumn::make('paymentMethod.name'),
                TextColumn::make('created_at')
                    ->label('Waktu Penjualan')
                    ->dateTime('d M Y H:i') // format waktu yang rapi
                    ->sortable()
                    ->default(now()),

            ])
            ->filters([
                Filter::make('Hari ini')
                    ->query(
                        fn(Builder $query): Builder =>
                        $query->whereDate('created_at', today())
                    ),

                Filter::make('Bulan ini')
                    ->query(
                        fn(Builder $query): Builder =>
                        $query->whereMonth('created_at', now()->month)
                    ),
            ])
            ->headerActions([
                //
            ])
            ->recordActions([
                Action::make('delete')
                    ->requiresConfirmation()
                    ->color('danger')
                    ->action(fn(Sale $record) => $record->delete())
                    ->successNotification(
                        Notification::make()
                            ->title('Sale Deleted successfully')
                            ->success()
                    )
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    //
                ]),
            ]);
    }

    public function render(): View
    {
        return view('livewire.sales.list-sales');
    }
}
