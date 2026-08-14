<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes;

use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\Loyalty\Data\LiabilityView;
use Liberu\Ecommerce\Loyalty\Data\Money;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ListProgrammes;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\Pages\ViewProgramme;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\RewardsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\RelationManagers\TiersRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Programme;
use Liberu\Ecommerce\Loyalty\Queries\OutstandingLiability;
use UnitEnum;

/**
 * The programmes this merchant runs, and what each one is worth.
 *
 * **Read-only, and that is a decision rather than an omission.** The domain
 * publishes eight actions and none of them creates or edits a programme: its
 * currency, its exponent, its earn rate, its timezone, its expiry window and its
 * redemption floor are the constants every balance in the merchant is replayed
 * against, and a Filament form writing them straight to the row would be this
 * panel inventing a write the domain declined to publish. Changing an earn rate
 * on a live programme is a decision with a migration behind it, not a text box.
 *
 * **There is no multiplier field here or anywhere in this panel.** The domain
 * deliberately ships no `points_multiplier` — it is legitimately ours, unlike a
 * tier discount, but nothing in the wave exercises it and an unexercised earn
 * rule is a lying constraint. Offering the field on a screen would be this
 * package claiming a behaviour the domain does not have.
 *
 * **The rate is rendered as two integers**, "5 points per 100 GBP minor units",
 * because that is what it is. The host held `points_per_dollar decimal(10,2)`
 * and had no currency column on any of its six tables, so the currency lived in
 * a column *name* and a programme could not be run anywhere that does not use
 * dollars.
 *
 * The member count is a `withCount`, and it is deliberately a count of rows.
 * There is no balance column on this screen because there is no balance column
 * anywhere: a balance is a replay, and a sortable column would tell an operator
 * a stored figure exists.
 */
