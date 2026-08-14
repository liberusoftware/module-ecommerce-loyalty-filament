# The panel

Every screen, what it renders, and why it renders it that way. Written for
somebody deciding whether a rendering decision here is a bug.

---

## 1. The rule the whole panel is built around

**A balance is a replay over an ordered, append-only ledger, and this panel never
pretends otherwise.**

Points sit in *lots*, a lot has an expiry date, and which lot a redemption
consumed decides what is still there to expire next month. There is no `balance`
column in the schema — not one that is stale, not one that is authoritative, not
one at all — so:

- **no list here has a balance column**, because a column would be sortable and a
  sortable balance is a promise that a number exists to sort by;
- **a balance appears on one screen**, a member's own page, computed when the page
  is opened, with the date it was computed as at;
- **a ledger that cannot be replayed shows no number**, and the reason instead.

The host's version of that column was three: `loyalty_points.balance`,
`.lifetime_earned` and `.lifetime_redeemed`, moved by `increment()` and
`decrement()` with the ledger row written afterwards, outside any transaction.
When the counters and the ledger disagreed, every reader read the counters and
nothing anywhere said which was right.

## 2. Programmes

Read-only. The rate is rendered as what it is — **two integers and a currency**,
"5 points per 1.00 GBP" — because the host held `points_per_dollar
decimal(10,2)`, had no currency column on any of its six tables, and put the
currency in a column *name*. A programme could not be run in two currencies, or in
one that is not dollars.

The member count is a `withCount`, and its test asserts it is **not zero**. That
is not paranoia: a relation restating its tenant as `where('tenant_id', (string)
$this->tenant_id)` builds from a fresh instance whose tenant is null, becomes
`where('tenant_id', '')`, and reports zero for everything. Wave 15 shipped that,
and a test that only checked the column rendered would have passed.

## 3. A programme: the liability, and the accounts it could not read

The outstanding liability is a replay over every membership in the programme, in
the merchant's own day. **The memberships it could not read are named on the face
of the figure**, not counted in a footnote and not folded in at zero. A liability
that quietly omitted four accounts is understated, and understatement is the
direction nobody notices on the number an auditor asks about.

### Run expiry

One button, and its modal says three true things that are easy to get wrong:

1. **It is idempotent.** The cause reference of an expiry entry is the lot it
   retired, so running it twice in a day — or resuming it after a crash halfway —
   produces the same ledger.
2. **It changes nobody's balance.** A lapsed lot is already excluded from a replay
   because its date has passed. Running expiry makes the ledger *say* what the
   replay already knew, which is what a statement, an audit and a reconciliation
   need.
3. **A membership it cannot replay is skipped and named, and the run continues.**

The third is §5.2, the fifth statement of the fleet's blast-radius rule: an
expiry that cannot say which lot it consumed does not run, and says so — **one
membership, not the run**. The host's `expirePoints()` instead clamped each
lapsing lot to `min($transaction->points, max(0, $this->balance))` under a
comment reading "no per-lot tracking — clamp to the running balance". The clamp
was right about the danger and honest about its ceiling. Taking a number off a
total is what it had to do, because no lot could say what was left in it.

## 4. Tiers

Every tier states the rule it is reached by, because the host's did not: its
`qualifiesForTier()` was `$points >= $this->min_points || $totalSpend >=
$this->min_spend` with both thresholds defaulting to `0`, so a freshly created
tier returned true for somebody with no points and no spend. Every tier qualified
everybody, and nothing called the method, so nobody found out.

`ByBoth` means both. A tier reachable by *either* is `ByPoints` with a spend
threshold of zero, said out loud by somebody who meant it — which is why a
points-qualified tier shows **no spend threshold at all** here rather than
"0.00 GBP". Rendering the zero would invite somebody to read the `||` back in.

**There is no discount column and there will not be one.** A tier confers
*standing*; the benefit conferred because of standing is an *offer*, and
Promotions shipped in wave 12 owning offers. `docs/adoption.md` §4 has the six
lines the host writes to join the two.

## 5. Rewards

A reward's kind decides one thing: whether redeeming it needs
`DeliversRedeemedValue` bound. A badge or a benefit is standing — ours — so it
redeems with nothing bound. Everything else is somebody else's money, and with
nothing bound the redemption is refused **before** the debit, because a debit
followed by a failed delivery is points taken for nothing.

`remaining` and `max_per_subject` render `Unlimited` when null, which is not
zero. The host's `stock_quantity` was checked several statements before it was
decremented, so two callers on the last unit both saw 1 and the stock went to -1
with two redemption rows; its `max_redemptions` was commented "Per customer" and
named otherwise, and counted with an unlocked `count()`.

## 6. A member

### The standing section

`SubjectBalance` answers one of two ways and this panel renders both faithfully:

