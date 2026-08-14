<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Liberu\Ecommerce\Loyalty\Filament\Pages\Reconciliation;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\RedemptionResource;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;

/**
 * The loyalty desk, as the host attaches it.
 *
 * Everything in this package is an operator surface. The shopper's side of this
 * module — their own balance, their own statement, the rewards they can afford —
 * is the `-livewire` package's, and a host with a shopper-facing panel attaches
 * this plugin to the merchant one and not to that.
 *
 *     use Filament\Facades\Filament;
 *     use Liberu\Ecommerce\Loyalty\Filament\LoyaltyPlugin;
 *
 *     $panel->plugin(
 *         LoyaltyPlugin::make()
 *             ->tenantUsing(fn (): string => (string) Filament::getTenant()?->getKey()),
 *     );
 */
final class LoyaltyPlugin implements Plugin
{
    public static function make(): self
    {
        return new self();
    }

    public function getId(): string
    {
        return 'ecommerce-loyalty';
    }

    /**
     * How this panel names the merchant whose desk it is.
     *
     * Optional: without it the panel's own Filament tenant is used. A host whose
     * tenancy is not Filament's says so here rather than leaving three resources
     * and a page to guess separately.
     */
    public function tenantUsing(?Closure $resolver): self
    {
        PanelTenant::resolveUsing($resolver);

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            ProgrammeResource::class,
            MembershipResource::class,
            RedemptionResource::class,
        ]);

        $panel->pages([
            Reconciliation::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
