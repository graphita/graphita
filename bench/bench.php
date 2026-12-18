<?php

/**
 * Graphita benchmark: cycle finding on an arbitrage-shaped currency graph.
 *
 * Models how a consumer (an exchange-arbitrage bot) uses graphita:
 *   cold:  build graph -> CycleFindingAlgorithm::calculate() -> serialize to cache
 *   warm:  unserialize from cache (about once a minute)
 *   hot:   every loop, rewrite every edge's weight/attributes, calculateTotalWeight(),
 *          filter results by a profit threshold, and (usually) take getLongestResult().
 *
 * Usage:
 *   php bench/bench.php                         run every scenario, each in its own process
 *   php bench/bench.php --scenario=internal-1k  run one scenario
 *   php bench/bench.php --iterations=200        measured hot-loop iterations (default 100)
 *   php bench/bench.php --save=bench/baseline.json     store timings and result fingerprints
 *   php bench/bench.php --compare=bench/baseline.json  compare timings, and fail if results differ
 *   php bench/bench.php --list                  list scenarios
 *
 * Not a PHPUnit test: numbers depend on the machine. Fingerprints do not, and must match
 * between versions unless a behaviour change is intended.
 */

require __DIR__ . '/../vendor/autoload.php';

use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;

const SENTINEL = -1 * PHP_INT_MAX;
const PRICE_ATTRIBUTES = ['price', 'purePrice', 'quantity', 'amount', 'fee', 'level'];

/**
 * Scenario parameters:
 *   coins       currencies besides the two hubs (TOMAN, USDT)
 *   usdtShare   share of coins that also have a COIN/USDT market
 *   otcShare    share of COIN/TOMAN markets that also get a parallel OTC BUY/SELL pair (maker bot)
 *   sources     how many currencies are cycle sources (= destinations); hubs come first
 *   sentinel    share of markets marked unhealthy (-PHP_INT_MAX weight) each iteration
 *   changeShare (optional, default 1.0) share of markets that get a new quote/health state each
 *               iteration; the rest keep the previous iteration's snapshot entry
 */
function scenarios(): array
{
    return [
        'internal-1k'          => ['coins' => 50, 'usdtShare' => 0.45, 'otcShare' => 0.0, 'sources' => 6, 'sentinel' => 0.0],
        'internal-1k-sentinel' => ['coins' => 50, 'usdtShare' => 0.45, 'otcShare' => 0.0, 'sources' => 6, 'sentinel' => 0.10],
        'maker-1k-sentinel'    => ['coins' => 50, 'usdtShare' => 0.25, 'otcShare' => 0.8, 'sources' => 6, 'sentinel' => 0.10],
        'internal-10k-sentinel' => ['coins' => 120, 'usdtShare' => 0.62, 'otcShare' => 0.0, 'sources' => 8, 'sentinel' => 0.10],
        'internal-1k-sentinel-30pct'  => ['coins' => 50, 'usdtShare' => 0.45, 'otcShare' => 0.0, 'sources' => 6, 'sentinel' => 0.10, 'changeShare' => 0.3],
        'internal-10k-sentinel-30pct' => ['coins' => 120, 'usdtShare' => 0.62, 'otcShare' => 0.0, 'sources' => 8, 'sentinel' => 0.10, 'changeShare' => 0.3],
    ];
}

// ---------------------------------------------------------------------------
// Deterministic randomness
// ---------------------------------------------------------------------------

function rnd(): float
{
    return mt_rand() / mt_getrandmax();
}

// ---------------------------------------------------------------------------
// Graph construction (mirrors the consumer's GraphService)
// ---------------------------------------------------------------------------

/**
 * @return array{graph: Graph, markets: array<int, array>, currencies: array<string>}
 */
