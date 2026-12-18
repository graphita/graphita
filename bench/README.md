# Benchmark

`bench.php` models how an exchange-arbitrage bot uses graphita. It is not a PHPUnit test: its timings depend on the machine, but its result fingerprints do not.

- **Cold** (rare): build the graph, run `CycleFindingAlgorithm::calculate()`, `serialize()` it to the cache.
- **Warm** (about once a minute): `unserialize()` from the cache.
- **Hot** (every loop): rewrite every edge's weight and attributes, or set the `-PHP_INT_MAX` sentinel and remove price attributes on unhealthy markets. Then `calculateTotalWeight()`, `array_filter` on the profit threshold, and `getLongestResult()`.

## Usage

```bash
php bench/bench.php                                    # all scenarios, each in its own process
php bench/bench.php --list                             # scenarios and their parameters
php bench/bench.php --scenario=internal-1k-sentinel    # one scenario
php bench/bench.php --iterations=200                   # measured hot iterations (default 100)
php bench/bench.php --save=bench/baseline-v2.1.2.json  # store timings and fingerprints
php bench/bench.php --compare=bench/baseline-v2.1.2.json
```

`--compare` prints the baseline value next to each number and exits 1 if any fingerprint differs. These fingerprints must stay the same between versions unless a behaviour change is intended:

- `calculate_order`: the cycles `calculate()` finds, in the order it finds them.
- `initial_weights`, `final_weights`: every walk's total weight, compared exactly (`%.17g`).
- `longest_per_iteration`: the walk `getLongestResult()` returns in each iteration, with its weight and edge attributes.
- `results_order_after_iterations`: the order of `getResults()` after the loop. This one is **informational**: in v2.1.2 `calculateTotalWeight()` sorts the results ascending, so it changes if that sort becomes lazy.

The hot-loop fingerprints depend on the iteration count. `--compare` therefore uses the baseline's count by default. If you pass a different `--iterations`, only the `calculate()` fingerprints are checked.

## Scenarios

The two hub currencies are TOMAN and USDT. Each market gets a BUY and a SELL edge. Sources and destinations are the same list, with min steps 2 and max steps 2 × the number of sources.

| Scenario | Vertices | Edges | Cycles | Notes |
|---|---|---|---|---|
| internal-1k | 52 | 144 | 1,044 | no unhealthy markets |
| internal-1k-sentinel | 52 | 144 | 1,044 | 10% of markets get the sentinel each iteration |
| maker-1k-sentinel | 52 | 206 | 927 | parallel OTC pair on most TOMAN markets, 10% sentinel |
| internal-10k-sentinel | 122 | 382 | 10,843 | scale test, 10% sentinel |

## Baseline v2.1.2

PHP 8.4.28 NTS CLI, opcache and JIT off, 100 iterations. Cold phases are the best of several runs. Hot phases are medians. Times are in ms.

| | internal-1k | internal-1k-sentinel | maker-1k-sentinel | internal-10k-sentinel |
|---|---|---|---|---|
| build | 0.12 | 0.12 | 0.17 | 0.33 |
| calculate | 64.5 | 64.9 | 67.6 | 2,095 |
| serialize | 0.78 | 0.76 | 0.82 | 6.7 |
| unserialize | 1.20 | 1.21 | 1.14 | 10.5 |
| **hot iteration** | **2.07** | **2.55** | **2.26** | **34.5** |
| ↳ update graph | 0.08 | 0.09 | 0.12 | 0.24 |
| ↳ calculateTotalWeight | 1.91 | 2.39 | 2.06 | 33.4 |
| &nbsp;&nbsp;↳ recompute weights | 0.49 | 0.50 | 0.40 | 5.4 |
| &nbsp;&nbsp;↳ sortResults | 1.45 | 1.85 | 1.66 | 28.4 |
| ↳ filter | 0.08 | 0.07 | 0.07 | 0.80 |
| ↳ getLongestResult (already sorted) | 0.001 | 0.001 | 0.001 | 0.003 |
| serialized blob | 727 KB | 727 KB | 688 KB | 6.6 MB |
| memory after unserialize | 2.5 MB | 2.5 MB | 2.3 MB | 22.4 MB |

## After 2.2.0

Same machine and settings as the baseline (100 iterations, ms). All four scenarios print "results identical to baseline". The hot-iteration row is the standard loop (`calculateTotalWeight` + filter + `getLongestResult`).

| | internal-1k | internal-1k-sentinel | maker-1k-sentinel | internal-10k-sentinel |
|---|---|---|---|---|
| calculate | 4.4 | 4.3 | 4.4 | 65.7 |
| serialize | 1.10 | 1.04 | 1.04 | 10.9 |
| unserialize | 1.60 | 1.53 | 1.42 | 16.4 |
| **hot iteration** | **0.57** | **0.61** | **0.57** | **6.3** |
| serialized blob | 455 KB | 455 KB | 446 KB | 3.9 MB |
| memory after unserialize | 1.4 MB | 1.4 MB | 1.4 MB | 11.4 MB |

`serialize()` and `unserialize()` are faster than in 2.1.2 (packed algorithm-level serialization), and the blob and memory are much smaller.
