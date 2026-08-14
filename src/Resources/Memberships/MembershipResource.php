<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships;

use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\Loyalty\Data\BalanceView;
use Liberu\Ecommerce\Loyalty\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ListMemberships;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\Pages\ViewMembership;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\AttainmentsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\RedemptionsRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\RelationManagers\StatementRelationManager;
use Liberu\Ecommerce\Loyalty\Filament\Support\PanelTenant;
use Liberu\Ecommerce\Loyalty\Filament\Support\Render;
use Liberu\Ecommerce\Loyalty\Models\Membership;
use Liberu\Ecommerce\Loyalty\Models\Programme;
use Liberu\Ecommerce\Loyalty\Queries\SubjectBalance;
use UnitEnum;

/**
 * One person's standing in one programme.
 *
 * **There is no balance column on the list, and that is the module.** A balance
 * is a replay over an ordered, append-only ledger — there is no stored figure
 * anywhere in the schema to put in a column, and a column that looked like one
 * would be sortable, and a sortable balance is a promise that a number exists to
 * sort by. The list is a directory; a balance is on the record's own page,
 * replayed when you open it, with the date it was replayed as at.
 *
 * The host's version of that column was three: `loyalty_points.balance`,
 * `.lifetime_earned` and `.lifetime_redeemed`, moved by `increment()` and
 * `decrement()` with the ledger row written afterwards and outside any
 * transaction. When the counters and the ledger disagreed, every reader read the
 * counters, and nothing anywhere said which was right.
 *
 * **The subject reference is searchable and it is not a person.** It is one
 * opaque string this module never resolves — not a login id, not an email
 * address, not a name — and it is the only handle an operator arriving from
 * another module has. Nothing here stores a name, an email address or an order
 * total, so there is nothing else to search on and nothing sensitive to leak
 * into a query string.
 */
final class MembershipResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = Membership::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'subject_ref';

    protected static ?string $modelLabel = 'membership';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Members';

    protected static UnitEnum|string|null $navigationGroup = 'Loyalty';

    protected static ?int $navigationSort = 20;

    /** @return Builder<Membership> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    /** @return array<class-string> */
    public static function getRelations(): array
    {
        return [
            StatementRelationManager::class,
            RedemptionsRelationManager::class,
            AttainmentsRelationManager::class,
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Standing')
                ->description('Replayed from the ledger when this page was opened. There is no balance column in this module: which lot a redemption consumed decides what is still there to expire next month, so a balance is a replay over an ordered ledger rather than a sum over a set.')
                ->columns(3)
                ->schema([
                    TextEntry::make('replayed_points')
                        ->label('Points')
                        ->badge()
                        ->state(fn (Membership $record): string => Render::balance(self::balance($record)))
                        ->color(fn (Membership $record): string => self::balance($record)->reconcilable ? 'success' : 'danger')
                        ->columnSpanFull()
                        ->helperText('A ledger that cannot be replayed shows the entries that made it refuse and no number at all. Zero would be a customer told their points are gone.'),
                    TextEntry::make('replayed_value')
                        ->label('Worth')
                        ->state(fn (Membership $record): string => Render::money(self::balance($record)->value))
                        ->helperText("At this programme's stored point value. This is the merchant's liability for one person."),
                    TextEntry::make('next_expiry')
                        ->label('Next expires')
                        ->state(fn (Membership $record): string => self::balance($record)->nextExpiryDate ?? 'Nothing expires')
                        ->helperText('The end of that day in the programme\'s timezone, not an instant in UTC.'),
                    TextEntry::make('expiring_next')
                        ->label('Expiring then')
                        ->state(fn (Membership $record): string => self::expiringNext($record)),
                    TextEntry::make('earned_total')
                        ->label('Earned, ever')
                        ->state(fn (Membership $record): string => self::totals($record)[0]),
                    TextEntry::make('spent_total')
                        ->label('Spent and expired, ever')
                        ->state(fn (Membership $record): string => self::totals($record)[1]),
                ]),

            Section::make('The membership')
                ->columns(4)
                ->schema([
                    TextEntry::make('reference')->label('Membership')->copyable(),
                    TextEntry::make('subject_ref')
                        ->label('Subject')
                        ->copyable()
                        ->helperText('An opaque reference. This module never resolves it to a person, and holds no name, email address or order total.'),
                    TextEntry::make('programme.name')->label('Programme'),
                    TextEntry::make('joined_at')->label('Joined')->dateTime(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('subject_ref')
                    ->label('Subject')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('programme.name')->label('Programme')->sortable(),
                TextColumn::make('reference')->label('Membership')->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('joined_at')->label('Joined')->dateTime()->sortable(),
            ])
            ->filters([
                // The desk's own vocabulary and nothing a person supplied. A
                // filter's state persists into the query string exactly as a
                // search term does.
                SelectFilter::make('programme_id')
                    ->label('Programme')
                    ->options(fn (): array => Programme::query()
                        ->where('tenant_id', PanelTenant::current())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()),
            ])
            ->defaultSort('joined_at', 'desc')
            ->toolbarActions([]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListMemberships::route('/'),
            'view' => ViewMembership::route('/{record}'),
        ];
    }

    /**
     * The replayed balance for one membership.
     *
     * ponytail: memoised per membership id, because the standing section reads
     * it from seven closures and each read is a replay of the whole ledger. The
     * memo is dropped when the page mounts and after every write, so no figure
     * survives the thing it counted moving.
     *
     * @var array<int, BalanceView>
     */
    private static array $balances = [];

    public static function balance(Membership $record): BalanceView
    {
        return self::$balances[(int) $record->id] ??= (new SubjectBalance())(
            $record->programme()->firstOrFail(),
            (string) $record->subject_ref,
        );
    }

    public static function forgetBalance(): void
    {
        self::$balances = [];
    }

    /**
     * How much lapses on the next expiry date.
     *
     * Rendered as an em dash rather than `0` when the ledger cannot be replayed:
     * the domain reports `expiringNext: 0` there because there is nothing else an
     * int could say, and passing that through would be the wave-13 rule broken
     * in the one place it is easiest to break it.
     */
    private static function expiringNext(Membership $record): string
    {
        $balance = self::balance($record);

        if (! $balance->reconcilable || $balance->nextExpiryDate === null) {
            return Render::NONE;
        }

        return Render::points($balance->expiringNext);
    }

    /**
     * Earned and spent, ever — and both suppressed when the ledger cannot be
     * replayed, for the same reason the balance is.
     *
     * @return array{0: string, 1: string}
     */
    private static function totals(Membership $record): array
    {
        $balance = self::balance($record);

        if (! $balance->reconcilable) {
            return [Render::NONE, Render::NONE];
        }

        return [Render::points($balance->earnedTotal), Render::points($balance->spentTotal)];
    }
}
