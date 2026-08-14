<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Liberu\Ecommerce\Loyalty\Support\LedgerReplay;
use UnitEnum;

/**
 * The ledgers this merchant cannot replay, and the entries that made the replay
 * refuse.
 *
 * **This is the screen that earns the panel**, and it is the fifth statement of
 * the blast-radius rule made visible. An expiry that cannot say which lot it
 * consumed does not run, and says so — one membership, not the run. So there has
 * to be somewhere the "says so" lands, or the rule degrades into a job that
 * quietly skips people forever.
 *
 * Three things make a replay refuse, and each is something an import, a restored
 * backup or a future bug can produce: a debit whose consumption rows do not sum
 * to its magnitude; a debit drawing on a lot that had not been earned yet at that
 * point in the sequence; and a lot drawn past its own size. The domain names the
 * **entries** rather than classifying them, and so does this table: the entry
 * reference is the thing an operator can look up, and inventing a category here
 * would be this panel having a second opinion about a replay it did not run.
 *
 * **No balance appears on this page, and none can.** A membership in this state
 * has no computable balance — the domain reports `points: null`, not `0` — so
 * there is nothing to render and rendering `0` would be a customer told their
 * points are gone. That is the whole of the correction to the host, whose
 * `expirePoints()` clamped every lapsing lot to
 * `min($transaction->points, max(0, $this->balance))` under a comment reading
 * "no per-lot tracking — clamp to the running balance". The clamp was right about
 * the danger and honest about its ceiling; taking a number off a total is what it
 * had to do because no lot could say what was left in it.
 *
 * **There is nothing here that repairs anything**, and that is deliberate. A
 * "fix it" button would have to invent an allocation, which is exactly the guess
 * the module refuses to make. Reconciliation is a person reading the entries and
 * a correcting entry being written, which is what the goodwill action on a
 * member's page is for.
 */
final class Reconciliation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationLabel = 'Needs reconciliation';

    protected static UnitEnum|string|null $navigationGroup = 'Loyalty';

    protected static ?int $navigationSort = 40;

    protected static ?string $title = 'Ledgers that cannot be replayed';

    protected static ?string $slug = 'loyalty/reconciliation';

    protected string $view = 'ecommerce-loyalty-filament::pages.reconciliation';

    public function getSubheading(): string
    {
        return 'A balance is a replay over an ordered ledger, and these ledgers do not replay. '
            .'Their expiry does not run, their liability is not counted, and no number is shown for them anywhere in this panel — '
            .'a balance nobody could compute, rendered as zero, is a customer told their points are gone.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->unreplayable())
            ->columns([
                TextColumn::make('programme')->label('Programme'),
                TextColumn::make('subject_ref')->label('Subject')->copyable(),
                TextColumn::make('membership')
                    ->label('Membership')
                    ->copyable()
                    ->tooltip('Search this reference on the members screen to read the statement.'),
                TextColumn::make('reason')
                    ->label('Why it will not replay')
                    ->wrap(),
            ])
            ->paginated(false)
            // Nothing is searchable, filterable or sortable. This is a queue that
            // should be empty, in the order the memberships were created, and a
            // filter on it is a way to stop looking at somebody.
            ->filters([])
            // Array records, so the row's URL and action are unwired: both are
            // typed against a Model. There is nothing to open from here anyway.
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([])
            ->headerActions([])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading('Every ledger in this merchant replays')
            ->emptyStateDescription('Every debit can say which lots it drew from, no debit draws on a lot that did not exist yet, and no lot has been drawn past its size. Expiry runs for everybody and the liability figure is whole.');
    }

    /**
     * Every membership in this merchant whose ledger the domain's own replay
     * refuses.
     *
     * ponytail: one replay per membership, on page load, unpaginated. The domain
     * has no query for "which ledgers are broken" and cannot have one — the
     * answer is not expressible in SQL, because it depends on walking the entries
     * in order. `cursor()` keeps it off the heap; if a merchant ever has enough
     * members for this to be slow, the queue belongs behind a scheduled job
     * writing its findings down, not behind a cleverer query.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function unreplayable(): Collection
    {
        $rows = [];

        foreach (Membership::query()
            ->where('tenant_id', PanelTenant::current())
            ->with('programme')
            ->orderBy('id')
            ->cursor() as $membership) {
            $state = LedgerReplay::forMembership($membership);

            if ($state->isReconcilable()) {
                continue;
            }

            $rows[] = [
                'programme' => $membership->programme->name,
                'subject_ref' => (string) $membership->subject_ref,
                'membership' => (string) $membership->reference,
                'reason' => Render::unreplayableBecause($state->unreconciled),
            ];
        }

        return collect($rows);
    }
}
