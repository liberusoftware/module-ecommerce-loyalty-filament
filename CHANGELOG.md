# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this package uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] — 2026-08-14

First release. A Filament 5 admin panel over `liberusoftware/ecommerce-loyalty`.

### Added

- `LoyaltyPlugin`, attached per panel by the host. Nothing registers globally,
  so a shopper-facing panel does not get an operator's screens by accident.
- **Programmes**: the earn rate as two integers and the point value as two more,
  the currency, the timezone days are counted in, the expiry window, the
  redemption floor and the daily earn cap. Read-only — the domain publishes no
  action that writes a programme.
- **Programme**: its outstanding liability, with the memberships it could not
  read named on the face of the figure rather than folded in at zero; its tiers
  and the rule each is reached by; its rewards, marked by whether redeeming one
  needs a delivery seam the host may not have bound. Runs expiry, which reports
  what it retired and which memberships it would not touch.
- **Members**: a directory with no balance column, because a balance is a replay
  and there is no stored figure to sort by.
- **Member**: the replayed balance *or* the entries that made the replay refuse;
  what expires next and how much; the statement, with the lots every debit drew
  from; the redemptions; the tiers reached, dated and with the evidence stamped.
  Records a goodwill movement through `AwardPoints` and evaluates tiers through
  `EvaluateTiers`.
- **Redemptions**: the promises the merchant has made. Confirms one was handed
  over through `MarkRedemptionFulfilled`, or reverses it through
  `ReverseRedemption` — which credits the points back into lots carrying the
  *original* lots' expiry dates.
- **Needs reconciliation**: every ledger in the merchant that will not replay,
  and the entries that made it refuse. No balance and no repair button.
- Every unpublished Filament ability forced closed by name, per resource and per
  relation manager, including `canAssociate` and `canDissociate`, which are live
  on a `hasMany` and default open.

### Notes

- **Filament floor `^5.4`**, which is the true floor rather than a choice:
  `v5.3.0`'s `packages/support/composer.json` caps at
  `illuminate/contracts: ^11.28|^12.0` and `v5.4.0` is the first to add `^13.0`,
  read from each tag's own manifest.
- No create page, no edit page and no delete anywhere. Every write is a published
  domain action, so the domain's transaction, its membership row lock and its
  append-only hooks run on the only path there is.
- No tier discount and no points multiplier. The first is an offer and belongs to
  Promotions; the second the domain deliberately does not ship.

[0.1.0]: https://github.com/liberusoftware/module-ecommerce-loyalty-filament/releases/tag/0.1.0
