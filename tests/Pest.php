<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Liberu\Ecommerce\Loyalty\Actions\AwardPoints;
use Liberu\Ecommerce\Loyalty\Actions\EnrolSubject;
use Liberu\Ecommerce\Loyalty\Actions\RedeemReward;
use Liberu\Ecommerce\Loyalty\Data\AwardInput;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Enums\RewardKind;
use Liberu\Ecommerce\Loyalty\Enums\TierRule;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Tests\TestCase;
use Liberu\Ecommerce\Loyalty\Filament\Tests\TestTenant;
use Liberu\Ecommerce\Loyalty\Models\LedgerEntry;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Liberu\Ecommerce\Loyalty\Models\Programme;
use Liberu\Ecommerce\Loyalty\Models\Redemption;
use Liberu\Ecommerce\Loyalty\Models\Reward;
use Liberu\Ecommerce\Loyalty\Models\Tier;
use Liberu\Ecommerce\Loyalty\Support\Reference;

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function (): void {
        TestTenant::reset();

        // Both seams unbound by default, exactly as the domain ships them. A
        // test that inherited a binding from the test before it would be
        // proving the opposite of what it says.
        Config::set('loyalty.seams.qualifying_spend', null);
        Config::set('loyalty.seams.redemption_delivery', null);

        // Neither memo survives a test, for the same reason neither survives a
        // page load: a figure carried past the thing it counted is a figure
        // somebody reads after it moved.
        ProgrammeResource::forgetLiability();
        MembershipResource::forgetBalance();
    })
    ->in(__DIR__.'/Feature');

/**
 * A programme.
 *
 * There is no domain action that creates one and this package publishes no
 * screen that does either, so the fixture writes the row — which is exactly the
 * shape a seeder or a host migration has.
 *
 * `is_active` is deliberately not passed. The model carries it in
 * `protected $attributes`, because `create()` does not read a column default
 * back, and a boolean that is `null` rather than `false` is invisible to a
 * domain suite and fatal to a panel that hands it to a typed parameter.
 */
function programme(
    string $tenantId = TestTenant::PRIMARY,
    string $name = 'Rewards',
    string $currency = 'GBP',
    int $exponent = 2,
    int $earnPoints = 1,
    int $earnPerMinor = 100,
    int $valueMinor = 1,
    int $valuePoints = 1,
    string $timezone = 'Europe/London',
    ?int $expiryDays = 365,
    int $minRedemption = 0,
    ?int $dailyCap = null,
): Programme {
    $programme = new Programme();

    $programme->forceFill([
        'reference' => Reference::mint('lpr'),
        'tenant_id' => $tenantId,
        'name' => $name,
        'description' => 'Earn points on what you buy.',
        'currency' => $currency,
        'currency_exponent' => $exponent,
        'earn_points' => $earnPoints,
        'earn_per_minor' => $earnPerMinor,
        'value_minor' => $valueMinor,
        'value_points' => $valuePoints,
        'timezone' => $timezone,
        'expiry_days' => $expiryDays,
        'min_redemption_points' => $minRedemption,
        'daily_earn_cap' => $dailyCap,
    ])->save();

    return $programme;
}

/** A membership, through the published action, which is idempotent on the subject. */
function enrol(Programme $programme, string $subjectRef = 'person-1'): Membership
{
    return app(EnrolSubject::class)($programme, $subjectRef);
}

/** A lot, through the published action, so the cause key and the earn cap both apply. */
function award(
    Membership $membership,
    int $points = 500,
    string $causeRef = 'order-1',
    ?CarbonImmutable $earnedAt = null,
    EntryKind $kind = EntryKind::Earned,
): LedgerEntry {
    return app(AwardPoints::class)($membership, new AwardInput(
        causeRef: $causeRef,
        points: $points,
        kind: $kind,
        earnedAt: $earnedAt,
        description: 'Points from a purchase',
    ));
}

function tier(
    Programme $programme,
    string $name = 'Gold',
    TierRule $rule = TierRule::ByPoints,
    int $minPoints = 100,
    int $minSpendMinor = 0,
    int $rank = 1,
    ?int $spendWindowDays = null,
): Tier {
    $tier = new Tier();

    $tier->forceFill([
        'reference' => Reference::mint('ltr'),
        'tenant_id' => $programme->tenant_id,
        'programme_id' => $programme->id,
        'name' => $name,
        'rule' => $rule,
        'min_points' => $minPoints,
        'min_spend_minor' => $minSpendMinor,
        'spend_window_days' => $spendWindowDays,
        'rank' => $rank,
    ])->save();

    return $tier;
}

/**
 * A reward. `is_active` is not passed, for the same reason it is not passed to a
 * programme.
 */
function reward(
    Programme $programme,
    string $name = 'Members\' badge',
    RewardKind $kind = RewardKind::Badge,
    int $pointsCost = 100,
    ?int $remaining = null,
    ?int $maxPerSubject = null,
    ?int $valueMinor = null,
): Reward {
    $reward = new Reward();

    $reward->forceFill([
        'reference' => Reference::mint('lrw'),
        'tenant_id' => $programme->tenant_id,
        'programme_id' => $programme->id,
        'name' => $name,
        'kind' => $kind,
        'points_cost' => $pointsCost,
        'value_minor' => $valueMinor,
        'value_currency' => $valueMinor === null ? null : $programme->currency,
        'value_exponent' => $valueMinor === null ? null : $programme->currency_exponent,
        'remaining' => $remaining,
        'max_per_subject' => $maxPerSubject,
    ])->save();

    return $reward;
}

/** A redemption, through the published action, so the lots it drew from are recorded. */
function redeem(Membership $membership, Reward $reward, string $causeRef = 'ticket-1'): Redemption
{
    return app(RedeemReward::class)($membership, $reward, $causeRef);
}

/**
 * A ledger the replay refuses.
 *
 * Detection (1): a debit whose consumption rows do not sum to its magnitude —
 * **the shape every one of the host's debits had**, because it had no lot
 * tracking at all. Written straight to the table, which is what an import or a
 * restored backup does; the domain's own actions cannot produce it.
 */
function breakLedger(Membership $membership, int $debit = 200): LedgerEntry
{
    $programme = $membership->programme()->firstOrFail();
    $entry = new LedgerEntry();

    $entry->forceFill([
        'reference' => Reference::mint('len'),
        'tenant_id' => $membership->tenant_id,
        'programme_id' => $programme->id,
        'membership_id' => $membership->id,
        'kind' => EntryKind::Redeemed,
        'points' => -$debit,
        'cause_ref' => 'imported-'.Reference::mint('cause'),
        'expires_on' => null,
        'earned_at' => CarbonImmutable::now(),
        'recorded_at' => CarbonImmutable::now(),
        'description' => 'Imported from the old system',
    ])->save();

    return $entry;
}