function buildMarkets(array $s): array
{
    mt_srand(1234567, MT_RAND_MT19937);

    $currencies = ['TOMAN', 'USDT'];
    for ($i = 1; $i <= $s['coins']; $i++) {
        $currencies[] = sprintf('C%03d', $i);
    }

    // Value of each currency in TOMAN, used to derive consistent market prices.
    $value = ['TOMAN' => 1.0, 'USDT' => 60000.0];
    foreach ($currencies as $c) {
        if (!isset($value[$c])) {
            $value[$c] = 10 ** (1 + 7 * rnd());
        }
    }

    // A market is (base, quote, type). Order is deterministic.
    $markets = [['base' => 'USDT', 'quote' => 'TOMAN', 'type' => 'SPOT']];
    foreach ($currencies as $c) {
        if ($c === 'TOMAN' || $c === 'USDT') {
            continue;
        }
        $markets[] = ['base' => $c, 'quote' => 'TOMAN', 'type' => 'SPOT'];
        if (rnd() < $s['otcShare']) {
            $markets[] = ['base' => $c, 'quote' => 'TOMAN', 'type' => 'OTC'];
        }
        if (rnd() < $s['usdtShare']) {
            $markets[] = ['base' => $c, 'quote' => 'USDT', 'type' => 'SPOT'];
        }
    }
    foreach ($markets as &$m) {
        $m['mid'] = $value[$m['base']] / $value[$m['quote']];
        $m['symbol'] = $m['base'] . $m['quote'];
    }
    unset($m);

    return ['markets' => $markets, 'currencies' => $currencies];
}

/**
 * @return array{graph: Graph, edgeMarket: array<string, int>}
 */
function buildGraph(array $markets): array
{
    $graph = new Graph();
    $graph->setAttribute('exchange', 'WALLEX');
    $edgeMarket = [];

    foreach ($markets as $i => $m) {
        foreach ([$m['base'], $m['quote']] as $c) {
            $id = 'WALLEX-' . $c;
            if (!$graph->hasVertex($id)) {
                $graph->createVertex($id, ['currency' => $c]);
            } else {
                $graph->getVertex($id);
            }
        }
        $common = ['account' => 1, 'market_type' => $m['type'], 'symbol' => $m['symbol']];
        // BUY: spend quote, receive base.
        $buy = $graph->createDirectedEdge('WALLEX-' . $m['quote'], 'WALLEX-' . $m['base'], $common + ['side' => 'BUY']);
        // SELL: spend base, receive quote.
        $sell = $graph->createDirectedEdge('WALLEX-' . $m['base'], 'WALLEX-' . $m['quote'], $common + ['side' => 'SELL']);
        $edgeMarket[$buy->getId()] = $i;
        $edgeMarket[$sell->getId()] = $i;
    }

    return ['graph' => $graph, 'edgeMarket' => $edgeMarket];
}

function buildFinder(Graph $graph, array $currencies, int $sourceCount): CycleFindingAlgorithm
{
    $selected = array_map(fn ($c) => 'WALLEX-' . $c, array_slice($currencies, 0, $sourceCount));
    sort($selected);

    return (new CycleFindingAlgorithm($graph))
        ->setSources($selected)
        ->setDestinations($selected)
        ->setMinSteps(2)
        ->setMaxSteps(count($selected) * 2);
}

// ---------------------------------------------------------------------------
// One bot iteration (mirrors runBot() + updateGraph())
// ---------------------------------------------------------------------------

/**
 * Per-iteration market snapshot, generated outside the timed region.
 *
 * @return array<int, array|null> market index => quote data, or null when unhealthy
 */
function marketSnapshot(array $markets, float $sentinelShare, float $changeShare = 1.0, ?array $previous = null): array
{
    $snapshot = [];
    foreach ($markets as $i => $m) {
        // extra RNG draw only for partial-change scenarios, so existing scenarios keep their sequence
        if ($changeShare < 1.0 && $previous !== null && array_key_exists($i, $previous) && rnd() >= $changeShare) {
            $snapshot[$i] = $previous[$i];
            continue;
        }
        if (rnd() < $sentinelShare) {
            $snapshot[$i] = null;
            continue;
        }
        $mid = $m['mid'] * (1 + (rnd() - 0.5) * 0.004);
        $spread = 0.0005 + rnd() * 0.004;
        $snapshot[$i] = [
            'ask' => $mid * (1 + $spread),
            'bid' => $mid * (1 - $spread),
            'fee' => $m['type'] === 'OTC' ? 0.0 : 0.0025,
            'quantity' => 1 + rnd() * 100,
            'level' => mt_rand(0, 4),
        ];
    }

    return $snapshot;
}

