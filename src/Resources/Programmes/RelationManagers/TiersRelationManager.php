<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Liberu\Ecommerce\Loyalty\Data\Money;
use Liberu\Ecommerce\Loyalty\Enums\TierRule;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Tier;

/**
 * The tiers of this programme, and how each one is reached.
 *
 * **Every tier states its rule, and the rule is a column here because it has to
 * be read.** The host's `qualifiesForTier()` was
 * `$points >= $this->min_points || $totalSpend >= $this->min_spend` with both
 * thresholds defaulting to `0`, so a freshly created tier returned true for
 * somebody with no points and no spend — every tier qualified everybody, and
 * nothing called the method so nobody found out. `ByBoth` here means both; a
 * tier reachable by either is `ByPoints` with a spend threshold of zero, said
 * out loud by somebody who meant it.
 *
 * **There is no discount column, and there will not be one.** The host's
 * `LoyaltyTier::$discount_percentage` is a benefit conferred *because of*
 * standing — an offer — and Promotions shipped in wave 12 owning offers. Loyalty
 * publishes "is this subject in this tier"; the merchant's tier discount is a
 * Promotions offer gated on that, bound by the host. Rendering a discount here
 * would be this panel implying the module honours one.
 *
 * A tier whose rule needs spend is marked, because the spend seam is optional
 * and unbound by default: with nothing bound, those tiers refuse to evaluate and
 * say why, while the points-qualified ones on the same programme keep working.
 */
final class TiersRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'tiers';

    protected static ?string $title = 'Tiers and how they are reached';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('rank')->label('Rank')->sortable(),
                TextColumn::make('name')->label('Tier'),
                TextColumn::make('reference')
                    ->label('Reference')
                    ->copyable()
                    // A tier reference *is* a group reference: Promotions'
                    // shipped customer-eligibility contract takes exactly this
                    // shape, and the host binds the two together. Neither
                    // module depends on the other and this package ships no
                    // adapter.
                    ->tooltip('A tier reference doubles as the group reference a Promotions offer is gated on. The host binds the two together; nothing here does.'),
                TextColumn::make('rule')
                    ->label('Reached by')
                    ->badge()
                    ->formatStateUsing(fn (TierRule $state): string => self::ruleLabel($state))
                    ->color(fn (TierRule $state): string => $state->needsSpend() ? 'warning' : 'success'),
                TextColumn::make('min_points')
                    ->label('Points needed')
                    ->formatStateUsing(fn (int $state): string => Render::points($state)),
                TextColumn::make('min_spend_minor')
                    ->label('Spend needed')
                    ->state(fn (Tier $record): string => self::spend($record)),
                TextColumn::make('spend_window_days')
                    ->label('Spend counted over')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'All time' : $state.' days')
                    ->placeholder('All time'),
            ])
            ->filters([])
            ->defaultSort('rank')
            // A tier has no page of its own and this manager publishes no view
            // ability, so a clickable row would offer a route it is not
            // authorized for.
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateHeading('This programme has no tiers')
            ->emptyStateDescription('A programme without tiers still earns, spends and expires points. Tiers are standing, and standing is what Promotions gates an offer on.');
    }

    private static function ruleLabel(TierRule $rule): string
    {
        return match ($rule) {
            TierRule::ByPoints => 'Points',
            TierRule::BySpend => 'Spend',
            TierRule::ByBoth => 'Points and spend',
        };
    }

    /**
     * A spend threshold in the programme's currency, or nothing at all when the
     * rule does not use one.
     *
     * A zero threshold on a points-qualified tier is not a threshold, and
     * rendering it as "0.00 GBP" invites somebody to read the host's `||` back
     * into a module that does not have it.
     */
    private static function spend(Tier $record): string
    {
        if (! $record->rule->needsSpend()) {
            return Render::NONE;
        }

        $programme = $record->programme;

        return Render::money(new Money($record->min_spend_minor, $programme->currency, $programme->currency_exponent));
    }
}
