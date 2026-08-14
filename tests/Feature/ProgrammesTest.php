<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Liberu\Ecommerce\Loyalty\Enums\RewardKind;
use Liberu\Ecommerce\Loyalty\Enums\TierRule;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ListProgrammes;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ViewProgramme;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\RewardsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\TiersRelationManager;
use Liberu\Ecommerce\Loyalty\Models\LedgerEntry;
use Liberu\Ecommerce\Loyalty\Models\Programme;
use Livewire\Livewire;

it('lists this merchant’s programmes with the rate as two integers', function (): void {
    programme(name: 'Rewards', earnPoints: 5, earnPerMinor: 100, valueMinor: 1, valuePoints: 1);

    Livewire::test(ListProgrammes::class)
        ->assertCanSeeTableRecords(Programme::query()->get())
        ->assertSee('Rewards')
        // "5 points per 1.00 GBP", never a decimal rate and never a column
        // named for a currency. The host held `points_per_dollar decimal(10,2)`
        // and had no currency column on any of its six tables.
        ->assertSee('5 points per 1.00 GBP')
        ->assertSee('0.01 GBP per 1 points')
        ->assertDontSee('points_per_dollar');
});

it('reads a boolean column default back as a boolean, not as null', function (): void {
    // The trap that a green domain suite cannot see: `create()` does not read a
    // column default back, so a boolean with no `protected $attributes` entry
    // is `null` — and null is not false. Nothing inside a domain package hands
    // it to a typed parameter; a panel does, on every render.
    $programme = programme();

    expect($programme->is_active)->toBeTrue()
        ->and($programme->is_active)->toBeBool();

    Livewire::test(ListProgrammes::class)->assertOk();
});

it('counts members through a relation that restates its tenant, and does not report zero', function (): void {
    // §8.2. A relation restating its tenant as `where('tenant_id', (string)
    // $this->tenant_id)` builds from a *fresh* instance whose tenant is null,
    // becomes `where('tenant_id', '')`, and every `withCount` silently reports
    // zero — the mirror image of a tenancy leak and just as wrong. A test that
    // only asserted the column renders would pass either way.
    $programme = programme();
    enrol($programme, 'person-1');
    enrol($programme, 'person-2');

    $counted = ProgrammeResource::getEloquentQuery()->firstOrFail();

    expect($counted->memberships_count)->toBe(2);

    Livewire::test(ListProgrammes::class)->assertSee('2');
});

it('shows the outstanding liability with the memberships it could not read named on its face', function (): void {
    $programme = programme(valueMinor: 1, valuePoints: 1);

    $whole = enrol($programme, 'person-1');
    award($whole, 500, 'order-1');

    $broken = enrol($programme, 'person-2');
    award($broken, 300, 'order-2');
    breakLedger($broken);

    Livewire::test(ViewProgramme::class, ['record' => $programme->reference])
        ->assertOk()
        // 500 readable points at a penny each.
        ->assertSee('500 points (5.00 GBP)')
        // Named, not folded in at zero. Understating a liability is the
        // direction nobody notices, on the number an auditor asks about.
        ->assertSee('that could not be read')
        ->assertSee($broken->reference);
});

it('runs expiry from the panel and reports what it retired', function (): void {
    $programme = programme(expiryDays: 30);
    $membership = enrol($programme);
    award($membership, 400, 'order-1', CarbonImmutable::now()->subDays(90));

    Livewire::test(ViewProgramme::class, ['record' => $programme->reference])
        ->callAction(TestAction::make('runExpiry'))
        ->assertHasNoActionErrors();

    $expired = LedgerEntry::query()->where('kind', 'expired')->get();

    expect($expired)->toHaveCount(1)
        ->and($expired->first()->points)->toBe(-400);
});

