<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\Loyalty\Actions\RunExpiry;
use Liberu\Ecommerce\Loyalty\Data\ExpirySkip;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Programme;

/**
 * One programme, what it owes, and the one job an operator runs against it.
 *
 * **Expiry is a fold, not a job that mutates.** It appends `Expired` entries and
 * consumption rows and changes nothing that exists, and it is idempotent because
 * the cause reference of an expiry is the lot it retired — so pressing this
 * button twice in a day produces the same ledger, and so does pressing it after
 * a crash halfway. The modal says so, because a button that looks destructive
 * gets pressed once and then never again when it should have been.
 *
 * **It also does not change a single balance**, and the modal says that too.
 * `LedgerState::balance()` already excludes a lapsed lot because its date has
 * passed, not because an `Expired` entry exists. Running expiry makes the ledger
 * *say* what the replay already knew, which is what a statement, an audit and a
 * liability reconciliation need.
 *
 * **A membership whose ledger cannot be replayed is skipped and named, and the
 * run continues.** That is §5.2, the fifth statement of the blast-radius rule,
 * and the notification renders the memberships rather than a count — the host
 * instead clamped every lapsing lot to `min($transaction->points, max(0,
 * $this->balance))`, taking the number off a total precisely because no lot
 * could say what was left in it.
 */
final class ViewProgramme extends ViewRecord
{
    protected static string $resource = ProgrammeResource::class;

    public function mount(int|string $record): void
    {
        // The liability memo never survives a page load. A figure carried across
        // a request is a figure somebody reads after the thing it counted moved.
        ProgrammeResource::forgetLiability();

        parent::mount($record);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('runExpiry')
                ->label('Run expiry')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Retire the lots whose day has ended')
                ->modalDescription(
                    'Appends an expiry entry for every lapsed lot and changes nothing that already exists. It is idempotent — '
                    .'the cause of an expiry is the lot it retired — so running it twice in a day, or after a crash halfway, produces the same ledger. '
                    .'It does not change anybody\'s balance either: a lapsed lot is already excluded from a replay because its date has passed. '
                    .'A membership whose ledger cannot be replayed is skipped and named; the run continues for everybody else.'
                )
                ->action(function (Programme $record): void {
                    $report = App::make(RunExpiry::class)($record);

                    ProgrammeResource::forgetLiability();

                    $body = Render::points($report->pointsExpired).' points retired from '
                        .$report->lotsRetired.' lots across '.$report->membershipsChanged.' of '
                        .$report->membershipsRead.' memberships, as at '.$report->asOf.'.';

                    if (! $report->isComplete()) {
                        $body .= ' '.count($report->skipped).' membership(s) were skipped because their ledger cannot be replayed: '
                            .implode('; ', array_map(
                                fn (ExpirySkip $skip): string => $skip->membershipReference.' — '.Render::unreplayableBecause($skip->entries),
                                $report->skipped,
                            )).'. Nothing was written for them.';
                    }

                    Notification::make()
                        ->title($report->isComplete() ? 'Expiry ran' : 'Expiry ran, and skipped what it could not read')
                        ->body($body)
                        ->color($report->isComplete() ? 'success' : 'warning')
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
