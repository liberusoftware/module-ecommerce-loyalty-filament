<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages;

use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;

/**
 * No header actions. There is nothing to create: the domain publishes no action
 * that makes a programme, and a Filament create page would write the row that
 * every balance in the merchant is replayed against.
 */
final class ListProgrammes extends ListRecords
{
    protected static string $resource = ProgrammeResource::class;
}
