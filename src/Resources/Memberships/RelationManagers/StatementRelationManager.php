<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Liberu\Ecommerce\Loyalty\Data\Allocation;
use Liberu\Ecommerce\Loyalty\Data\StatementLine;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Liberu\Ecommerce\Loyalty\Queries\SubjectStatement;

/**
 * The ledger, rendered — and every debit says which lots it drew from.
 *
 * **That column is the reason this table is fed from the domain query rather
 * than from the entries relation.** "300 points were spent" and "300 points were
 * spent out of the batch that was about to expire" are different answers to a
 * customer asking where their points went, and only the second one is checkable.
 * The lots a debit consumed are *stored*, not recomputed on read: they are
 * derived from the entries **plus the ordering rule**, and a ledger that stored
 * only the entries would answer today's question with tomorrow's rule and
 * silently restate history.
 *
 * The records are arrays, so three things are unwired that would otherwise be
 * typed against a `Model` and fail: the row's `recordUrl`, its `recordAction`,
 * and any view action. There is nothing to open anyway — an entry has no page,
 * this manager publishes no view ability, and a clickable row would offer a
 * route it is not authorized for.
 *
 * **Nothing here can be edited or deleted, and the ledger enforces that twice
 * over.** `LedgerEntry` refuses an update and a delete in model hooks, and the
 * domain's own boundary suite asserts that no file in its `src/` writes to the
 * table through the query builder either — because model events do not fire for
 * `query()->update()`. A correction is a new entry, which is what the goodwill
 * action on this page writes.
 *
 * `description` is not searchable. It is free text a human typed, it is one of
 * the two columns an erasure clears, and a search term persists into the query
 * string.
 */
final class StatementRelationManager extends RelationManager
{
    /**
     * The relationship is declared because a relation manager is defined by one,
     * but the table is fed from `SubjectStatement`: the statement's content is
     * the domain's, and the consumption rows it joins in are not on this
     * relation.
     */
    protected static string $relationship = 'entries';

    protected static ?string $title = 'Statement';

    use DeniesUnpublishedRelationAbilities;

    /** The most recent lines. A statement is a document, not an export. */
    public const LIMIT = 100;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->lines())
            ->columns([
                TextColumn::make('kind')
                    ->label('What happened')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::kindLabel($state))
                    ->color(fn (string $state): string => Render::entryColour(EntryKind::from($state))),
                TextColumn::make('points')
                    ->label('Points')
                    ->formatStateUsing(fn (int $state): string => Render::signedPoints($state)),
                TextColumn::make('drawn_from')
                    ->label('Taken from')
                    ->placeholder(Render::NONE)
                    ->wrap()
                    ->tooltip('Which lots this debit consumed, and how much came out of each. Stored when the debit was written, never recomputed on read.'),
                TextColumn::make('earned_at')
                    ->label('Happened')
                    ->dateTime()
                    ->tooltip('When the thing that earned the points happened. A backfilled purchase earns — and expires — from its own date.'),
                TextColumn::make('recorded_at')
                    ->label('Recorded')
                    ->dateTime()
                    ->tooltip('When we heard about it.')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('expires_on')
                    ->label('Expires')
                    ->placeholder('Never')
                    ->tooltip('The end of that day in the programme\'s timezone. The lot is live on the date itself.'),
                TextColumn::make('cause_ref')
                    ->label('Because of')
                    ->copyable()
                    ->tooltip('The reference of the thing outside this module that caused the entry. It is the idempotency key: the same cause and kind writes one entry.'),
                TextColumn::make('description')->label('Note')->placeholder(Render::NONE)->wrap(),
                TextColumn::make('reference')->label('Entry')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            // Already in the domain's order — most recent first, by the time the
            // thing happened rather than by the time we heard about it.
            ->paginated(false)
            ->filters([])
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateHeading('Nothing has happened to this member yet')
            ->emptyStateDescription('No points have been earned, spent, adjusted or expired. The host had six models, a notification and five test files, and no call site anywhere that put a point in a ledger.');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function lines(): Collection
    {
        $owner = $this->getOwnerRecord();

        if (! $owner instanceof Membership) {
            return collect();
        }

        return collect(array_map(
            fn (StatementLine $line): array => [
                'reference' => $line->reference,
                'kind' => $line->kind->value,
                'points' => $line->points,
                'cause_ref' => $line->causeRef,
                'earned_at' => $line->earnedAt,
                'recorded_at' => $line->recordedAt,
                'expires_on' => $line->expiresOn,
                'description' => $line->description,
                'drawn_from' => self::drawnFrom($line),
            ],
            (new SubjectStatement())($owner, self::LIMIT),
        ));
    }

    private static function drawnFrom(StatementLine $line): ?string
    {
        if ($line->drawnFrom === null || $line->drawnFrom === []) {
            return null;
        }

        return implode(', ', array_map(
            fn (Allocation $allocation): string => Render::points($allocation->points).' from '.$allocation->lotEntryReference,
            $line->drawnFrom,
        ));
    }

    private static function kindLabel(string $kind): string
    {
        return match (EntryKind::from($kind)) {
            EntryKind::Earned => 'Earned',
            EntryKind::Adjusted => 'Adjusted by hand',
            EntryKind::Redeemed => 'Spent',
            EntryKind::Expired => 'Expired',
            EntryKind::Reversed => 'Given back',
        };
    }
}
