<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\Loyalty\Actions\MarkRedemptionFulfilled;
use Liberu\Ecommerce\Loyalty\Actions\ReverseRedemption;
use Liberu\Ecommerce\Loyalty\Enums\RedemptionStatus;
use Liberu\Ecommerce\Loyalty\Exceptions\LoyaltyException;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\RedemptionResource;
use Liberu\Ecommerce\Loyalty\Models\Redemption;

/**
 * The two things a desk does to a promise: confirm it, or take it back.
 *
 * Neither is resubmittable and both say so. This module has no 423 and nothing
 * transient in it — every refusal here is permanent, so no message on this
 * screen says "try again" or "shortly". A courtesy retry prompt on a permanent
 * refusal is a lie the panel tells on the domain's behalf.
 *
 * **Reversal is idempotent and the modal says what it restores.** The cause of a
 * reversal is the redemption plus the lot it restores, so a second call finds the
 * entries already there and changes nothing. The points go back into lots
 * carrying the *original* lots' expiry dates, the reward's remaining count is
 * restored, and the per-subject cap is freed — because the cap counts redemptions
 * that still stand.
 */
final class ListRedemptions extends ListRecords
{
    protected static string $resource = RedemptionResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            Action::make('markFulfilled')
                ->label('Confirm it was handed over')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (Redemption $record): bool => $record->status === RedemptionStatus::Promised)
                ->modalHeading('Confirm what was promised was handed over')
                ->modalDescription('Records that the value landed, and the reference it landed under. It moves nothing in the ledger — the points went when the redemption was written, and they are not coming back because of this.')
                ->schema([
                    TextInput::make('delivery_ref')
                        ->label('Delivered as')
                        ->maxLength(128)
                        ->helperText('A reference into whatever handed the value over — a gift card, a discount code, a shipment. Leave it blank to keep whatever is already recorded.'),
                ])
                ->action(function (Redemption $record, array $data): void {
                    $ref = is_string($data['delivery_ref'] ?? null) && $data['delivery_ref'] !== ''
                        ? (string) $data['delivery_ref']
                        : null;

                    try {
                        App::make(MarkRedemptionFulfilled::class)($record, $ref);
                    } catch (LoyaltyException $e) {
                        Notification::make()->title('Not confirmed')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()->title('Confirmed')->body('Recorded as handed over.')->success()->send();
                }),

            Action::make('reverse')
                ->label('Reverse it')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (Redemption $record): bool => $record->status !== RedemptionStatus::Reversed)
                ->modalHeading('Give the points back')
                ->modalDescription(
                    'Appends one entry per lot the redemption drew from, each crediting the points back with **that lot\'s own expiry date** — not a fresh one, because refunding points with a renewed expiry hands out value nobody granted. '
                    .'It also restores the reward\'s remaining count and frees the per-subject cap. Nothing is edited: the ledger is append-only and a correction is a fact of its own.'
                )
                ->schema([
                    Textarea::make('reason')->label('Why')->maxLength(500),
                ])
                ->action(function (Redemption $record, array $data): void {
                    $reason = is_string($data['reason'] ?? null) && $data['reason'] !== '' ? (string) $data['reason'] : null;

                    try {
                        $reversed = App::make(ReverseRedemption::class)($record, null, $reason);
                    } catch (LoyaltyException $e) {
                        Notification::make()->title('Not reversed')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    MembershipResource::forgetBalance();

                    Notification::make()
                        ->title('Reversed')
                        ->body($reversed->points_spent.' points credited back into the lots they came out of, on those lots\' own expiry dates.')
                        ->success()
                        ->send();
                }),
        ]);
    }
}
