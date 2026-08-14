<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\Column;
use Illuminate\Support\Facades\Config;
use Liberu\Ecommerce\Loyalty\Actions\ReverseRedemption;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Enums\RedemptionStatus;
use Liberu\Ecommerce\Loyalty\Enums\RewardKind;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\Pages\ListRedemptions;
use Liberu\Ecommerce\Loyalty\Filament\Tests\Fakes\FakeDeliverer;
use Liberu\Ecommerce\Loyalty\Models\LedgerEntry;
use Liberu\Ecommerce\Loyalty\Models\Redemption;
use Livewire\Livewire;

it('lists the promises this merchant has made', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, name: 'Members’ badge', pointsCost: 100);
    $redemption = redeem($membership, $prize);

    Livewire::test(ListRedemptions::class)
        ->assertCanSeeTableRecords(Redemption::query()->get())
        ->assertSee($redemption->reference)
        ->assertSee('Promised, not yet confirmed');
});

it('records that what was promised was handed over, and moves nothing in the ledger', function (): void {
    Config::set('loyalty.seams.redemption_delivery', FakeDeliverer::class);

    $programme = programme();
    $membership = enrol($programme);
    award($membership, 5000, 'order-1');
    $prize = reward($programme, name: 'Ten pounds off', kind: RewardKind::DiscountAmount, pointsCost: 1000, valueMinor: 1000);
    $redemption = redeem($membership, $prize);

    $entriesBefore = LedgerEntry::query()->count();

    Livewire::test(ListRedemptions::class)
        ->callAction(TestAction::make('markFulfilled')->table($redemption), ['delivery_ref' => 'gc_9876'])
        ->assertHasNoActionErrors();

    expect($redemption->refresh()->status)->toBe(RedemptionStatus::Fulfilled)
        ->and($redemption->delivery_ref)->toBe('gc_9876')
        // The points went when the redemption was written. Confirming delivery
        // is a fact about somebody else's system, not a movement in ours.
        ->and(LedgerEntry::query()->count())->toBe($entriesBefore);
});

it('gives points back into the lots they came out of, on those lots’ own expiry dates', function (): void {
    // The decision, asserted. Refunding points with a renewed expiry is a way
    // of handing out value nobody granted, and it is the kind of thing
    // discovered a year later in a liability reconciliation.
    $programme = programme(expiryDays: 30);
    $membership = enrol($programme);
    $lot = award($membership, 500, 'order-1', CarbonImmutable::now()->subDays(10));
    $prize = reward($programme, pointsCost: 100, remaining: 5);
    $redemption = redeem($membership, $prize);

    Livewire::test(ListRedemptions::class)
        ->callAction(TestAction::make('reverse')->table($redemption), ['reason' => 'Sent the wrong badge'])
        ->assertHasNoActionErrors();

    $credit = LedgerEntry::query()->where('kind', EntryKind::Reversed->value)->firstOrFail();

    expect($redemption->refresh()->status)->toBe(RedemptionStatus::Reversed)
        ->and($credit->points)->toBe(100)
        ->and($credit->expires_on)->toBe($lot->expires_on)
        // And the stock it took comes back, because the cap and the count are
        // about redemptions that still stand.
        ->and($prize->refresh()->remaining)->toBe(5);
});

it('reverses once when reversal is asked for twice', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, pointsCost: 100);
    $redemption = redeem($membership, $prize);

    Livewire::test(ListRedemptions::class)
        ->callAction(TestAction::make('reverse')->table($redemption), ['reason' => null])
        ->assertHasNoActionErrors();

    // The action hides itself once reversed — but the domain is the guarantee,
    // not the button, so it is called again directly.
    app(ReverseRedemption::class)($redemption->refresh());

    expect(LedgerEntry::query()->where('kind', EntryKind::Reversed->value)->count())->toBe(1);
});

it('offers no fulfilment on a reversed promise and no reversal on a reversed one', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, pointsCost: 100);
    $redemption = redeem($membership, $prize);

    app(ReverseRedemption::class)($redemption);

    Livewire::test(ListRedemptions::class)
        ->assertActionHidden(TestAction::make('markFulfilled')->table($redemption->refresh()))
        ->assertActionHidden(TestAction::make('reverse')->table($redemption));
});

it('never says try again, because nothing in this module is transient', function (): void {
    // Every refusal here is permanent: there is no 423 and no in-flight claim.
    // A courtesy retry prompt on a permanent refusal is a lie the panel tells
    // on the domain's behalf.
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, pointsCost: 100);
    redeem($membership, $prize);

    Livewire::test(ListRedemptions::class)
        ->assertDontSee('try again')
        ->assertDontSee('shortly');
});

it('never makes a delivery reference searchable or filterable', function (): void {
    // It is a reference into somebody else's system, kept so a support
    // conversation has a thread to pull. Search terms and filter state both
    // persist into the query string.
    $table = Livewire::test(ListRedemptions::class)->instance()->getTable();

    $searchable = array_map(
        fn (Column $column): string => $column->getName(),
        array_filter($table->getColumns(), fn (Column $column): bool => $column->isSearchable()),
    );

    $filters = array_keys($table->getFilters());

    expect($searchable)->not->toContain('delivery_ref')
        ->and($filters)->toBe(['status']);
});