| Domain says | Panel shows |
| --- | --- |
| `points: 500, reconcilable: true` | 500, its worth, what expires next and how much, and the totals ever earned and spent |
| `points: null, reconcilable: false` | **Needs reconciliation**, and the entries the replay could not attribute. No number, in any field |

The second row is the one that matters. `expiringNext` is `0` in that case
because there is nothing else an `int` could hold, and passing that through would
be the wave-13 rule broken in the easiest place to break it — so it renders as an
em dash, and so do the earned and spent totals.

### The statement

Fed from the domain's `SubjectStatement`, not from the entries relation, for one
reason: **every debit says which lots it drew from**. "300 points were spent" and
"300 points were spent out of the batch that was about to expire" are different
answers to a customer asking where their points went, and only the second is
checkable. Those allocations are *stored*, never recomputed on read: they are
derived from the entries plus the ordering rule, and a ledger that stored only the
entries would answer today's question with tomorrow's rule.

The note column is not searchable. It is free text a human typed, it is one of
the two columns an erasure clears, and a search term persists into the query
string.

### Record a goodwill movement

Writes one `Adjusted` entry through `AwardPoints`. Three things follow from going
through the domain rather than round it:

- the **cause reference is required**, and `(tenant, programme, cause, kind)` is
  unique, so recording the same reference twice writes once and a goodwill credit
  is auditable back to the ticket that justified it;
- the daily earn cap applies, and it is counted in the programme's own day;
- **a negative movement is a debit and records which lots it took from.** There is
  no such thing here as a number that comes off a total; a debit larger than the
  balance is refused and nothing is written.

The points field is `->numeric()` and is cast to `int` on arrival. `->integer()`
hands back a *float*, and Livewire swallows a `TypeError` inside a component
method whole — no write, no throw, no error state, and a bare 419 that reads as a
session problem.

### Evaluate tiers

Records the attainment as a **dated fact**: reaching a tier opens one, dropping
below ends one with a date, and nothing is ever erased. "When did I lose Gold?"
is a question a merchant is asked and a column cannot answer. The host's version
of that column was `customers.loyalty_tier_id`, added with a foreign key, named in
no `$fillable`, related to nothing and mentioned by no code anywhere in the
application.

A tier that qualifies on spend is reported **unevaluated, with the reason**, when
the spend seam is unbound — never as "not attained" — and its existing standing is
left exactly as it is. Demoting somebody because a binding is missing is the
failure the rule exists to prevent, and it would otherwise happen in a nightly job
where nobody would see it.

## 7. Redemptions

`Promised` is a **warning**, not a tick: the points are gone and something outside
this module still owes the value. The host documented `pending, applied, expired,
cancelled` and wrote only `'pending'`, so its one live state and its three dead
ones looked identical.

**Reversing credits the points back into lots carrying the original lots' expiry
dates** — one entry per lot, each stamped with that lot's own date. Refunding
points with a renewed expiry is a way of handing out value nobody granted, and it
is discovered a year later in a liability reconciliation. It also restores the
reward's remaining count and frees the per-subject cap, because the cap counts
redemptions that still stand.

Nothing on this screen says "try again" or "shortly". There is no 423 in this
module and nothing transient in it: every refusal is permanent, and a courtesy
retry prompt on a permanent refusal is a lie the panel tells on the domain's
behalf.

## 8. Needs reconciliation

The screen that earns the panel, and the place §5.2's "says so" lands. Without it
the rule degrades into a job that quietly skips people forever.

Three things make a replay refuse — a debit whose consumption rows do not sum to
its magnitude; a debit drawing on a lot that had not been earned yet at that point
in the sequence; a lot drawn past its own size. The domain names the **entries**
rather than classifying them, and so does this table: the entry reference is the
thing an operator can look up, and inventing a category here would be this panel
having a second opinion about a replay it did not run.

**There is no balance on this page and no button that repairs anything.** A repair
would have to invent an allocation, which is exactly the guess the module refuses
to make. Reconciliation is a person reading the entries and a correcting entry
being written — which is what the goodwill action on a member's page is for.

## 9. Authorization

Every unpublished ability is forced closed **by name**, per resource and per
relation manager, and asserted by asking it. A missing policy is permissive; a
policy that exists but lacks the method asked about is *also* permissive, because
Filament falls through to allow. "We did not write a delete policy" is not
"delete is off" — it is "delete is on and nobody decided".

`canAssociate()` and `canDissociate()` are live on a `hasMany` and default open,
and here that is not theoretical: dissociating a lot consumption from its debit
*is* detection (1) of an unreplayable ledger, so the button would break a member's
balance permanently, and there is no stored balance to restore it from.

`canCreate` and `canEdit` are closed everywhere, because the domain publishes no
action that creates or edits a programme, a tier or a reward, and because a ledger
entry and a redemption are records of something that already happened.
