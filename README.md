# ecommerce-loyalty-filament

[![Tests](https://github.com/liberusoftware/module-ecommerce-loyalty-filament/actions/workflows/tests.yml/badge.svg)](https://github.com/liberusoftware/module-ecommerce-loyalty-filament/actions/workflows/tests.yml)

The loyalty desk: a Filament 5 panel over
[`liberusoftware/ecommerce-loyalty`](https://github.com/liberusoftware/module-ecommerce-loyalty).

Programmes and what each one owes, a member's standing replayed from the ledger,
a statement where every debit says which lots it drew from, the rewards a balance
can be spent on, the promises the merchant has made, and the memberships whose
ledger cannot be replayed at all.

## What it is not

**There is no balance column and no balance to edit.** A balance in this module
is a *replay over an ordered, append-only ledger* — points sit in lots, a lot has
an expiry date, and which lot a redemption consumed decides what is still there
to expire next month. There is no stored figure in the schema, so there is no
column on any list here, and nothing anywhere in this panel offers to change one.
A membership whose ledger cannot be replayed shows **the entries that made the
replay refuse**, and no number at all — not even zero, because a balance nobody
could compute rendered as zero is a customer told their points are gone.

**Nothing is created or edited through a Filament form.** The domain publishes
eight actions and none of them writes a programme, a tier or a reward, so this
package publishes no create page and no edit page. Every write it does offer is a
named action calling a published domain action, which is what makes the domain's
transaction, its membership row lock and its append-only hooks run on the only
path there is.

**No tier discount and no points multiplier.** A tier confers *standing*, and the
benefit conferred because of standing is an offer — Promotions shipped in wave 12
owning offers, and the host binds Loyalty's `IsSubjectInTier` query to Promotions'
`ResolvesCustomerEligibility` contract. A multiplier is legitimately Loyalty's,
and the domain deliberately does not ship one, so no field here offers it.

## Screens

| Screen | What it is for |
| --- | --- |
| **Programmes** | The rate as two integers, the currency, the timezone days are counted in, the expiry window, the redemption floor and the daily earn cap |
| **Programme** | Its outstanding liability, with the memberships it could not read named on the face of the figure; its tiers and their qualification rules; its rewards. Runs expiry |
| **Members** | A directory. No balance column, because there is nothing stored to sort by |
| **Member** | The replayed balance or the reason there is not one, what expires next, the statement with every debit's lots, the redemptions, the tiers reached. Records goodwill movements and evaluates tiers |
| **Redemptions** | The promises made. Confirms one was handed over, or reverses it |
| **Needs reconciliation** | Every ledger in the merchant that will not replay, and the entries that made it refuse |

## Installing

The domain package is not on Packagist, so the host adds the repository entry
itself:

```json
"repositories": [
  { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-loyalty" },
  { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-loyalty-filament" }
]
```

```bash
composer require liberusoftware/ecommerce-loyalty-filament
```

Nothing boots on install. The module ships no `extra.laravel.providers`, and the
host's module manager registers the provider only when `ecommerce-loyalty-filament`
is named in `MODULES_ENABLED`.

## Attaching it

The desk is a plugin the host attaches per panel, so a shopper-facing panel
simply does not attach it:

```php
use Filament\Facades\Filament;
use Liberu\Ecommerce\Loyalty\Filament\LoyaltyPlugin;

$panel->plugin(
    LoyaltyPlugin::make()
        ->tenantUsing(fn (): string => (string) Filament::getTenant()?->getKey()),
);
```

`tenantUsing()` is optional; without it the panel's own Filament tenant is used.
There is no fallback to "no tenant": `where('tenant_id', null)` compiles to
`is null`, which lists exactly the orphan rows a scope exists to hide.

See [`docs/adoption.md`](docs/adoption.md) for the host's side, and
[`docs/panel.md`](docs/panel.md) for what each screen renders and why.

## Requirements

- PHP 8.5
- Laravel 13
- Filament `^5.4` — the true floor. `v5.3.0`'s `packages/support/composer.json`
  caps at `illuminate/contracts: ^11.28|^12.0`, and `v5.4.0` is the first to add
  `^13.0`. Read from each tag's own manifest rather than from an aggregator's
  minified index.

## Licence

MIT.

<!-- module-presentation-guide:begin -->
## Presentation architecture and project hosts

- Capability/source key: `planned:ecommerce:loyalty`.
- Actual Composer identity: `liberusoftware/ecommerce-loyalty-filament`.
- [Filament capability plan](https://github.com/liberusoftware/documentation/blob/main/projects/ecommerce/filament/loyalty.md) · [Filament standard](https://github.com/liberusoftware/documentation/blob/main/standards/FILAMENT.md) · [Module architecture](https://github.com/liberusoftware/documentation/blob/main/architecture/MODULES.md).

The application owns panel composition, routing, session integration and deployment. This module owns its focused presentation and delegates domain behavior to reviewed public owner contracts. Keep host App aliases, duplicate records and client-only authorization outside reusable package boundaries.

Documented consumer project families:

- [Ecommerce](https://github.com/liberusoftware/project-ecommerce-laravel-filament): Catalogs, checkout, orders and fulfillment.

Other web, mobile and desktop presentations are listed in the [project catalog](https://github.com/liberusoftware/documentation/blob/main/projects/REPOSITORIES.md). Those skeletons provide starting structures; links do not establish feature parity, compatible releases or completed device/API integrations. Independent presentation packages keep their own Composer, npm or pub metadata.
<!-- module-presentation-guide:end -->
