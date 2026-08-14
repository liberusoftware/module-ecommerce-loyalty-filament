<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Tests\Fakes;

use Liberu\Ecommerce\Loyalty\Contracts\DeliversRedeemedValue;
use Liberu\Ecommerce\Loyalty\Data\DeliveryReceipt;
use Liberu\Ecommerce\Loyalty\Data\RedemptionPromise;

/**
 * A deliverer that issues a promise and waits on nothing, which is what the
 * contract asks for: it runs inside the domain's transaction under the
 * membership row lock, so a real one that blocked on a third party would be
 * holding a row lock across a network call.
 *
 * It is idempotent on the redemption reference, which is the reference the
 * domain mints *before* calling it precisely so a retry replays rather than
 * delivering twice.
 */
final class FakeDeliverer implements DeliversRedeemedValue
{
    public function deliver(RedemptionPromise $promise): DeliveryReceipt
    {
        return new DeliveryReceipt('delivery-for-'.$promise->reference);
    }
}