function updateGraph(Graph $graph, array $edgeMarket, array $snapshot): void
{
    // Pass 1.
    foreach ($graph->getEdges() as $edge) {
        $edge->getAttribute('account');
    }

    // Pass 2.
    foreach ($graph->getEdges() as $edgeId => $edge) {
        $edge->getAttribute('account');
        $edge->getAttribute('market_type');
        $edge->getAttribute('symbol');
        $side = $edge->getAttribute('side');
        $q = $snapshot[$edgeMarket[$edgeId]];

        if ($q === null) {
            $edge->setWeight(SENTINEL);
            foreach (PRICE_ATTRIBUTES as $attr) {
                $edge->removeAttribute($attr);
            }
            continue;
        }

        $purePrice = $side === 'BUY' ? $q['ask'] : $q['bid'];
        $price = $side === 'BUY' ? $purePrice * (1 + $q['fee']) : $purePrice * (1 - $q['fee']);
        $weight = $side === 'BUY' ? -log10($price) : log10($price);

        $edge->setWeight($weight)
            ->setAttribute('price', $price)
            ->setAttribute('purePrice', $purePrice)
            ->setAttribute('quantity', $q['quantity'])
            ->setAttribute('amount', $q['quantity'] * $purePrice)
            ->setAttribute('fee', $q['fee'])
            ->setAttribute('level', $q['level']);
    }
}

function walkSignature(Walk $walk): string
{
    $parts = [];
    foreach ($walk->getEdges() as $edgeId) {
        $edge = $walk->getGraph()->getEdge($edgeId);
        $parts[] = $edge->getAttribute('symbol') . ':' . $edge->getAttribute('side') . ':'
            . $edge->getAttribute('market_type') . ':' . $edge->getAttribute('account');
    }

    return implode('|', $parts);
}

function walkKey(Walk $walk): string
{
    return implode('>', $walk->getVertices()) . '#' . implode(',', $walk->getEdges());
}

function f(float $x): string
{
    return sprintf('%.17g', $x);
}

// ---------------------------------------------------------------------------
// Measurement helpers
// ---------------------------------------------------------------------------

function ms(int $ns): float
{
    return $ns / 1e6;
}

function stats(array $samplesNs): array
{
    sort($samplesNs);
    $n = count($samplesNs);

    return [
        'median' => ms($samplesNs[intdiv($n, 2)]),
        'p95' => ms($samplesNs[min($n - 1, (int) floor($n * 0.95))]),
        'mean' => ms((int) (array_sum($samplesNs) / $n)),
        'min' => ms($samplesNs[0]),
    ];
}

/**
 * Time a cold phase several times on fresh inputs and keep the best (least noisy) run.
 */
function bestOf(int $times, callable $fn): array
{
    $best = PHP_INT_MAX;
    $result = null;
    for ($i = 0; $i < $times; $i++) {
        $t = hrtime(true);
        $result = $fn();
        $best = min($best, hrtime(true) - $t);
    }

    return [ms($best), $result];
}

// ---------------------------------------------------------------------------
// Scenario runner
// ---------------------------------------------------------------------------