final class ProgrammeResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = Programme::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'loyalty programme';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationLabel = 'Programmes';

    protected static UnitEnum|string|null $navigationGroup = 'Loyalty';

    protected static ?int $navigationSort = 10;

    /**
     * @return Builder<Programme>
     *
     * The `withCount` is here rather than on the table because the view page
     * wants it too — and because it is the shape wave 15 shipped broken. A
     * relation that restated its tenant as `where('tenant_id', (string)
     * $this->tenant_id)` would count from a *fresh* instance whose `tenant_id`
     * is null, become `where('tenant_id', '')`, and report **zero** for every
     * programme. The domain's `RestatesTenant` applies the constraint only when
     * there is a tenant to apply and falls back to the foreign key otherwise;
     * `ProgrammeTest` asserts this count is not zero, because a count that is
     * always zero passes every test that only checks it renders.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('tenant_id', PanelTenant::current())
            ->withCount('memberships');
    }

    /** @return array<class-string> */
    public static function getRelations(): array
    {
        return [
            TiersRelationManager::class,
            RewardsRelationManager::class,
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Outstanding liability')
                ->description('Points nobody has spent yet, and what this merchant would owe if they all were. Nobody outside this module can compute it, because nobody else holds the ledger — and the report, its schedule and its delivery belong to financial reporting rather than here.')
                ->columns(2)
                ->schema([
                    TextEntry::make('liability')
                        ->label('Owed')
                        ->state(fn (Programme $record): string => Render::liability(self::liability($record)))
                        ->color(fn (Programme $record): string => self::liability($record)->isComplete() ? 'gray' : 'warning')
                        ->helperText('Memberships whose ledger could not be replayed are named rather than folded in at zero. A liability figure that quietly omitted the accounts it could not read is understated, which is the direction nobody notices on the number an auditor asks about.')
                        ->columnSpanFull(),
                    TextEntry::make('liability_as_of')
                        ->label('As at')
                        ->state(fn (Programme $record): string => self::liability($record)->asOf.' ('.$record->timezone.')')
                        ->helperText("The merchant's own day, which is the only day expiry means anything in."),
                    TextEntry::make('liability_complete')
                        ->label('Every membership readable')
                        ->badge()
                        ->state(fn (Programme $record): string => self::liability($record)->isComplete() ? 'Yes' : 'No')
                        ->color(fn (Programme $record): string => self::liability($record)->isComplete() ? 'success' : 'warning'),
                ]),

            Section::make('The programme')
                ->columns(3)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    TextEntry::make('reference')->label('Reference')->copyable(),
                    TextEntry::make('is_active')
                        ->label('Active')
                        ->badge()
                        ->state(fn (Programme $record): string => $record->is_active ? 'Active' : 'Closed')
                        ->color(fn (Programme $record): string => $record->is_active ? 'success' : 'gray'),
                    TextEntry::make('description')->label('Description')->placeholder(Render::NONE)->columnSpanFull(),
                    TextEntry::make('currency')
                        ->label('Currency')
                        ->helperText('A programme declares its currency and there is no default. Points themselves are integers and have no currency at all.'),
                    TextEntry::make('earn_rate')
                        ->label('Earn rate')
                        ->state(fn (Programme $record): string => self::earnRate($record))
                        ->helperText('Two integers, never a decimal rate. Part of a unit earns nothing rather than a fraction of a point somebody has to round.'),
                    TextEntry::make('point_value')
                        ->label('Point value')
                        ->state(fn (Programme $record): string => self::pointValue($record)),
                ]),

            Section::make('Time and limits')
                ->columns(4)
                ->schema([
                    TextEntry::make('timezone')
                        ->label('Days are counted in')
                        ->helperText('A lot expires at the end of a day here, not at an instant in UTC.'),
                    TextEntry::make('expiry_days')
                        ->label('Points last')
                        ->state(fn (Programme $record): string => $record->expiry_days === null ? 'Forever' : $record->expiry_days.' days')
                        ->helperText('A lot is live *on* its expiry date, so "365 days" gives the customer the whole of the 365th day.'),
                    TextEntry::make('min_redemption_points')
                        ->label('Redemption floor')
                        ->state(fn (Programme $record): string => Render::points($record->min_redemption_points))
                        ->helperText('Enforced by the domain on every redemption. The host declared this column and checked it nowhere.'),
                    TextEntry::make('daily_earn_cap')
                        ->label('Daily earn cap')
                        ->state(fn (Programme $record): string => $record->daily_earn_cap === null ? 'None' : Render::points($record->daily_earn_cap))
                        ->helperText("A volume limit on our own rows, counted in the programme's day. Nothing here scores a person as fraudulent."),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Programme')->searchable()->sortable(),
                TextColumn::make('reference')->label('Reference')->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('currency')
                    ->label('Currency')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('earn_rate')
                    ->label('Earns')
                    ->state(fn (Programme $record): string => self::earnRate($record)),
                TextColumn::make('point_value')
                    ->label('A point is worth')
                    ->state(fn (Programme $record): string => self::pointValue($record)),
                TextColumn::make('timezone')
                    ->label('Counts days in')
                    ->tooltip('A lot expires at the end of a day in this timezone. An expiry computed in UTC against a merchant in Auckland retires points a day early, twice a year by a different amount.'),
                TextColumn::make('expiry_days')
                    ->label('Points last')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'Forever' : $state.' days')
                    ->placeholder('Forever'),
                TextColumn::make('memberships_count')
                    ->label('Members')
                    ->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            // No filters. A programme list is short, and the only filter worth
            // having would be "active", which is already a column.
            ->filters([])
            ->defaultSort('name')
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListProgrammes::route('/'),
            'view' => ViewProgramme::route('/{record}'),
        ];
    }

    /**
     * The liability figure, computed once per render of a page that asks for it
     * more than once.
     *
     * ponytail: memoised per programme id, because the infolist reads it from
     * five closures and each read replays every membership in the programme.
     * The memo is dropped when the view page mounts and again after expiry runs,
     * so a figure is never carried across a request or across a write. If a
     * merchant ever has enough members for one pass to be too slow, this belongs
     * behind a figure the domain publishes on a schedule, not behind a cache
     * here.
     *
     * @var array<int, LiabilityView>
     */
    private static array $liability = [];

    public static function liability(Programme $record): LiabilityView
    {
        return self::$liability[(int) $record->id] ??= (new OutstandingLiability())($record);
    }

    public static function forgetLiability(): void
    {
        self::$liability = [];
    }

    /** "5 points per 1.00 GBP", from two integers and never from a decimal rate. */
    public static function earnRate(Programme $record): string
    {
        $rate = $record->earnRate();
        $per = new Money($rate->perMinor, $rate->currency, $rate->exponent);

        return $rate->points.' points per '.$per->decimal().' '.$rate->currency;
    }

    /** "1.00 GBP per 100 points", the other direction, which is what a liability is priced from. */
    public static function pointValue(Programme $record): string
    {
        $value = $record->pointValue();
        $amount = new Money($value->minor, $value->currency, $value->exponent);

        return $amount->decimal().' '.$value->currency.' per '.$value->perPoints.' points';
    }
}
