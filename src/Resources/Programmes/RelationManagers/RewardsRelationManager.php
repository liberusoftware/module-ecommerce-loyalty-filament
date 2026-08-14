<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Liberu\Ecommerce\Loyalty\Enums\RewardKind;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Reward;

/**
 * The catalogue a balance can be spent on.
 *
 * **Whether a reward can be redeemed at all depends on a binding the host may
 * not have made**, and this table says so per row rather than letting an
 * operator find out when a customer complains. A reward whose kind carries
 * deliverable value — a discount, a gift card, a free product — refuses to redeem
 * when nothing is bound to `DeliversRedeemedValue`, and **the debit does not
 * happen**, because a debit followed by a failed delivery is points taken for
 * nothing. A badge or a benefit is standing rather than somebody else's money, so
 * it redeems with nothing bound.
 *
 * `remaining` and `max_per_subject` are shown as what they are. The host's
 * `stock_quantity` was checked several statements before it was decremented, so
 * two callers on the last unit both saw 1 and the stock went to -1 with two
 * redemption rows; its `max_redemptions` was commented "Per customer" and named
 * otherwise, and counted with an unlocked `count()`. Both are now counted inside
 * the transaction that debits, under the membership lock, and null means
 * unlimited — which is a different thing from zero and is rendered differently.
 */
final class RewardsRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'rewards';

    protected static ?string $title = 'Rewards';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Reward'),
                TextColumn::make('kind')
                    ->label('Promises')
                    ->badge()
                    ->formatStateUsing(fn (RewardKind $state): string => self::kindLabel($state))
                    ->color(fn (RewardKind $state): string => $state->carriesDeliverableValue() ? 'warning' : 'success')
                    ->tooltip('A reward that carries value needs something bound to DeliversRedeemedValue. With nothing bound it refuses to redeem, and no points are debited.'),
                TextColumn::make('points_cost')
                    ->label('Costs')
                    ->formatStateUsing(fn (int $state): string => Render::points($state))
                    ->sortable(),
                TextColumn::make('value')
                    ->label('Worth')
                    ->state(fn (Reward $record): string => Render::money($record->value()))
                    ->description(fn (Reward $record): ?string => $record->percentage_basis_points === null
                        ? null
                        : ($record->percentage_basis_points / 100).'% off'),
                TextColumn::make('remaining')
                    ->label('Left')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'Unlimited' : Render::points($state))
                    ->placeholder('Unlimited'),
                TextColumn::make('max_per_subject')
                    ->label('Per person')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'Unlimited' : (string) $state)
                    ->placeholder('Unlimited'),
                TextColumn::make('available_from')->label('From')->dateTime()->placeholder('Always'),
                TextColumn::make('available_until')->label('Until')->dateTime()->placeholder('No end'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([])
            ->defaultSort('points_cost')
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateHeading('This programme has no rewards')
            ->emptyStateDescription('Points can still be earned and can still expire. Nothing can be spent until there is something to spend them on.');
    }

    private static function kindLabel(RewardKind $kind): string
    {
        return match ($kind) {
            RewardKind::Badge => 'A badge',
            RewardKind::Benefit => 'A benefit',
            RewardKind::DiscountAmount => 'An amount off',
            RewardKind::DiscountPercentage => 'A percentage off',
            RewardKind::FreeProduct => 'A product',
            RewardKind::GiftCard => 'A gift card',
        };
    }
}