function runScenario(string $name, array $s, int $iterations): array
{
    $out = ['scenario' => $name, 'params' => $s];
    $minProfit = 0.002;

    ['markets' => $markets, 'currencies' => $currencies] = buildMarkets($s);

    // --- Cold: build -------------------------------------------------------
    [$out['ms']['build'], $built] = bestOf(5, fn () => buildGraph($markets));
    ['graph' => $graph, 'edgeMarket' => $edgeMarket] = $built;

    // Initial weights, as a fresh graph would get on its first update.
    mt_srand(42, MT_RAND_MT19937);
    updateGraph($graph, $edgeMarket, marketSnapshot($markets, 0.0));

    // --- Cold: calculate ---------------------------------------------------
    $memBefore = memory_get_usage();
    [$out['ms']['calculate'], $finder] = bestOf(3, function () use ($graph, $currencies, $s) {
        return buildFinder($graph, $currencies, $s['sources'])->calculate();
    });
    $out['memory']['finder_bytes'] = memory_get_usage() - $memBefore;

    $out['shape'] = [
        'vertices' => $graph->countVertices(),
        'edges' => $graph->countEdges(),
        'results' => $finder->countResults(),
        'avg_edges_per_walk' => round(array_sum(array_map(fn (Walk $w) => $w->countEdges(), $finder->getResults())) / max(1, $finder->countResults()), 2),
    ];

    // Fingerprint of calculate() output, in calculate() order.
    $keys = array_map('walkKey', $finder->getResults());
    $out['fingerprint']['calculate_order'] = sha1(implode("\n", $keys));
    $initialWeights = [];
    foreach ($finder->getResults() as $w) {
        $initialWeights[walkKey($w)] = f($w->getTotalWeight());
    }
    ksort($initialWeights);
    $out['fingerprint']['initial_weights'] = sha1(json_encode($initialWeights));

    // --- Warm: serialize / unserialize ------------------------------------
    [$out['ms']['serialize'], $blob] = bestOf(5, fn () => serialize($finder));
    $out['memory']['serialized_bytes'] = strlen($blob);
    unset($finder, $graph, $built);
    gc_collect_cycles();

    $memBefore = memory_get_usage();
    $finder = unserialize($blob);
    $out['memory']['unserialized_bytes'] = memory_get_usage() - $memBefore;
    unset($finder);
    gc_collect_cycles();

    [$out['ms']['unserialize'], $finder] = bestOf(5, fn () => unserialize($blob));
    $graph = $finder->getGraph();

    // Shared-graph sanity check: walks must see the algorithm's graph after unserialize.
    $out['checks']['shared_graph_after_unserialize'] = $finder->getResults()[0]->getGraph() === $graph;

    // --- Hot: iterations ---------------------------------------------------
    mt_srand(7, MT_RAND_MT19937);
    $warmup = 5;
    $phases = ['update' => [], 'calculateTotalWeight' => [], 'filter' => [], 'longest' => [], 'iteration' => []];
    $profitableIterations = 0;
    $profitableWalks = 0;
    $longestTrace = [];

    $changeShare = (float) ($s['changeShare'] ?? 1.0);
    $snapshot = null;
    for ($it = 0; $it < $warmup + $iterations; $it++) {
        $snapshot = marketSnapshot($markets, $s['sentinel'], $changeShare, $snapshot);

        $t0 = hrtime(true);
        $graph->countVertices();
        $graph->countEdges();
        $finder->countResults();
        updateGraph($graph, $edgeMarket, $snapshot);
        $t1 = hrtime(true);
        $finder->calculateTotalWeight();
        $t2 = hrtime(true);
        $profitable = array_filter($finder->getResults(), fn (Walk $w) => pow(10, $w->getTotalWeight()) > 1 + $minProfit);
        $t3 = hrtime(true);
        $best = $finder->getLongestResult();
        $sig = walkSignature($best);
        pow(10, $best->getTotalWeight());
        $t4 = hrtime(true);

        if ($it < $warmup) {
            continue;
        }
        $phases['update'][] = $t1 - $t0;
        $phases['calculateTotalWeight'][] = $t2 - $t1;
        $phases['filter'][] = $t3 - $t2;
        $phases['longest'][] = $t4 - $t3;
        $phases['iteration'][] = $t4 - $t0;

        if ($profitable) {
            $profitableIterations++;
            $profitableWalks += count($profitable);
        }
        $longestTrace[] = walkKey($best) . '=' . f($best->getTotalWeight()) . '=' . $sig;
    }

    foreach ($phases as $phase => $samples) {
        $out['hot'][$phase] = stats($samples);
    }
    $out['hot']['profitable_iterations'] = $profitableIterations;
    $out['hot']['profitable_walks'] = $profitableWalks;

    // Fingerprints of hot-loop output. 'longest' must never change. 'results_order'
    // records today's post-calculateTotalWeight() order of getResults() (sorted
    // ascending); it is informational and changes if that sort becomes lazy.
    $out['fingerprint']['longest_per_iteration'] = sha1(implode("\n", $longestTrace));
    $out['fingerprint']['results_order_after_iterations'] = sha1(implode("\n", array_map('walkKey', $finder->getResults())));
    $finalWeights = [];
    foreach ($finder->getResults() as $w) {
        $finalWeights[walkKey($w)] = f($w->getTotalWeight());
    }
    ksort($finalWeights);
    $out['fingerprint']['final_weights'] = sha1(json_encode($finalWeights));

    // --- Diagnostic split of calculateTotalWeight(): recompute vs sort -------
    // Uses only public API; equals what calculateTotalWeight() does in v2.1.2.
    mt_srand(99, MT_RAND_MT19937);
    $recompute = [];
    $sort = [];
    $snapshot = null;
    for ($it = 0; $it < $iterations; $it++) {
        $snapshot = marketSnapshot($markets, $s['sentinel'], $changeShare, $snapshot);
        updateGraph($graph, $edgeMarket, $snapshot);
        $t0 = hrtime(true);
        foreach ($finder->getResults() as $w) {
            $w->calculateTotalWeight();
        }
        $t1 = hrtime(true);
        $finder->sortResults();
        $t2 = hrtime(true);
        $recompute[] = $t1 - $t0;
        $sort[] = $t2 - $t1;
    }
    $out['diag']['recompute_weights'] = stats($recompute);
    $out['diag']['sortResults'] = stats($sort);

    // --- Hot, opt-in API variant (v2.2.0+): lazy sort + threshold accessor ----
    if (method_exists($finder, 'getResultsWithTotalWeightAbove')) {
        mt_srand(7, MT_RAND_MT19937);
        $optPhases = ['update' => [], 'calculateTotalWeight' => [], 'filter' => [], 'longest' => [], 'iteration' => []];
        $threshold = log10(1 + $minProfit);
        $snapshot = null;
        for ($it = 0; $it < $warmup + $iterations; $it++) {
            $snapshot = marketSnapshot($markets, $s['sentinel'], $changeShare, $snapshot);

            $t0 = hrtime(true);
            updateGraph($graph, $edgeMarket, $snapshot);
            $t1 = hrtime(true);
            $finder->calculateTotalWeight();
            $t2 = hrtime(true);
            $profitable = $finder->getResultsWithTotalWeightAbove($threshold);
            $t3 = hrtime(true);
            $best = $finder->getLongestResult();
            $sig = walkSignature($best);
            $t4 = hrtime(true);

            if ($it < $warmup) {
                continue;
            }
            $optPhases['update'][] = $t1 - $t0;
            $optPhases['calculateTotalWeight'][] = $t2 - $t1;
            $optPhases['filter'][] = $t3 - $t2;
            $optPhases['longest'][] = $t4 - $t3;
            $optPhases['iteration'][] = $t4 - $t0;
        }
        foreach ($optPhases as $phase => $samples) {
            $out['hot_optin'][$phase] = stats($samples);
        }
    }

    $out['memory']['peak_bytes'] = memory_get_peak_usage();

    return $out;
}

