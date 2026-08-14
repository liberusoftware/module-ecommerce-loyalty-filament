<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * The abilities no resource in this package publishes, forced closed by name.
 *
 * Naming them is the whole point. A missing policy is permissive; a policy that
 * exists but lacks the method asked about is *also* permissive, because
 * Filament's `get_authorization_response()` falls through to allow when the
 * method is absent. "We did not write a delete policy" is therefore not "delete
 * is off" — it is "delete is on and nobody decided".
 *
 * **`canCreate` and `canEdit` are in this list, and that is the design.** The
 * domain publishes eight actions and not one of them creates or edits a
 * programme, a tier or a reward, so a Filament form that wrote those rows would
 * be this panel inventing a write the domain does not publish — bypassing every
 * guard the domain has, on the tables whose currency, timezone, earn rate and
 * expiry window decide what every balance in the merchant is worth. Configuration
 * arrives by seeder or by whatever the host uses; the desk reads it.
 *
 * Deleting is worse. A ledger entry is append-only in the domain, enforced in
 * model hooks *and* asserted against the query builder, and a redemption is the
 * record that somebody's points went somewhere. A delete button here would
 * destroy the only account of an event that has already happened, on the tables
 * a liability figure is reconciled from.
 */
trait DeniesUnpublishedResourceAbilities
{
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDeleteAny(): bool
    {
        return false;
    }

    public static function canReorder(): bool
    {
        return false;
    }

    public static function canReplicate(Model $record): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return false;
    }

    public static function canRestoreAny(): bool
    {
        return false;
    }
}
