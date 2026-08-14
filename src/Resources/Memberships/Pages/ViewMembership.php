<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Liberu\Ecommerce\Loyalty\Actions\AwardPoints;
use Liberu\Ecommerce\Loyalty\Actions\EvaluateTiers;
use Liberu\Ecommerce\Loyalty\Data\AwardInput;
use Liberu\Ecommerce\Loyalty\Data\UnevaluatedTier;
use Liberu\Ecommerce\Loyalty\Enums\EntryKind;
use Liberu\Ecommerce\Loyalty\Exceptions\LoyaltyException;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Membership;

/**
 * One member's standing, their statement, and the two things a desk may do.
 *
 * Both writes go through published domain actions and neither touches a row
 * directly, which is what makes the domain's transaction, its membership row
 * lock and its append-only hooks run on the only path there is.
 *
 * **A goodwill movement is an `Adjusted` entry and it names its cause.** Every
 * entry in this ledger carries the reference of the thing outside this module
 * that caused it, and `(tenant, programme, cause, kind)` is unique — so the
 * operator types a reference, the same reference twice writes once, and a
 * goodwill credit is auditable back to the ticket that justified it. A negative
 * one is a debit and the domain makes it say which lots it took from, exactly
 * like a redemption: there is no such thing here as a number that comes off a
 * total.
 *
 * **The points field is cast to `int` before it reaches the action, deliberately.**
 * Livewire swallows a `TypeError` raised inside a component method whole — no
 * write, no throw, no error state, and a bare 419 — so a numeric input handing a
 * float to a typed `?int` parameter reads as a session problem rather than as
 * the signature mistake it is. `app.debug` is true in every test case here for
 * the same reason.
 */
final class ViewMembership extends ViewRecord
{
    protected static string $resource = MembershipResource::class;

    public function mount(int|string $record): void
    {
        MembershipResource::forgetBalance();

        parent::mount($record);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('award')
                ->label('Record a goodwill movement')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalHeading('Record a goodwill movement')
                ->modalDescription(
                    'Writes one adjustment entry to this member\'s ledger, through the domain action, so the daily earn cap applies and the reference is the idempotency key. '
                    .'A positive number opens a lot that expires on this programme\'s own schedule. A negative one is a debit, and the domain records which lots it took from — '
                    .'it will refuse rather than take a number off a total.'
                )
                ->schema([
                    TextInput::make('points')
                        ->label('Points')
                        ->required()
                        // `->numeric()` and an explicit cast on arrival, never
                        // `->integer()`: that helper hands back a float.
                        ->numeric()
                        ->step(1)
                        ->helperText('Negative to take points back. The domain refuses zero, and refuses a debit larger than the balance.'),
                    TextInput::make('cause_ref')
                        ->label('Reference for why')
                        ->required()
                        ->maxLength(128)
                        ->helperText('The ticket, the case, the complaint — whatever happened outside this module. Recording the same reference twice writes one entry, not two.'),
                    Textarea::make('description')
                        ->label('What to record on the entry')
                        ->maxLength(500),
                ])
                ->action(function (Membership $record, array $data): void {
                    $points = (int) $data['points'];

                    try {
                        $entry = App::make(AwardPoints::class)($record, new AwardInput(
                            causeRef: (string) $data['cause_ref'],
                            points: $points,
                            kind: EntryKind::Adjusted,
                            description: self::text($data['description'] ?? null),
                            actorRef: self::actor(),
                        ));
                    } catch (LoyaltyException $e) {
                        Notification::make()->title('Nothing was written')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    MembershipResource::forgetBalance();

                    Notification::make()
                        ->title('Recorded')
                        ->body(Render::signedPoints($entry->points).' points, entry '.$entry->reference
                            .($entry->expires_on === null ? ', which does not expire.' : ', expiring on '.$entry->expires_on.'.'))
                        ->success()
                        ->send();
                }),

            Action::make('evaluateTiers')
                ->label('Evaluate tiers')
                ->icon('heroicon-o-arrow-trending-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Judge this member against the programme\'s tiers')
                ->modalDescription(
                    'Records a dated attainment for the highest tier reached and ends one that is no longer held, both with a date. There is no current-tier column to overwrite. '
                    .'A tier that qualifies on spend cannot be judged unless the host has bound something to resolve spend; those tiers are reported unevaluated and their existing standing is left exactly as it is, '
                    .'because demoting somebody on the strength of a missing binding is the failure this rule exists to prevent.'
                )
                ->action(function (Membership $record): void {
                    try {
                        $evaluation = App::make(EvaluateTiers::class)($record);
                    } catch (LoyaltyException $e) {
                        Notification::make()->title('Nothing was judged')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    $body = 'Current tier: '.($evaluation->currentTierReference ?? 'none')
                        .'. Opened: '.(count($evaluation->opened) ?: 'none')
                        .'. Ended: '.(count($evaluation->ended) ?: 'none').'.';

                    if (! $evaluation->isComplete()) {
                        $body .= ' Not judged: '.implode('; ', array_map(
                            fn (UnevaluatedTier $tier): string => $tier->tierReference.' — '.$tier->reason,
                            $evaluation->unevaluated,
                        )).' Their existing standing is unchanged.';
                    }

                    Notification::make()
                        ->title($evaluation->isComplete() ? 'Tiers evaluated' : 'Some tiers could not be judged')
                        ->body($body)
                        ->color($evaluation->isComplete() ? 'success' : 'warning')
                        ->persistent()
                        ->send();
                }),
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Who pressed the button, when the panel knows.
     *
     * The `Auth` facade rather than the `auth()` helper: that helper lives in
     * `laravel/framework` rather than in `illuminate/support`, and a package that
     * declares the one and reaches for the other passes its own CI on the
     * testbench's framework and lies to its first real consumer.
     */
    private static function actor(): ?string
    {
        $id = Auth::id();

        return $id === null ? null : 'user:'.$id;
    }
}