// ---------------------------------------------------------------------------
// Reporting
// ---------------------------------------------------------------------------

function kb(int $bytes): string
{
    return number_format($bytes / 1024, 1) . ' KB';
}

function fmt(float $ms): string
{
    return $ms >= 100 ? number_format($ms, 0) : number_format($ms, 3);
}

function delta(?float $before, float $after): string
{
    if ($before === null || $before <= 0) {
        return '';
    }
    $ratio = $before / $after;

    return sprintf('  (was %s, %sx)', fmt($before), $ratio >= 10 ? number_format($ratio, 0) : number_format($ratio, 2));
}

function report(array $r, ?array $base): void
{
    $b = fn (string ...$path) => array_reduce($path, fn ($c, $k) => is_array($c) && isset($c[$k]) ? $c[$k] : null, $base);

    printf("\n== %s ==\n", $r['scenario']);
    printf("shape: %d vertices, %d edges, %d cycles (avg %.2f edges), sentinel %d%%\n",
        $r['shape']['vertices'], $r['shape']['edges'], $r['shape']['results'],
        $r['shape']['avg_edges_per_walk'], $r['params']['sentinel'] * 100);

    echo "cold (best of N, ms)\n";
    foreach (['build', 'calculate', 'serialize', 'unserialize'] as $k) {
        printf("  %-22s %10s%s\n", $k, fmt($r['ms'][$k]), delta($b('ms', $k), $r['ms'][$k]));
    }

    echo "hot iteration (ms)        median        p95\n";
    foreach (['update', 'calculateTotalWeight', 'filter', 'longest', 'iteration'] as $k) {
        printf("  %-22s %10s %10s%s\n", $k, fmt($r['hot'][$k]['median']), fmt($r['hot'][$k]['p95']),
            delta($b('hot', $k, 'median'), $r['hot'][$k]['median']));
    }
    printf("  of which (diagnostic): recompute %s, sortResults %s\n",
        fmt($r['diag']['recompute_weights']['median']), fmt($r['diag']['sortResults']['median']));
    printf("  profitable iterations: %d\n", $r['hot']['profitable_iterations']);

    if (isset($r['hot_optin'])) {
        echo "hot_optin iteration (ms)  median        p95   [lazy sort + getResultsWithTotalWeightAbove]\n";
        foreach (['update', 'calculateTotalWeight', 'filter', 'longest', 'iteration'] as $k) {
            printf("  %-22s %10s %10s%s\n", $k, fmt($r['hot_optin'][$k]['median']), fmt($r['hot_optin'][$k]['p95']),
                delta($b('hot', $k, 'median'), $r['hot_optin'][$k]['median']));
        }
    }

    echo "memory\n";
    foreach (['finder_bytes' => 'finder in memory', 'serialized_bytes' => 'serialized blob', 'unserialized_bytes' => 'after unserialize', 'peak_bytes' => 'process peak'] as $k => $label) {
        $was = $b('memory', $k);
        printf("  %-22s %12s%s\n", $label, kb($r['memory'][$k]), $was ? sprintf('  (was %s)', kb($was)) : '');
    }

    if (!$r['checks']['shared_graph_after_unserialize']) {
        echo "  !! walks do not share the algorithm's Graph after unserialize\n";
    }
}

