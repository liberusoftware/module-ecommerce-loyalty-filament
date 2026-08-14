# Runbook

What an operator does at this desk, and what to do when a screen says something
alarming.

---

## "A member says their points have gone"

1. Find them on **Members** by their subject reference. That reference comes from
   whichever module owns the person — this one holds no name, no email address
   and no order total, and never resolves the reference to a human.
2. Open the member. The **Points** figure is replayed from the ledger when the
   page loads; it is not a stored number and there is nothing stale about it.
3. Read the **statement**. Every debit says which lots it drew from. An `Expired`
   line means a lot's day ended, and it is stamped with the lot's own date rather
   than the date the expiry job happened to run.
4. If the points expired and should not have, the fix is a **goodwill movement**,
   not an edit. The ledger is append-only and a correction is a fact of its own.

## "The member's page says *Needs reconciliation*"

That membership's ledger cannot be replayed, so **no number about it is shown
anywhere in this panel** — not a balance, not a liability contribution, not what
expires next. Its expiry job skips it too.

The screen names the entries the replay could not attribute. Three things cause
it:

1. a debit whose consumption rows do not sum to its magnitude — this is the shape
   every one of the host's debits had, and it is what an import from the old
   system produces;
2. a debit drawing on a lot that had not been earned yet at that point in the
   sequence;
3. a lot drawn past its own size.

**Nothing here repairs it, and nothing should.** A repair would have to invent an
allocation. What to do:

- work out from the named entries what actually happened;
- if the ledger is missing consumption rows from an import, the import is the
  thing to fix, and it needs a data migration written against the domain package,
  not a button;
- if the member is owed points as a result, record a **goodwill movement** with a
  cause reference naming the incident. That entry will replay.

**Needs reconciliation** lists every affected membership in the merchant at once.
It should be empty. It is not a warning that decays — it stays until somebody
acts.

## "The liability figure looks wrong"

Open the programme. The figure is a replay over every membership, in the
programme's own timezone, priced at the programme's stored point value.

If it reads "*and N more that could not be read*", those memberships are **not in
the number**. They are named. Understating a liability is the direction nobody
notices, so the count is on the face of the figure rather than in a footnote —
resolve them on **Needs reconciliation** before quoting the total to anybody.

If the figure is smaller than expected and complete, check whether expiry has
run: it will not change the figure (a lapsed lot is already excluded because its
date has passed), but a programme with a short expiry window genuinely loses
points.

## "Run expiry" — when, and what it is safe to do

Safe to press at any time, and safe to press twice. The cause reference of an
expiry entry is the lot it retired, so a second run in the same day changes
nothing. A run that died halfway can simply be re-run.

It **does not change anybody's balance**. It makes the ledger say what the replay
already knew, which is what a statement, an audit and a reconciliation need.

The button is not a substitute for the scheduled job. Schedule `RunExpiry` per
programme; press the button when a merchant wants the ledger stamped now.

The report names any membership it skipped. Those are the reconciliation queue,
and the rest of the programme was expired normally.

## "A customer redeemed something and never got it"

**Redemptions**, filtered to *Promised, not yet confirmed*. `Promised` means the
points are gone and whatever the host bound to deliver the value has undertaken
to hand it over — it does not mean it landed.

- If it landed and nobody recorded it: **Confirm it was handed over**, with the
  reference it landed under. This moves nothing in the ledger.
- If it is not coming: **Reverse it**. The points go back into lots carrying the
  *original* lots' expiry dates — not fresh ones — the reward's remaining count is
  restored, and the per-subject cap is freed.

A redemption sitting at `Promised` forever is a question for whatever owns the
value, not a defect here.

## "Nobody can redeem the discount rewards"

Check whether the host has bound `DeliversRedeemedValue`. A reward whose kind
carries value refuses to redeem when nothing is bound, and **the points are not
debited** — that ordering is deliberate, because a debit followed by a failed
delivery is points taken for nothing. Badges and benefits on the same programme
are unaffected.

The rewards table on a programme marks which kinds need it.
`docs/adoption.md` §3 has the binding.

## "Evaluate tiers said it could not judge some of them"

The spend seam is unbound, or it was asked and did not answer. Those tiers are
reported **unevaluated**, and each member's existing standing in them is left
exactly as it was — neither confirmed nor ended. Points-qualified tiers on the
same programme were judged normally.

This is correct behaviour, not a failure to fix in a hurry: demoting everybody
who qualifies by spend because a binding is missing is the outcome the rule
exists to prevent. Bind `ResolvesQualifyingSpend` and evaluate again.

## "I need to change an earn rate / add a tier / add a reward"

Not from here. The domain publishes no action that writes a programme, a tier or
a reward, so this panel offers no form that would. A programme's currency,
exponent, earn rate, timezone, expiry window and redemption floor are the
constants every balance in the merchant is replayed against.

Change them where the host keeps its configuration — a seeder, a migration, a
console command — and remember that changing an earn rate does not restate
history: the entries already written keep the points they were written with.

## "Somebody asked to be forgotten"

Not from here either. `RedactSubject` lives in the domain package and Customer
Accounts owns the privacy request that answers it — open the case on the privacy
desk. A second erasure button here would produce erasures with no case behind
them.

For the record of what erasure does: the **subject** goes and the **arithmetic
stays**. A point balance is a liability sitting on a balance sheet, so the
entries survive with their amounts, dates and lot structure intact, and the
subject reference is replaced by an irreversible per-redaction token.

## Escalation

Anything that would need a row edited, a ledger entry deleted or a balance set is
not an operator action and there is no button for it. It is a data migration
written against `liberusoftware/ecommerce-loyalty`, reviewed, and run once.
