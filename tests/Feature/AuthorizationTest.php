<?php

declare(strict_types=1);

use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\AttainmentsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\RedemptionsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\StatementRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\RewardsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\TiersRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\RedemptionResource;
use Liberu\Ecommerce\Loyalty\Models\Membership;

/**
 * The ability matrix, asserted by name.
 *
 * A missing policy is permissive, and a policy that exists but lacks the method
 * asked about is *also* permissive, because Filament's
 * `get_authorization_response()` falls through to allow. So the only way to know
 * an ability is closed is to ask it and be told no; these are the "and be told
 * no" half.
 */
// Nested rows deliberately: `[ClassA::class, ClassB::class]` is PHP's callable
// array syntax, and Pest calls it instead of iterating it.
$resources = [
    [ProgrammeResource::class],
    [MembershipResource::class],
    [RedemptionResource::class],
];

$managers = [
    [TiersRelationManager::class],
    [RewardsRelationManager::class],
    [StatementRelationManager::class],
    [RedemptionsRelationManager::class],
    [AttainmentsRelationManager::class],
];

it('closes every destructive resource ability by name', function (string $resource): void {
    $record = new Membership();

    expect($resource::canDelete($record))->toBeFalse()
        ->and($resource::canDeleteAny())->toBeFalse()
        ->and($resource::canForceDelete($record))->toBeFalse()
        ->and($resource::canForceDeleteAny())->toBeFalse()
        ->and($resource::canReorder())->toBeFalse()
        ->and($resource::canReplicate($record))->toBeFalse()
        ->and($resource::canRestore($record))->toBeFalse()
        ->and($resource::canRestoreAny())->toBeFalse();
})->with($resources);

it('publishes no create and no edit anywhere, because the domain publishes no action that does either', function (string $resource): void {
    $record = new Membership();

    // A programme, a tier and a reward are configuration the domain declined to
    // publish a write for; a ledger entry and a redemption are records of
    // something that already happened. Writing either from a form would bypass
    // every guard the domain has, on the tables a liability is reconciled from.
    expect($resource::canCreate())->toBeFalse()
        ->and($resource::canEdit($record))->toBeFalse();
})->with($resources);

it('closes every relation-manager ability by name, including associate and dissociate', function (string $manager): void {
    /** @var object $instance */
    $instance = new $manager();
    $record = new Membership();

    // `canAssociate` and `canDissociate` are live on a `hasMany` and default
    // open. Dissociating a lot consumption from its debit is detection (1) of
    // an unreplayable ledger — a debit whose consumption rows no longer sum to
    // its magnitude — so that button would break a balance permanently, and
    // there is no stored balance to restore it from.
    expect($instance->canAssociate())->toBeFalse()
        ->and($instance->canDissociate($record))->toBeFalse()
        ->and($instance->canDissociateAny())->toBeFalse()
        ->and($instance->canAttach())->toBeFalse()
        ->and($instance->canDetach($record))->toBeFalse()
        ->and($instance->canDetachAny())->toBeFalse()
        ->and($instance->canCreate())->toBeFalse()
        ->and($instance->canEdit($record))->toBeFalse()
        ->and($instance->canDelete($record))->toBeFalse()
        ->and($instance->canDeleteAny())->toBeFalse()
        ->and($instance->canForceDelete($record))->toBeFalse()
        ->and($instance->canForceDeleteAny())->toBeFalse()
        ->and($instance->canReorder())->toBeFalse()
        ->and($instance->canReplicate($record))->toBeFalse()
        ->and($instance->canRestore($record))->toBeFalse()
        ->and($instance->canRestoreAny())->toBeFalse()
        ->and($instance->canView($record))->toBeFalse()
        // The one ability published, stated rather than inherited: inheriting
        // it would rest the table's visibility on a policy method nobody wrote.
        ->and($instance->canViewAny())->toBeTrue();
})->with($managers);

it('names no method after a Filament ability outside the two concerns that close them', function (string $class): void {
    // A subclass method wins over a trait's, so a method named for an ability
    // would silently reopen it.
    $abilities = array_merge(
        get_class_methods(DeniesUnpublishedResourceAbilities::class),
        get_class_methods(DeniesUnpublishedRelationAbilities::class),
    );

    // A trait's methods report the *using* class as their declaring class, so
    // the file is what separates "this class wrote it" from "the trait that
    // closes it did".
    $reflection = new ReflectionClass($class);
    $file = $reflection->getFileName();

    $declared = array_map(
        fn (ReflectionMethod $method): string => $method->getName(),
        array_filter(
            $reflection->getMethods(),
            fn (ReflectionMethod $method): bool => $method->getFileName() === $file,
        ),
    );

    expect(array_intersect($declared, $abilities))->toBe([]);
})->with(array_merge($resources, $managers));
