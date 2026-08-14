# Adopting the loyalty desk

What a host has to do, and what it must not expect this package to do for it.

## 1. Composer

Neither this package nor the domain package is on Packagist. **Composer honours
`repositories` only from the root manifest**, so the entry in this package's own
`composer.json` gets its CI resolving and does nothing at all for a consumer. The
host adds both:

```json
"repositories": [
  { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-loyalty" },
  { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-loyalty-filament" }
]
```

```bash
composer require liberusoftware/ecommerce-loyalty-filament
```

Installing boots nothing. Both packages ship an empty `extra.laravel.providers`,
and the host's `ModuleManagerServiceProvider` registers a module's provider only
when it is named in `MODULES_ENABLED`:

```dotenv
MODULES_ENABLED=ecommerce-loyalty,ecommerce-loyalty-filament
```

Enabling the surface without the domain gives you a panel over tables that do not
exist. Enable both.

## 2. Attaching the plugin

Per panel, by the host, in the panel provider:

```php
use Filament\Facades\Filament;
use Liberu\Ecommerce\Loyalty\Filament\LoyaltyPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->plugin(
            LoyaltyPlugin::make()
                ->tenantUsing(fn (): string => (string) Filament::getTenant()?->getKey()),
        );
}
```

**Attach it to the merchant panel and not to a shopper-facing one.** Everything
here is an operator surface: it lists other people's members, it awards points,
and it reverses redemptions. The shopper's side of this module — their own
balance, their own statement, the rewards they can afford — is the `-livewire`
package's.

`tenantUsing()` is optional. Without it the panel's own Filament tenant is used.
A host whose tenancy is not Filament's says so here rather than leaving three
resources and a page to guess separately.

**There is no "no tenant" mode and there will not be one.**
`where('tenant_id', null)` compiles to `is null`, which lists exactly the orphan
rows a scope exists to hide, and every table in the domain carries a NOT NULL
`tenant_id` so that no cross-merchant loyalty can be represented at all. The
panel raises rather than resolving an empty merchant id.

## 3. What the host still has to bind

Both of the domain's seams are optional and **unbound by default**, and this
package binds neither. Each has a defined, honest answer when nothing is bound,
and this panel renders that answer rather than hiding it.

| Seam | Unbound | What the desk shows |
| --- | --- | --- |
| `ResolvesQualifyingSpend` | A `BySpend` or `ByBoth` tier refuses to evaluate; its existing standing is left exactly as it is | "Evaluate tiers" reports the tiers it could not judge and why. Points-qualified tiers on the same programme are judged normally |
| `DeliversRedeemedValue` | A reward whose kind carries value refuses to redeem, **before** any debit | The rewards table marks which kinds need it |

Bind them in a host service provider, or name a class in `config/loyalty.php`:

```php
$this->app->bind(ResolvesQualifyingSpend::class, OrdersSpendResolver::class);
$this->app->bind(DeliversRedeemedValue::class, GiftCardIssuer::class);
```

Binding a default that answered zero spend would demote everybody who qualifies
by spend, silently, in a nightly job. Binding one that answered "delivered" would
take somebody's points and hand over nothing. That is why neither package ships
one.

**A deliverer runs inside the domain's transaction, under the membership row
lock.** Issue a promise; do not wait on a third party. It is handed the
redemption reference *before* the write, so it can be idempotent on it.

## 4. Tier discounts are a Promotions offer, and the binding is yours

Loyalty publishes `Queries\IsSubjectInTier(tenantId, subjectRef, tierReference)`.
Promotions publishes `ResolvesCustomerEligibility::isCustomerIn(string
$customerRef, string $groupRef): bool` — exactly that shape — so a tier reference
*is* a group reference:

```php
$this->app->bind(ResolvesCustomerEligibility::class, fn (): object => new class() implements ResolvesCustomerEligibility
{
    public function isCustomerIn(string $customerRef, string $groupRef): bool
    {
        return (new IsSubjectInTier())(Tenant::current(), $customerRef, $groupRef);
    }
});
```

**Neither module depends on the other, and this package ships no adapter.** The
binding is a host concern precisely because the fleet's fifth rule forbids the
dependency edge. There is no `discount_percentage` anywhere in Loyalty and this
panel renders none.

## 5. What is configured elsewhere

**Programmes, tiers and rewards are not created here.** The domain publishes
eight actions and none of them writes one, so this package publishes no create
page and no edit page. A programme's currency, exponent, earn rate, timezone,
expiry window and redemption floor are the constants every balance in the
merchant is replayed against; changing an earn rate on a live programme is a
decision with a migration behind it. Seed them, or ship them from whatever the
host already uses for configuration.

**Erasure is not offered here either.** `RedactSubject` exists in the domain and
is deliberately not a button on this panel: Customer Accounts owns the privacy
request that call answers, and its privacy desk is where a request is opened,
commissioned and recorded. A second erasure button here would produce erasures
with no case behind them.

## 6. Expiry

`RunExpiry` is a header action on a programme, and running it from the panel is
the same call a scheduled job makes. Schedule it too — the button is for a
merchant who wants the ledger to say today what the replay already knows, not a
substitute for the job.

Expiry changes **no** balance. A lapsed lot is already excluded from a replay
because its date has passed, not because an `Expired` entry exists. It is
idempotent, because the cause reference of an expiry is the lot it retired.