it('skips a membership whose ledger cannot be replayed, names it, and expires everybody else', function (): void {
    // §5.2, the fifth statement of the blast-radius rule: one membership, not
    // the run. The host instead clamped every lapsing lot to the running
    // balance, because no lot could say what was left in it.
    $programme = programme(expiryDays: 30);

    $good = enrol($programme, 'person-1');
    award($good, 400, 'order-1', CarbonImmutable::now()->subDays(90));

    $bad = enrol($programme, 'person-2');
    award($bad, 700, 'order-2', CarbonImmutable::now()->subDays(90));
    breakLedger($bad);

    Livewire::test(ViewProgramme::class, ['record' => $programme->reference])
        ->callAction(TestAction::make('runExpiry'))
        ->assertHasNoActionErrors();

    $expired = LedgerEntry::query()->where('kind', 'expired')->get();

    expect($expired)->toHaveCount(1)
        ->and((int) $expired->first()->membership_id)->toBe((int) $good->id);
});

it('lists tiers with the rule each one is reached by, and no discount', function (): void {
    $programme = programme();
    tier($programme, name: 'Silver', rule: TierRule::ByPoints, minPoints: 100, rank: 1);
    tier($programme, name: 'Gold', rule: TierRule::ByBoth, minPoints: 500, minSpendMinor: 50000, rank: 2);

    Livewire::test(TiersRelationManager::class, [
        'ownerRecord' => $programme,
        'pageClass' => ViewProgramme::class,
    ])
        ->assertSee('Silver')
        ->assertSee('Gold')
        ->assertSee('Points and spend')
        ->assertSee('500.00 GBP')
        // A tier confers standing here. The benefit conferred *because of*
        // standing is an offer, and Promotions shipped in wave 12 owning
        // offers — so `discount_percentage` is not extracted and is never
        // rendered.
        ->assertDontSee('Discount')
        ->assertDontSee('discount_percentage');
});

it('shows a points-qualified tier no spend threshold at all, rather than zero', function (): void {
    $programme = programme();
    tier($programme, name: 'Silver', rule: TierRule::ByPoints, minPoints: 100, minSpendMinor: 0, rank: 1);

    Livewire::test(TiersRelationManager::class, [
        'ownerRecord' => $programme,
        'pageClass' => ViewProgramme::class,
    ])
        // "0.00 GBP" would invite somebody to read the host's `||` back into a
        // module that does not have it: a tier reachable by either is
        // `ByPoints` with a spend threshold of zero, said out loud.
        ->assertDontSee('0.00 GBP');
});

it('marks a reward that cannot be redeemed without a deliverer bound', function (): void {
    $programme = programme();
    reward($programme, name: 'Ten pounds off', kind: RewardKind::DiscountAmount, pointsCost: 1000, valueMinor: 1000);
    reward($programme, name: 'Members’ badge', pointsCost: 100);

    Livewire::test(RewardsRelationManager::class, [
        'ownerRecord' => $programme,
        'pageClass' => ViewProgramme::class,
    ])
        ->assertSee('An amount off')
        ->assertSee('A badge')
        ->assertSee('10.00 GBP');
});

it('renders an unlimited reward stock as unlimited, which is not zero', function (): void {
    $programme = programme();
    reward($programme, name: 'Badge', remaining: null, maxPerSubject: null);

    Livewire::test(RewardsRelationManager::class, [
        'ownerRecord' => $programme,
        'pageClass' => ViewProgramme::class,
    ])->assertSee('Unlimited');
});

it('offers no multiplier field anywhere on a programme screen', function (): void {
    // §8.7. `points_multiplier` is legitimately ours — a rule about our own
    // ledger, unlike a tier discount — and the domain deliberately does not
    // ship it, because an unexercised earn rule is a lying constraint. A field
    // here would be this package claiming a behaviour the domain does not have.
    $programme = programme();

    Livewire::test(ViewProgramme::class, ['record' => $programme->reference])
        ->assertDontSee('multiplier')
        ->assertDontSee('Multiplier');
});
