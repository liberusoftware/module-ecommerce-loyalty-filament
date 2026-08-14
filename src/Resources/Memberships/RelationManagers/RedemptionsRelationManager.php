<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Liberu\Ecommerce\Loyalty\Enums\RedemptionStatus;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;

/**
 * What this member spent points on, and whether anybody handed it over.
 *
 * A redemption **promises**; it does not deliver. The points are gone the moment
 * it is written, and `Promised` means somebody else still owes the value — which
 * is why it is a warning here rather than a tick. The host documented `pending,
 * applied, expired, cancelled` and only ever wrote `'pending'`, so its one live
 * state and its three dead ones looked identical to anybody reading the column.
 *
 * The reversal and fulfilment actions are on the redemptions resource rather
 * than here, so there is one screen where a promise is settled and one place to
 * look for what was settled from.
 */
final class RedemptionsRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'redemptions';

    protected static ?string $title = 'Redemptions';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reward.name')->label('Reward'),
                TextColumn::make('points_spent')
                    ->label('Points')
                    ->formatStateUsing(fn (int $state): string => Render::points($state)),
                TextColumn::make('status')
                    ->label('State')
                    ->badge()
                    ->formatStateUsing(fn (RedemptionStatus $state): string => self::statusLabel($state))
                    ->color(fn (RedemptionStatus $state): string => Render::redemptionColour($state)),
                TextColumn::make('redeemed_at')->label('Redeemed')->dateTime()->sortable(),
                TextColumn::make('reversed_at')->label('Reversed')->dateTime()->placeholder(Render::NONE),
                TextColumn::make('reference')->label('Redemption')->copyable(),
            ])
            ->filters([])
            ->defaultSort('redeemed_at', 'desc')
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateHeading('Nothing has been redeemed');
    }

    private static function statusLabel(RedemptionStatus $status): string
    {
        return match ($status) {
            // "Promised" rather than "pending": the points are gone and
            // something outside this module has undertaken to hand value over.
            RedemptionStatus::Promised => 'Promised, not yet confirmed',
            RedemptionStatus::Fulfilled => 'Handed over',
            RedemptionStatus::Reversed => 'Reversed',
        };
    }
}