/**
 * @return array<string> fingerprint mismatches
 */
function compareFingerprints(array $r, array $base, bool $sameIterations): array
{
    $iterationDependent = ['longest_per_iteration', 'results_order_after_iterations', 'final_weights'];
    $diffs = [];
    foreach ($base['fingerprint'] ?? [] as $k => $v) {
        if (!$sameIterations && in_array($k, $iterationDependent, true)) {
            continue;
        }
        if (($r['fingerprint'][$k] ?? null) !== $v) {
            $diffs[] = $k;
        }
    }
    if (($base['shape']['results'] ?? null) !== $r['shape']['results']) {
        $diffs[] = 'results count';
    }

    return $diffs;
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------

$opts = getopt('', ['scenario:', 'iterations:', 'save:', 'compare:', 'json', 'list']);
$all = scenarios();

// Hot-loop fingerprints depend on the iteration count, so --compare defaults to the baseline's count.
$baseline = null;
$baselineIterations = null;
if (isset($opts['compare'])) {
    $decodedBaseline = json_decode((string) @file_get_contents($opts['compare']), true);
    $baseline = $decodedBaseline['results'] ?? null;
    $baselineIterations = $decodedBaseline['iterations'] ?? null;
    if (!is_array($baseline)) {
        fwrite(STDERR, "Cannot read baseline {$opts['compare']}\n");
        exit(2);
    }
}
$iterations = max(10, (int) ($opts['iterations'] ?? $baselineIterations ?? 100));

if (isset($opts['list'])) {
    foreach ($all as $name => $s) {
        echo $name, ' ', json_encode($s), "\n";
    }
    exit(0);
}

if (isset($opts['scenario'])) {
    $name = $opts['scenario'];
    if (!isset($all[$name])) {
        fwrite(STDERR, "Unknown scenario {$name}\n");
        exit(2);
    }
    $result = runScenario($name, $all[$name], $iterations);
    if (isset($opts['json'])) {
        echo json_encode($result), "\n";
        exit(0);
    }
    $results = [$name => $result];
} else {
    // Each scenario in its own process so memory numbers and allocator state are independent.
    $results = [];
    foreach (array_keys($all) as $name) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
            . ' --scenario=' . escapeshellarg($name) . ' --iterations=' . $iterations . ' --json';
        $json = shell_exec($cmd);
        $decoded = json_decode((string) $json, true);
        if (!is_array($decoded)) {
            fwrite(STDERR, "Scenario {$name} failed:\n{$json}\n");
            exit(1);
        }
        $results[$name] = $decoded;
    }
}

printf("graphita bench | PHP %s | opcache.enable_cli=%s | jit=%s | %d iterations\n",
    PHP_VERSION, ini_get('opcache.enable_cli') ?: '0', ini_get('opcache.jit') ?: 'off', $iterations);

$failed = false;
foreach ($results as $name => $r) {
    report($r, $baseline[$name] ?? null);
    if ($baseline !== null && isset($baseline[$name])) {
        $diffs = compareFingerprints($r, $baseline[$name], $iterations === $baselineIterations);
        if ($diffs) {
            $failed = true;
            echo '  !! results differ from baseline: ', implode(', ', $diffs), "\n";
        } else {
            echo $iterations === $baselineIterations
                ? "  results identical to baseline\n"
                : "  calculate() results identical to baseline (hot-loop fingerprints skipped: --iterations differs from baseline's {$baselineIterations})\n";
        }
    }
}

if (isset($opts['save'])) {
    file_put_contents($opts['save'], json_encode([
        'php' => PHP_VERSION,
        'iterations' => $iterations,
        'results' => $results,
    ], JSON_PRETTY_PRINT) . "\n");
    echo "\nSaved to {$opts['save']}\n";
}

exit($failed ? 1 : 0);
