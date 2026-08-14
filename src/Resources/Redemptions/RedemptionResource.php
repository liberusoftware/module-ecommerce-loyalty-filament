<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions;

use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\Loyalty\Enums\RedemptionStatus;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\Pages\ListRedemptions;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Redemption;
use UnitEnum;

/**
 * The promises this merchant has made, and the two that settle them.
 *
 * **The desk exists because a redemption promises and does not deliver.** The
 * points are debited here; the value is handed over by whatever the host bound
 * to `DeliversRedeemedValue`, and confirming that it landed is a separate fact
 * somebody has to record. A redemption that sits at `Promised` forever is a
 * question for the module that owns the value, not a defect here — but it is a
 * question, and this list is where it is visible.
 *
 * **Reversing credits the points back into lots carrying the original lots'
 * expiry dates.** Not one lot and not a fresh date: one `Reversed` entry per lot
 * the redemption drew from, each stamped with that lot's own date. Refunding
 * points with a renewed expiry is a way of handing out value nobody granted, and
 * it is the kind of thing discovered a year later in a liability reconciliation.
 * The host's `cancelled` status was documented and never written; there was no
 * path anywhere that credited points back or restored stock.
 *
 * `delivery_ref` is shown and is neither searchable nor filterable. It is a
 * reference into somebody else's system, kept so a support conversation has a
 * thread to pull, and a search term persists into the query string.
 */
final class RedemptionResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = Redemption::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $modelLabel = 'redemption';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Redemptions';

    protected static UnitEnum|string|null $navigationGroup = 'Loyalty';

    protected static ?int $navigationSort = 30;

    /** @return Builder<Redemption> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label('Redemption')->searchable()->copyable(),
                TextColumn::make('subject_ref')->label('Subject')->searchable(),
                TextColumn::make('reward.name')->label('Reward'),
                TextColumn::make('points_spent')
                    ->label('Points')
                    ->formatStateUsing(fn (int $state): string => Render::points($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('State')
                    ->badge()
                    ->formatStateUsing(fn (RedemptionStatus $state): string => self::statusLabel($state))
                    ->color(fn (RedemptionStatus $state): string => Render::redemptionColour($state))
                    ->sortable(),
                TextColumn::make('delivery_ref')
                    ->label('Delivered as')
                    ->placeholder('Nothing recorded')
                    ->tooltip('A reference into whatever handed the value over. This module stores it and never interprets it.'),
                TextColumn::make('redeemed_at')->label('Redeemed')->dateTime()->sortable(),
                TextColumn::make('reversed_at')->label('Reversed')->dateTime()->placeholder(Render::NONE),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('State')
                    ->options(fn (): array => self::statusOptions()),
            ])
            ->defaultSort('redeemed_at', 'desc')
            // A redemption has no page of its own; the two things to do with one
            // are row actions, defined on the list page.
            ->recordUrl(null)
            ->recordAction(null)
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListRedemptions::route('/'),
        ];
    }

    public static function statusLabel(RedemptionStatus $status): string
    {
        return match ($status) {
            RedemptionStatus::Promised => 'Promised, not yet confirmed',
            RedemptionStatus::Fulfilled => 'Handed over',
            RedemptionStatus::Reversed => 'Reversed',
        };
    }

    /** @return array<string, string> */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (RedemptionStatus::cases() as $case) {
            $options[$case->value] = self::statusLabel($case);
        }

        return $options;
    }
}
