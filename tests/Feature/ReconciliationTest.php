<?php

declare(strict_types=1);

use Liberu\Ecommerce\Loyalty\Filament\Pages\Reconciliation;
use Liberu\Ecommerce\Loyalty\Filament\Tests\TestTenant;
use Livewire\Livewire;

it('is empty when every ledger in the merchant replays', function (): void {
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 500, 'order-1');
    $prize = reward($programme, pointsCost: 100);
    redeem($membership, $prize);

    $records = Livewire::test(Reconciliation::class)
        ->assertOk()
        ->assertSee('Every ledger in this merchant replays')
        ->instance()
        ->getTable()
        ->getRecords();

    // Asserted on the records rather than with `assertCountTableRecords()`: on
    // a custom-data table that helper falls through to the Eloquent query, not
    // to the `records()` source, so it counts rows nobody is looking at.
    expect($records)->toHaveCount(0);
});

it('lists a ledger that cannot be replayed, naming the entries that made it refuse', function (): void {
    $programme = programme(name: 'Rewards');
    $membership = enrol($programme, 'person-2');
    award($membership, 300, 'order-2');
    $broken = breakLedger($membership, 200);

    Livewire::test(Reconciliation::class)
        ->assertOk()
        ->assertSee('Rewards')
        ->assertSee('person-2')
        ->assertSee($membership->reference)
        // The reason, in the domain's own terms. Three things make a replay
        // refuse and the domain names the entries rather than classifying them;
        // inventing a category here would be a second opinion about a replay
        // this panel did not run.
        ->assertSee('could not be attributed to a lot')
        ->assertSee($broken->reference);
});

it('shows no balance for a ledger that cannot be replayed, and no zero either', function (): void {
    $programme = programme();
    $membership = enrol($programme, 'person-2');
    award($membership, 300, 'order-2');
    breakLedger($membership, 200);

    $records = Livewire::test(Reconciliation::class)->instance()->getTable()->getRecords();

    expect($records)->toHaveCount(1);

    foreach ($records as $record) {
        // There is nothing on this row that could be read as a number of
        // points. A balance nobody could compute, rendered as zero, is a
        // customer told their points are gone.
        // Filament adds a key of its own, whose name is a detail of the
        // version; the assertion is about what this package put there.
        $keys = array_keys($record);

        // One argument per `toContain`: it is variadic, and a multi-argument
        // call is a different assertion from the one it reads as.
        expect($keys)->toContain('programme')
            ->and($keys)->toContain('subject_ref')
            ->and($keys)->toContain('membership')
            ->and($keys)->toContain('reason')
            ->and($keys)->not->toContain('points')
            ->and($keys)->not->toContain('balance')
            ->and($keys)->not->toContain('value');
    }
});

it('leaves a replayable membership off the queue', function (): void {
    $programme = programme();

    $whole = enrol($programme, 'person-1');
    award($whole, 500, 'order-1');

    $broken = enrol($programme, 'person-2');
    award($broken, 300, 'order-2');
    breakLedger($broken);

    $references = array_column(
        Livewire::test(Reconciliation::class)->instance()->getTable()->getRecords()->all(),
        'membership',
    );

    expect($references)->toBe([$broken->reference]);
});

it('shows another merchant’s broken ledger to nobody', function (): void {
    // The second merchant holds a deliberately identical subject reference: two
    // merchants both knowing a person as `person-1` is the ordinary case, and a
    // proof with one merchant's rows proves nothing about a `where` that was
    // never written.
    $ours = programme(tenantId: TestTenant::PRIMARY, name: 'Ours');
    $theirs = programme(tenantId: TestTenant::OTHER, name: 'Theirs');

    $mine = enrol($ours, 'person-1');
    award($mine, 500, 'order-1');

    $yours = enrol($theirs, 'person-1');
    award($yours, 500, 'order-1');
    breakLedger($yours);

    Livewire::test(Reconciliation::class)
        ->assertOk()
        ->assertSee('Every ledger in this merchant replays')
        ->assertDontSee($yours->reference);

    TestTenant::use(TestTenant::OTHER);

    Livewire::test(Reconciliation::class)
        ->assertOk()
        ->assertSee($yours->reference)
        ->assertDontSee($mine->reference);
});

it('offers nothing that repairs a ledger', function (): void {
    // A "fix it" button would have to invent an allocation, which is exactly
    // the guess the module refuses to make. Reconciliation is a person reading
    // the entries and a correcting entry being written.
    $programme = programme();
    $membership = enrol($programme);
    award($membership, 300, 'order-1');
    breakLedger($membership);

    $table = Livewire::test(Reconciliation::class)->instance()->getTable();

    expect($table->getRecordActions())->toBe([])
        ->and($table->getHeaderActions())->toBe([])
        ->and($table->getToolbarActions())->toBe([])
        ->and($table->getFilters())->toBe([]);
});
