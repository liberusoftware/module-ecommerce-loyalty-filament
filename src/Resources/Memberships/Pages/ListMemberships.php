<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages;

use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;

/**
 * No header actions. Enrolment is not a desk decision — a membership appears
 * when something outside this module puts a point in the ledger, and
 * `EnrolSubject` is idempotent so the earn path creates one without anybody
 * pressing anything.
 */
final class ListMemberships extends ListRecords
{
    protected static string $resource = MembershipResource::class;
}
