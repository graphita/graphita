# Performance

[[toc]]

## Introduction

Graphita is built for workloads that look like a routing service: build a graph once, find routes through it, then update weights and ask again many times a second. Version 2.2.0 tuned that loop, and this page shows what changed, how to structure your code to benefit from it, and where the real limits are.

## What 2.2.0 Improved

These numbers were measured on PHP 8.4 CLI (no OPcache, no JIT) with a graph containing about 1,000 cycles, and compared with 2.1.2. Your numbers will differ, but the ratios are representative.

| Operation | 2.1.2 | 2.2.0 |
|---|---:|---:|
| `calculate()` | 65 ms | 4.3 ms |
| One hot iteration (`calculateTotalWeight()`, filter, `getLongestResult()`) | 2.55 ms | 0.51 ms |
| The same iteration using `getResultsWithTotalWeightAbove()` | n/a | 0.33 ms |
| Serialized size | 727 KB | 211 KB |

At roughly 10,000 cycles the gain in `calculate()` is larger still, about 32 times faster. Results, their order, and their weights are unchanged. After `unserialize()`, an algorithm and its walks use roughly 55 to 65 percent less memory, and `serialize()` and `unserialize()` themselves are about 10 to 25 percent faster. See the [Release Notes](/guide/release-notes) for the full list.

## Structure Your Code for the Hot Path

The fast pattern has three phases: search once, cache, and then update weights in place.

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;

$network = new Graph();
foreach (['Depot', 'Harbor', 'Airport'] as $hub) {
    $network->createVertex($hub);
}

$legs = [
    'Depot>Harbor' => $network->createDirectedEdge('Depot', 'Harbor'),
    'Harbor>Airport' => $network->createDirectedEdge('Harbor', 'Airport'),
    'Airport>Depot' => $network->createDirectedEdge('Airport', 'Depot'),
    'Depot>Airport' => $network->createDirectedEdge('Depot', 'Airport'),
    'Airport>Harbor' => $network->createDirectedEdge('Airport', 'Harbor'),
    'Harbor>Depot' => $network->createDirectedEdge('Harbor', 'Depot'),
];

// 1. Search once. This is the expensive part.
$loops = new CycleFindingAlgorithm($network);
$loops->setSource('Depot')->setDestination('Depot')->calculate();

// 2. Whenever traffic changes, update the travel times...
$minutes = ['Depot>Harbor' => 20, 'Harbor>Airport' => 15, 'Airport>Depot' => 25,
            'Depot>Airport' => 30, 'Airport>Harbor' => 10, 'Harbor>Depot' => 18];

foreach ($minutes as $key => $time) {
    $legs[$key]->setWeight($time);
}

// 3. ...and refresh the existing walks instead of searching again.
$loops->calculateTotalWeight();

echo $loops->getLongestResult()->getVertexPath(); // Depot-Harbor-Airport-Depot
```

### Reuse the Algorithm

Searching again with `calculate()` repeats the exhaustive work and, as described in [Finding Walks & Cycles](/algorithms/walk-finding#running-an-algorithm-twice), adds duplicate results. After the first search, the walks stay valid for as long as the graph's *structure* does not change. Only weights and attributes move, so call `calculateTotalWeight()`.

### Update Only What Changed

When you know which edges changed, `updateTotalWeightForEdges()` skips every walk that does not use them. Measured on PHP 8.4 CLI with 746 edges and 1,118 cycles:

| Changed | Walks affected | `calculateTotalWeight()` | `updateTotalWeightForEdges()` |
|---|---:|---:|---:|
| 4 ordinary edges | 10 | 0.22 ms | 0.005 ms |
| 2 hub edges | 746 | 0.22 ms | 0.16 ms |
| Every edge but 2 | 1,117 | 0.22 ms | 0.24 ms |

The first call also builds an index of the walks per edge (about 0.2 ms here). If nearly every edge changes each time, use `calculateTotalWeight()`.

### Skip the Sort You Do Not Need

`calculateTotalWeight()` recomputes every total but postpones sorting until you actually read the sorted order. Pick the cheapest accessor for what you want:

| You want | Use | Sorts? |
|---|---|:---:|
| The single best or worst walk | `getLongestResult()` or `getShortestResult()` | No |
| Every walk above a threshold | `getResultsWithTotalWeightAbove($threshold)` | No |
| How many walks there are | `countResults()` | No |
| All walks, ordered | `getResults()` or `sortResults()` | Yes |

```php
$slow = $loops->getResultsWithTotalWeightAbove(50.0);

echo count($slow); // 3
```

`getResultsWithTotalWeightAbove()` returns the walks in no guaranteed order. If you need them ordered, sort the (usually short) filtered list yourself.

### Cache the Search

The search is the slowest step. Serialize the finished algorithm to a cache so a restarted worker does not have to repeat it. See [Serialization & Caching](/digging-deeper/serialization).

## Keep the Search Space Small

The exhaustive finders list every route, and the number of routes can grow much faster than the graph. In a graph where every vertex is connected to every other, the number of paths between two vertices grows like this:

| Vertices | Paths between two of them |
|---:|---:|
| 4 | 5 |
| 6 | 65 |
| 8 | 1,957 |
| 9 | 13,700 |

Walks, trails, and circuits can grow even faster, because they may revisit vertices. A few habits keep the work under control:

- **Choose the strictest type that works.** Paths and cycles prune the search the most.
- **Set `setMaxSteps()` as low as you can.** Every extra step can multiply the number of routes.
- **Use `setSteps()` or `setMinSteps()`** when you know the length you need.
- **Search only from the vertices you care about.** One source and destination pair is much cheaper than many.
- **Remove edges you do not need** before searching, for example roads that are closed.
- **Do not enumerate when you only need the best route.** Use [Dijkstra, Bellman-Ford, or A*](/algorithms/shortest-path).

## Runtime Settings

For long-running CLI workers, enabling OPcache and the JIT for the CLI can help, because the search is CPU-bound PHP code:

```ini
opcache.enable_cli=1
opcache.jit_buffer_size=64M
opcache.jit=tracing
```

The effect depends on your PHP version and workload, so measure with your own data before and after. The numbers above were taken with both turned off.

::: tip
Measure with realistic graphs. The cost of the algorithms depends on the *shape* of your graph (how many routes exist), not just on its size.
:::
