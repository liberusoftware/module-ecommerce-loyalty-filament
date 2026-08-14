<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Support;

use Liberu\Ecommerce\Loyalty\Data\BalanceView;
use Liberu\Ecommerce\Loyalty\Data\LiabilityView;
use Liberu\Ecommerce\Loyalty\Data\Money;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Enums\RedemptionStatus;

/**
 * The sentences this panel is most likely to get wrong, written once so it
 * cannot write them differently on two screens.
 *
 * The module's shaping fact is that nothing in the host ever awarded, spent or
 * expired a point, and its expiry clamped each lapsing lot to
 * `min($transaction->points, max(0, $this->balance))` — a number taken off a
 * total because no lot could say what was left in it. Every rule here exists to
 * stop this panel restating that:
 *
 * - **A balance that could not be replayed is never rendered as a number**, and
 *   never as `0`. `0` is a customer told their points are gone.
 * - **A membership needing reconciliation renders the reason**, which is the
 *   entries the replay could not attribute, not a red dot.
 * - **A liability that omitted the accounts it could not read is understated**,
 *   which is the direction nobody notices on the number an auditor asks about.
 *   So the count of unreadable memberships is on the face of the figure.
 */
final class Render
{
    public const NONE = '—';

    public const NOT_REPLAYABLE = 'Needs reconciliation';

    /**
     * A balance, or the reason there is not one.
     *
     * Never `0` and never a guess. `BalanceView::$points` is `null` exactly when
     * the ledger could not be replayed, and the domain publishes the entries
     * that made it refuse; both halves are rendered together because a bare
     * "needs reconciliation" is a flag, and a flag is what somebody dismisses.
     */
    public static function balance(BalanceView $balance): string
    {
        if (! $balance->reconcilable || $balance->points === null) {
            return self::NOT_REPLAYABLE.': '.self::unreplayableBecause($balance->unreconciled);
        }

        return self::points($balance->points);
    }

    /**
     * Why a ledger could not be replayed, in the domain's own terms.
     *
     * Three things make the replay refuse — a debit whose consumption rows do
     * not sum to its magnitude, a debit drawing on a lot that did not exist yet,
     * and a lot drawn past its size — and it names the entries rather than
     * classifying them. So does this: the entry reference is the thing an
     * operator can look up, and inventing a category here would be this panel
     * having a second opinion about a replay it did not run.
     *
     * @param  list<string>  $entries
     */
    public static function unreplayableBecause(array $entries): string
    {
        if ($entries === []) {
            return 'the ledger could not be replayed and the domain named no entry, which is itself a defect worth reporting';
        }

        $count = count($entries);
        $noun = $count === 1 ? 'entry' : 'entries';

        return $count.' ledger '.$noun.' could not be attributed to a lot ('.implode(', ', $entries).')';
    }

    /** Points, grouped, and never a currency — points are integers with no currency. */
    public static function points(?int $points): string
    {
        return $points === null ? self::NONE : number_format($points);
    }

    /** A signed point movement, so a debit reads as one on a statement. */
    public static function signedPoints(int $points): string
    {
        return ($points > 0 ? '+' : '').number_format($points);
    }

    /**
     * Money as its decimal string and its currency, never as a float.
     *
     * The decimal comes from `Money::decimal()`, which is string arithmetic:
     * `(int) (19.99 * 100)` is 1998, and this panel is the last place that
     * should introduce the error the domain went to trouble to avoid.
     */
    public static function money(?Money $money): string
    {
        return $money === null ? self::NONE : $money->decimal().' '.$money->currency;
    }

    /**
     * The liability figure with the accounts it could not read on its face.
     *
     * Not a footnote and not a tooltip. A number that quietly excluded four
     * memberships is a number somebody puts in a reconciliation.
     */
    public static function liability(LiabilityView $liability): string
    {
        $figure = self::points($liability->points).' points ('.self::money($liability->value).')';

        if ($liability->isComplete()) {
            return $figure.' across '.$liability->memberships.' memberships';
        }

        return $figure.' across '.$liability->memberships.' memberships, and '
            .count($liability->unreconcilable).' more that could not be read: '
            .implode(', ', $liability->unreconcilable);
    }

    public static function entryColour(EntryKind $kind): string
    {
        return match ($kind) {
            EntryKind::Earned => 'success',
            EntryKind::Reversed => 'info',
            EntryKind::Redeemed => 'primary',
            // Expiry is the one movement nobody chose, so it is the one that is
            // coloured like a loss.
            EntryKind::Expired => 'warning',
            EntryKind::Adjusted => 'gray',
        };
    }

    public static function redemptionColour(RedemptionStatus $status): string
    {
        return match ($status) {
            RedemptionStatus::Fulfilled => 'success',
            // Promised is not a success. The points are gone and somebody else
            // still owes the value; the host called this state `pending` and
            // never wrote another.
            RedemptionStatus::Promised => 'warning',
            RedemptionStatus::Reversed => 'gray',
        };
    }
}
