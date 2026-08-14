<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Liberu\Ecommerce\Loyalty\Data\Money;
use Liberu\Ecommerce\Loyalty\Enums\TierRule;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\TierAttainment;

/**
 * Which tiers this person reached, when, and on what evidence.
 *
 * **A tier is a judgement, so what is stored is the attainment**: "reached Gold
 * on this date, on this evidence". There is no mutable `current_tier` column
 * that a nightly job recomputes and overwrites — the host's version of that
 * column was `customers.loyalty_tier_id`, added with a foreign key, named in no
 * `$fillable`, related to nothing and mentioned by no code anywhere in the
 * application.
 *
 * **Dropping below a threshold ends an attainment with a date; it never erases
 * one.** "When did I lose Gold?" is a question a merchant is asked and a column
 * cannot answer, so this table is a history and its rows accumulate.
 *
 * The evidence is stamped because thresholds move. A tier reached at 5,000
 * points and later re-scoped to 8,000 should not make last March look like a
 * mistake, and the rule in force at the time is stamped alongside the numbers
 * for the same reason.
 */
final class AttainmentsRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'attainments';

    protected static ?string $title = 'Tiers reached';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tier.name')->label('Tier'),
                TextColumn::make('attained_on')->label('Reached')->sortable(),
                TextColumn::make('ended_on')
                    ->label('Held until')
                    ->placeholder('Still held')
                    ->badge()
                    ->color(fn (?string $state): string => $state === null ? 'success' : 'gray'),
                TextColumn::make('rule')
                    ->label('Rule in force then')
                    ->formatStateUsing(fn (TierRule $state): string => match ($state) {
                        TierRule::ByPoints => 'Points',
                        TierRule::BySpend => 'Spend',
                        TierRule::ByBoth => 'Points and spend',
                    }),
                TextColumn::make('evidence_points')
                    ->label('Points then')
                    ->formatStateUsing(fn (int $state): string => Render::points($state)),
                TextColumn::make('evidence_spend_minor')
                    ->label('Spend then')
                    ->state(fn (TierAttainment $record): string => self::spend($record)),
                TextColumn::make('reference')->label('Attainment')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->defaultSort('attained_on', 'desc')
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateHeading('No tier has been reached')
            ->emptyStateDescription('Tiers are judged when somebody evaluates them. Nothing here recomputes standing on read: a query that did would be a second opinion about a person\'s tier that could disagree with the one on the record.');
    }

    /**
     * The spend that was counted, with the currency it was counted in.
     *
     * Null means the rule did not use spend, which is not the same as zero spend
     * and is not rendered as `0.00`.
     */
    private static function spend(TierAttainment $record): string
    {
        if ($record->evidence_spend_minor === null || $record->evidence_currency === null) {
            return Render::NONE;
        }

        return Render::money(new Money(
            $record->evidence_spend_minor,
            $record->evidence_currency,
            $record->membership->programme->currency_exponent,
        ));
    }
}
