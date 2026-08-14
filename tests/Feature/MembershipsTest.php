<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\Column;
use Illuminate\Support\Facades\Config;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Enums\TierRule;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ListMemberships;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ViewMembership;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\AttainmentsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\RedemptionsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\StatementRelationManager;
use Liberu\Ecommerce\Loyalty\Models\LedgerEntry;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Livewire\Livewire;

it('lists members without a balance column, because there is no balance to sort by', function (): void {
    // The module, in one assertion. A balance is a replay over an ordered
    // ledger; there is no stored figure in the schema, and a column that looked
    // like one would be sortable — and a sortable balance is a promise that a
    // number exists to sort by. The host's version of that column was three,
    // moved by `increment()` and `decrement()` with the ledger row written
    // afterwards and outside any transaction.
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500);

    $names = array_map(
        fn (Column $column): string => $column->getName(),
        Livewire::test(ListMemberships::class)->instance()->getTable()->getColumns(),
    );

    expect($names)->not->toContain('balance')
        ->and($names)->not->toContain('points')
        ->and($names)->toContain('subject_ref');
});

it('replays a balance on the member’s own page, as at the merchant’s own day', function (): void {
    $programme = programme(valueMinor: 1, valuePoints: 1, expiryDays: 30);
    $membership = enrol($programme);
    award($membership, 500, 'order-1');

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->assertOk()
        ->assertSee('500')
        ->assertSee('5.00 GBP')
        // What lapses next, and when. A statement that cannot say "300 points
        // expire on 31 March" is a statement telling somebody their points are
        // safe.
        ->assertSee(CarbonImmutable::now()->addDays(30)->toDateString());
});

it('shows the reason a ledger will not replay, and no number at all', function (): void {
    $programme = programme();
    $membership = enrol($programme, 'person-1');
    $entry = award($membership, 300, 'order-1');
    $broken = breakLedger($membership, 200);

    $page = Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->assertOk()
        ->assertSee('Needs reconciliation')
        // The reason, which is the entries the replay could not attribute —
        // never a bare flag, and never a category this panel invented for a
        // replay it did not run.
        ->assertSee('could not be attributed to a lot')
        ->assertSee($broken->reference);

    // And no balance, in either direction: not the earned total, not a zero.
    // A balance nobody could compute, rendered as zero, is a customer told
    // their points are gone.
    $balance = MembershipResource::balance($membership);

    expect($balance->points)->toBeNull()
        ->and($balance->reconcilable)->toBeFalse()
        ->and($balance->value)->toBeNull();

    $page->assertDontSee($entry->reference);
});

it('shows which lots every debit drew from', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    $lot = award($membership, 500, 'order-1');
    $prize = reward($programme, pointsCost: 100);
    redeem($membership, $prize);

    Livewire::test(StatementRelationManager::class, [
        'ownerRecord' => $membership,
        'pageClass' => ViewMembership::class,
    ])
        ->assertSee('Earned')
        ->assertSee('Spent')
        // "300 points were spent" and "300 points were spent out of the batch
        // that was about to expire" are different answers, and only the second
        // one is checkable.
        ->assertSee('100 from '.$lot->reference);
});

it('never makes a member’s free-text note searchable', function (): void {
    // A note is free text a human typed, it is one of the two columns an
    // erasure clears, and a search term persists into the query string.
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 100);

    $searchable = array_filter(
        Livewire::test(StatementRelationManager::class, [
            'ownerRecord' => $membership,
            'pageClass' => ViewMembership::class,
        ])->instance()->getTable()->getColumns(),
        fn (Column $column): bool => $column->isSearchable(),
    );

    expect(array_map(fn (Column $column): string => $column->getName(), $searchable))->toBe([]);
});

it('records a goodwill movement through the domain action, with its cause', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 100, 'order-1');

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('award'), [
            'points' => 250,
            'cause_ref' => 'ticket-4711',
            'description' => 'Apologised for the late delivery',
        ])
        ->assertHasNoActionErrors();

    $entry = LedgerEntry::query()->where('cause_ref', 'ticket-4711')->firstOrFail();

    expect($entry->kind)->toBe(EntryKind::Adjusted)
        ->and($entry->points)->toBe(250)
        // Not a fresh date and not the panel's own: the programme's schedule.
        ->and($entry->expires_on)->toBe(CarbonImmutable::now()->addDays(365)->toDateString());
});

it('writes one entry when the same cause is recorded twice', function (): void {
    // The idempotency key is a natural one: the cause exists before we do, so
    // there is nothing for us to mint and nothing for a client to change.
    $programme = programme();
    $membership = enrol($programme);

    foreach ([1, 2] as $ignored) {
        Livewire::test(ViewMembership::class, ['record' => $membership->reference])
            ->callAction(TestAction::make('award'), [
                'points' => 100,
                'cause_ref' => 'ticket-4711',
                'description' => null,
            ])
            ->assertHasNoActionErrors();
    }

    expect(LedgerEntry::query()->where('cause_ref', 'ticket-4711')->count())->toBe(1);
});

