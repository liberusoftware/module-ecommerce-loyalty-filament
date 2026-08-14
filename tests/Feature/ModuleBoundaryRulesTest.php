<?php

declare(strict_types=1);

use Liberu\Ecommerce\Loyalty\Filament\LoyaltyPlugin;
use Liberu\Ecommerce\Loyalty\Filament\Pages\Reconciliation;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Memberships\MembershipResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Programmes\ProgrammeResource;
use Liberu\Ecommerce\Loyalty\Filament\Resources\Redemptions\RedemptionResource;

/**
 * The rules that are this package's rather than the fleet's.
 *
 * The shared boundary suite in `package-testbench` asserts the manifest, the
 * required files, the absence of `App\` and the panel plugins. These are the
 * ones specific to a surface over a module with no stored state.
 */
function sourceFiles(): array
{
    $root = dirname(__DIR__, 2).'/src';
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

/**
 * A source file with its comments removed.
 *
 * Every rule below is about what this package *does*, and a docblock naming the
 * thing it refuses to do is the most likely text in the repository to trip a
 * naive grep — this package's docblocks name `discount_percentage`,
 * `points_multiplier` and `ResolvesCustomerEligibility` precisely because it
 * ships none of them.
 */
function sourceCode(string $file): string
{
    $stripped = '';

    foreach (token_get_all((string) file_get_contents($file)) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $stripped .= is_array($token) ? $token[1] : $token;
    }

    return $stripped;
}

it('registers everything through the plugin and nothing from the service provider', function (): void {
    // Registering from a provider would put the loyalty desk into every panel
    // the application has, including a shopper-facing one — where a screen
    // listing other people's balances, or a button that awards points, is the
    // worst possible accident.
    $provider = file_get_contents(dirname(__DIR__, 2).'/src/LoyaltyFilamentServiceProvider.php');

    expect($provider)->not->toContain('Resource::class')
        ->and($provider)->not->toContain('->resources(')
        ->and($provider)->not->toContain('->pages(');

    $plugin = file_get_contents(dirname(__DIR__, 2).'/src/LoyaltyPlugin.php');

    expect($plugin)->toContain('ProgrammeResource::class')
        ->and($plugin)->toContain('MembershipResource::class')
        ->and($plugin)->toContain('RedemptionResource::class')
        ->and($plugin)->toContain('Reconciliation::class');
});

it('declares every class the manifest names for the panel', function (): void {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true, 512, JSON_THROW_ON_ERROR);

    foreach ($manifest['presentation']['filament'] as $plugins) {
        foreach ($plugins as $plugin) {
            expect(class_exists($plugin))->toBeTrue();
        }
    }

    expect($manifest['presentation']['filament']['admin'])->toBe([LoyaltyPlugin::class]);
});

it('writes nothing through Eloquent, because every write here is a published domain action', function (): void {
    // The panel may not invent a write the domain declined to publish. A form
    // that saved a programme would bypass the transaction, the membership row
    // lock and the append-only hooks all at once — on the tables a liability
    // figure is reconciled from.
    foreach (sourceFiles() as $file) {
        $source = sourceCode($file);

        expect($source)->not->toContain('->save()')
            ->and($source)->not->toContain('->update(')
            ->and($source)->not->toContain('->delete()')
            ->and($source)->not->toContain('->forceFill(')
            ->and($source)->not->toContain('->increment(')
            ->and($source)->not->toContain('->decrement(');
    }
});

it('offers no balance to edit and names no balance column', function (): void {
    // §5.1. A balance is a replay over the ledger. Nothing in this package may
    // offer to edit one, and there is no stored figure for a column to name.
    foreach (sourceFiles() as $file) {
        $source = sourceCode($file);

        expect($source)->not->toContain("make('balance')")
            ->and($source)->not->toContain("make('points_balance')")
            ->and($source)->not->toContain("make('lifetime_earned')")
            ->and($source)->not->toContain("make('lifetime_redeemed')");
    }
});

it('offers no points multiplier anywhere', function (): void {
    // §8.7. The domain deliberately ships none, because nothing in this wave
    // exercises it and an unexercised earn rule is a lying constraint.
    foreach (sourceFiles() as $file) {
        expect(strtolower(sourceCode($file)))->not->toContain('multiplier');
    }
});

it('renders no tier discount, because a tier confers standing and an offer is Promotions’', function (): void {
    foreach (sourceFiles() as $file) {
        $source = sourceCode($file);

        expect($source)->not->toContain('discount_percentage')
            ->and($source)->not->toContain('discount_value');
    }
});

it('reaches for no framework-foundation helper', function (): void {
    // `config()`, `app()`, `auth()` and `now()` live in `laravel/framework`,
    // not in `illuminate/support`. They pass CI because the testbench drags
    // the framework in, and they are a lying constraint for a real consumer.
    foreach (sourceFiles() as $file) {
        $source = sourceCode($file);

        expect($source)->not->toMatch('/(?<![\w>$])config\(/')
            ->and($source)->not->toMatch('/(?<![\w>$])app\(/')
            ->and($source)->not->toMatch('/(?<![\w>$])auth\(/')
            ->and($source)->not->toMatch('/(?<![\w>$])now\(/');
    }
});

it('never binds Promotions’ eligibility contract, because that binding is the host’s', function (): void {
    // §5.14. Loyalty publishes a query; Promotions publishes an interface; the
    // host joins them, precisely because R5 forbids the dependency edge.
    foreach (sourceFiles() as $file) {
        expect(sourceCode($file))->not->toContain('ResolvesCustomerEligibility');
    }

    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);

    expect(array_keys($composer['require']))->not->toContain('liberusoftware/ecommerce-promotions');
});

it('states its Filament floor as the true one', function (): void {
    // `v5.3.0`'s support package caps at `illuminate/contracts: ^11.28|^12.0`
    // and `v5.4.0` is the first to add `^13.0`, read from each tag's own
    // composer.json rather than from an aggregator's minified feed. `^5.4` is
    // the floor rather than a choice dressed up as one.
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($composer['require']['filament/filament'])->toBe('^5.4');
});

it('lists the sibling packages the manifest declares and no others', function (): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true, 512, JSON_THROW_ON_ERROR);

    $siblings = array_filter(
        $composer['require'],
        fn (string $constraint, string $package): bool => str_starts_with($package, 'liberusoftware/'),
        ARRAY_FILTER_USE_BOTH,
    );

    expect($siblings)->toBe($manifest['requires']['packages'])
        ->and($siblings)->toBe(['liberusoftware/ecommerce-loyalty' => '^0.1']);
});

it('carries no session identifier in any file', function (): void {
    foreach (array_merge(sourceFiles(), [dirname(__DIR__, 2).'/README.md', dirname(__DIR__, 2).'/CHANGELOG.md']) as $file) {
        $source = (string) file_get_contents($file);

        // Split so that this assertion is not itself the thing it forbids: a
        // repository-wide grep for the literals has to come back empty.
        expect($source)->not->toContain('claude'.'.ai')
            ->and($source)->not->toContain('Claude-'.'Session');
    }
});

it('registers three resources and one page, and no widget', function (): void {
    $plugin = (string) file_get_contents(dirname(__DIR__, 2).'/src/LoyaltyPlugin.php');

    expect($plugin)->not->toContain('->widgets(');

    expect(class_exists(ProgrammeResource::class))->toBeTrue()
        ->and(class_exists(MembershipResource::class))->toBeTrue()
        ->and(class_exists(RedemptionResource::class))->toBeTrue()
        ->and(class_exists(Reconciliation::class))->toBeTrue();
});
