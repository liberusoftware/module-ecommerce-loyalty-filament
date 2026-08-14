<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Liberu\Ecommerce\Loyalty\Actions\EvaluateTiers;
use Liberu\Ecommerce\Loyalty\Actions\RunExpiry;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ListMemberships;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ViewMembership;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\AttainmentsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\RedemptionsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\StatementRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ListProgrammes;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ViewProgramme;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\RewardsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\TiersRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\Pages\ListRedemptions;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;
use Liberu\Ecommerce\Loyalty\Filament\Tests\TestTenant;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Liberu\Ecommerce\Loyalty\Models\Programme;
use Liberu\Ecommerce\Loyalty\Models\Redemption;
use Livewire\Livewire;

/**
 * Two merchants, holding deliberately identical references.
 *
 * §7.1: the same `subject_ref`, the same reward name, the same cause reference,
 * on both sides. A proof that only creates one merchant's rows proves nothing
 * about a `where` clause that was never written — and three waves running,
 * tenancy has leaked through **relations** rather than queries, because a
 * package whose every query states its tenant never exercises its own relations.
 * So every relation on every screen is exercised here, not only every list.
 *
 * The host had no tenancy at all: not one of its six tables carried a `team_id`
 * or a `store_id`, and `LoyaltyReward::redeem()` would spend one merchant's
 * points on another merchant's reward and record it.
 */
/** Two merchants' worth of identical-looking rows. */
function twoMerchants(): array
{
    $ours = programme(tenantId: TestTenant::PRIMARY, name: 'Ours');
    $theirs = programme(tenantId: TestTenant::OTHER, name: 'Theirs');

    $mine = enrol($ours, 'person-1');
    $yours = enrol($theirs, 'person-1');

    award($mine, 500, 'order-1');
    award($yours, 500, 'order-1');

    tier($ours, name: 'Gold', minPoints: 100, rank: 1);
    tier($theirs, name: 'Gold', minPoints: 100, rank: 1);

    $ourReward = reward($ours, name: 'Members’ badge', pointsCost: 100);
    $theirReward = reward($theirs, name: 'Members’ badge', pointsCost: 100);

    $ourRedemption = redeem($mine, $ourReward, 'ticket-1');
    $theirRedemption = redeem($yours, $theirReward, 'ticket-1');

    app(EvaluateTiers::class)($mine);
    app(EvaluateTiers::class)($yours);

    return [
        'ours' => $ours,
        'theirs' => $theirs,
        'mine' => $mine,
        'yours' => $yours,
        'ourReward' => $ourReward,
        'theirReward' => $theirReward,
        'ourRedemption' => $ourRedemption,
        'theirRedemption' => $theirRedemption,
    ];
}

it('lists only this merchant’s programmes, members and redemptions', function (): void {
    $rows = twoMerchants();

    Livewire::test(ListProgrammes::class)
        ->assertCanSeeTableRecords(Programme::query()->whereKey($rows['ours']->getKey())->get())
        ->assertCanNotSeeTableRecords(Programme::query()->whereKey($rows['theirs']->getKey())->get());

    Livewire::test(ListMemberships::class)
        ->assertCanSeeTableRecords(Membership::query()->whereKey($rows['mine']->getKey())->get())
        ->assertCanNotSeeTableRecords(Membership::query()->whereKey($rows['yours']->getKey())->get());

    Livewire::test(ListRedemptions::class)
        ->assertCanSeeTableRecords(Redemption::query()->whereKey($rows['ourRedemption']->getKey())->get())
        ->assertCanNotSeeTableRecords(Redemption::query()->whereKey($rows['theirRedemption']->getKey())->get());
});

it('counts only this merchant’s members, through the relation rather than through a query', function (): void {
    $rows = twoMerchants();

    enrol($rows['theirs'], 'person-2');
    enrol($rows['theirs'], 'person-3');

    $counted = ProgrammeResource::getEloquentQuery()->firstOrFail();

    // Not zero — the mirror-image defect §8.2 records — and not four.
    expect((int) $counted->id)->toBe((int) $rows['ours']->id)
        ->and($counted->memberships_count)->toBe(1);
});

it('shows only this merchant’s tiers and rewards through a programme’s own relations', function (): void {
    $rows = twoMerchants();

    $tiers = Livewire::test(TiersRelationManager::class, [
        'ownerRecord' => $rows['ours'],
        'pageClass' => ViewProgramme::class,
    ])->instance()->getTable()->getRecords();

    $rewards = Livewire::test(RewardsRelationManager::class, [
        'ownerRecord' => $rows['ours'],
        'pageClass' => ViewProgramme::class,
    ])->instance()->getTable()->getRecords();

    expect($tiers)->toHaveCount(1)
        ->and($rewards)->toHaveCount(1)
        ->and($rewards->first()->reference)->toBe($rows['ourReward']->reference);
});

it('shows only this member’s statement, redemptions and attainments', function (): void {
    $rows = twoMerchants();

    $statement = Livewire::test(StatementRelationManager::class, [
        'ownerRecord' => $rows['mine'],
        'pageClass' => ViewMembership::class,
    ])->instance()->getTable()->getRecords();

    $redemptions = Livewire::test(RedemptionsRelationManager::class, [
        'ownerRecord' => $rows['mine'],
        'pageClass' => ViewMembership::class,
    ])->instance()->getTable()->getRecords();

    $attainments = Livewire::test(AttainmentsRelationManager::class, [
        'ownerRecord' => $rows['mine'],
        'pageClass' => ViewMembership::class,
    ])->instance()->getTable()->getRecords();

    // An earn and a spend, and neither merchant's rows in the other's tables,
    // although both used the cause reference `order-1` and both called the
    // person `person-1`.
    expect($statement)->toHaveCount(2)
        ->and($redemptions)->toHaveCount(1)
        ->and($redemptions->first()->reference)->toBe($rows['ourRedemption']->reference)
        ->and($attainments)->toHaveCount(1);
});

it('answers another merchant’s reference exactly as it answers nobody’s', function (): void {
    $rows = twoMerchants();

    // Not a 403 and not a different message: the panel is not a directory of
    // the deployment, so "belongs to somebody else" and "does not exist" are
    // the same answer.
    $open = fn (string $reference): mixed => Livewire::test(ViewMembership::class, ['record' => $reference]);

    expect(fn (): mixed => $open($rows['yours']->reference))->toThrow(ModelNotFoundException::class)
        ->and(fn (): mixed => $open('lmb_nothingatall'))->toThrow(ModelNotFoundException::class);
});

it('refuses to resolve a panel with no merchant rather than matching orphan rows', function (): void {
    // `where('tenant_id', null)` compiles to `is null`, which lists exactly the
    // orphan rows a scope exists to hide. There is no fallback here and the
    // schema has no nullable tenant to fall back to.
    PanelTenant::resolveUsing(fn (): ?string => null);

    expect(fn (): string => PanelTenant::current())->toThrow(RuntimeException::class);

    PanelTenant::resolveUsing(fn (): string => '');

    expect(fn (): string => PanelTenant::current())->toThrow(RuntimeException::class);

    PanelTenant::resolveUsing(fn (): string => TestTenant::current());
});

it('runs expiry against one merchant only', function (): void {
    $rows = twoMerchants();

    $report = app(RunExpiry::class)($rows['ours']);

    expect($report->membershipsRead)->toBe(1);
});