it('makes a negative goodwill movement say which lots it took from', function (): void {
    // There is no such thing here as a number that comes off a total: a
    // negative adjustment is a debit and records its allocation, exactly like a
    // redemption.
    $programme = programme();
    $membership = enrol($programme);
    $lot = award($membership, 500, 'order-1');

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('award'), [
            'points' => -200,
            'cause_ref' => 'correction-1',
            'description' => 'Awarded twice by mistake',
        ])
        ->assertHasNoActionErrors();

    $entry = LedgerEntry::query()->where('cause_ref', 'correction-1')->firstOrFail();

    expect($entry->points)->toBe(-200)
        ->and($entry->drawnFrom()->sum('points'))->toBe(200)
        ->and((int) $entry->drawnFrom()->firstOrFail()->lot_entry_id)->toBe((int) $lot->id);
});

it('writes nothing and says why when a goodwill debit is larger than the balance', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 100, 'order-1');

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('award'), [
            'points' => -900,
            'cause_ref' => 'correction-1',
            'description' => null,
        ])
        ->assertHasNoActionErrors();

    expect(LedgerEntry::query()->where('cause_ref', 'correction-1')->exists())->toBeFalse();
});

it('refuses a goodwill movement of zero rather than writing an entry that means nothing', function (): void {
    $programme = programme();
    $membership = enrol($programme);

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('award'), [
            'points' => 0,
            'cause_ref' => 'correction-1',
            'description' => null,
        ])
        ->assertHasNoActionErrors();

    expect(LedgerEntry::query()->where('cause_ref', 'correction-1')->exists())->toBeFalse();
});

it('evaluates tiers and records the attainment as a dated fact', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $gold = tier($programme, name: 'Gold', rule: TierRule::ByPoints, minPoints: 100, rank: 1);

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('evaluateTiers'))
        ->assertHasNoActionErrors();

    Livewire::test(AttainmentsRelationManager::class, [
        'ownerRecord' => $membership,
        'pageClass' => ViewMembership::class,
    ])
        ->assertSee('Gold')
        ->assertSee('Still held')
        // The evidence is stamped, because thresholds move and last March
        // should not become a mistake.
        ->assertSee('500');

    expect($membership->attainments()->whereNull('ended_on')->count())->toBe(1)
        ->and((int) $membership->attainments()->firstOrFail()->tier_id)->toBe((int) $gold->id);
});

it('reports a spend-qualified tier as unjudged rather than demoting anybody', function (): void {
    // The spend seam is optional and unbound by default. Unbound, a `BySpend`
    // tier refuses to evaluate and says why, and a `ByPoints` tier on the same
    // programme is judged normally: the blast radius of an unbound seam is the
    // scope of the thing it controls.
    Config::set('loyalty.seams.qualifying_spend', null);

    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    tier($programme, name: 'Silver', rule: TierRule::ByPoints, minPoints: 100, rank: 1);
    tier($programme, name: 'Big spender', rule: TierRule::BySpend, minSpendMinor: 10000, rank: 2);

    Livewire::test(ViewMembership::class, ['record' => $membership->reference])
        ->callAction(TestAction::make('evaluateTiers'))
        ->assertHasNoActionErrors()
        ->assertNotified();

    // The points tier was judged; the spend tier was not, and nothing was
    // recorded against it either way.
    expect($membership->attainments()->count())->toBe(1)
        ->and($membership->attainments()->firstOrFail()->tier->name)->toBe('Silver');
});

it('shows what a member redeemed, and calls a promise a promise', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, name: 'Members’ badge', pointsCost: 100);
    redeem($membership, $prize);

    Livewire::test(RedemptionsRelationManager::class, [
        'ownerRecord' => $membership,
        'pageClass' => ViewMembership::class,
    ])
        ->assertSee('Members’ badge')
        // The host documented `pending, applied, expired, cancelled` and wrote
        // only `'pending'`, so its one live state and three dead ones looked
        // identical to anybody reading the column.
        ->assertSee('Promised, not yet confirmed')
        ->assertDontSee('pending');
});

it('finds a member by their subject reference and by nothing else', function (): void {
    $programme = programme();
    enrol($programme, 'person-1');
    enrol($programme, 'person-2');

    Livewire::test(ListMemberships::class)
        ->searchTable('person-2')
        ->assertCanSeeTableRecords(Membership::query()->where('subject_ref', 'person-2')->get())
        ->assertCanNotSeeTableRecords(Membership::query()->where('subject_ref', 'person-1')->get());
});
