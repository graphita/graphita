# Finding Walks & Cycles

[[toc]]

## Introduction

Shortest-path algorithms answer one question: what is the best route? Sometimes you need a different answer: *every* route that fits some rules. Which delivery loops pass through this hub? What are all the ways to get from the warehouse to the store without using a road twice? Which routes of exactly three hops exist?

Graphita answers these questions with a family of exhaustive depth-first search algorithms. They all share one base class, `WalkFindingAlgorithm`, and differ only in the kind of walk they produce:

| Algorithm | Produces | Repeats vertices | Repeats edges | Closed | Needs a step limit |
|---|---|:---:|:---:|:---:|:---:|
| `WalkFindingAlgorithm` | [`Walk`](/traversals/walk) | Yes | Yes | No | Yes |
| `TrailFindingAlgorithm` | [`Trail`](/traversals/trail) | Yes | No | No | Yes |
| `PathFindingAlgorithm` | [`Path`](/traversals/path) | No | No | No | No |
| `CircuitFindingAlgorithm` | [`Circuit`](/traversals/circuit) | Yes | No | Yes | Yes |
| `CycleFindingAlgorithm` | [`Cycle`](/traversals/cycle) | No | No | Yes | No |

Every method on this page works the same way on all five classes.

::: warning
These algorithms enumerate *all* matching routes, and the number of routes can grow explosively with the size of the graph and with the step limit. If you only need the cheapest route between two vertices, use a [shortest-path algorithm](/algorithms/shortest-path) instead. See [Performance](/digging-deeper/performance) for guidance.
:::

## Basic Usage

Create the algorithm with a graph, tell it where to start and end, and call `calculate()`. The examples on this page use a tiny airline network:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;

$graph = new Graph();
foreach (['AMS', 'LHR', 'JFK'] as $airport) {
    $graph->createVertex($airport);
}

$graph->createDirectedEdge('AMS', 'LHR')->setWeight(1.5); // Edge_1
$graph->createDirectedEdge('LHR', 'JFK')->setWeight(7);   // Edge_2
$graph->createDirectedEdge('AMS', 'JFK')->setWeight(8.5); // Edge_3
$graph->createDirectedEdge('JFK', 'AMS')->setWeight(8);   // Edge_4
$graph->createDirectedEdge('LHR', 'AMS')->setWeight(1.5); // Edge_5

$paths = new PathFindingAlgorithm($graph);
$paths->setSource('AMS')->setDestination('JFK')->calculate();

foreach ($paths->getResults() as $path) {
    echo $path->getVertexPath() . ' (' . $path->getTotalWeight() . " hours)\n";
}
// AMS-LHR-JFK (8.5 hours)
// AMS-JFK (8.5 hours)
```

`calculate()` returns the algorithm itself, so you can chain it. Each result is a walk object of the matching type. Read about what you can do with one in [Walks](/traversals/walk).

## Sources and Destinations

`setSource()` and `setDestination()` set a single start and end. For several, use `setSources()` and `setDestinations()`, or add them one at a time with `addSource()` and `addDestination()`:

```php
$paths = new PathFindingAlgorithm($graph);
$paths->setSources(['AMS', 'LHR'])
    ->setDestinations(['JFK', 'AMS'])
    ->calculate();

foreach ($paths->getResults() as $path) {
    echo $path->getVertexPath() . "\n";
}
// AMS-LHR-JFK
// AMS-JFK
// LHR-JFK-AMS
// LHR-AMS
```

Sources and destinations are **paired by position**. The first source goes with the first destination, the second with the second, and so on. Here we searched for `AMS` to `JFK` and for `LHR` to `AMS`. The two lists must therefore be the same length. This is not the same as searching from every source to every destination.

The `set` methods replace what was there before, and the `add` methods append. Every ID must exist in the graph, or a `LogicException` is thrown right away.

### Pairing Rules

What a valid pair looks like depends on the algorithm:

- For walks, trails, and paths, the source and the destination **must differ**.
- For circuits and cycles, they **must be identical**, because the route has to come back where it started.

Violating either rule makes `calculate()` throw a `LogicException`.

## Step Limits

A "step" is one edge. You may limit the length of the routes you want in three ways:

```php
$finder = new WalkFindingAlgorithm($graph);
$finder->setSource('AMS')->setDestination('JFK');

$finder->setSteps(3);                       // exactly 3 edges
$finder->setSteps(null);                    // back to no exact length

$finder->setMinSteps(2)->setMaxSteps(3);    // 2 or 3 edges
```

- `setSteps(int $steps)` asks for routes with *exactly* that many edges. When it is set, the minimum and maximum are ignored.
- `setMinSteps(int $min)` sets the fewest edges allowed. The default is `1`.
- `setMaxSteps(int $max)` sets the most edges allowed. The default is no maximum.

All three require a value of at least `1`, and the minimum may never exceed the maximum. Otherwise a `LogicException` is thrown when you call the setter.

### Why Limits Are Required

A walk, trail, or circuit may revisit vertices, so a graph with even a single loop contains infinitely many walks. To keep your server safe, `calculate()` refuses to start unless you set `setMaxSteps()` or `setSteps()`:

```php
$walks = new WalkFindingAlgorithm($graph);
$walks->setSource('AMS')->setDestination('JFK');

try {
    $walks->calculate();
} catch (LogicException $e) {
    echo $e->getMessage();
    // Traversals that allow repeating elements (Walk/Trail/Circuit) must have a strictly
    // defined setMaxSteps() or setSteps() limit to prevent mathematically infinite loops.
}

$walks->setMaxSteps(3)->calculate();

echo $walks->countResults(); // 4
```

Paths and cycles can never repeat a vertex, so they stop on their own and a limit is optional.

## Working with Results

After `calculate()` there are a few ways to read what was found.

### Counting and Listing

```php
echo $walks->countResults(); // 4

foreach ($walks->getResults() as $walk) {
    echo $walk->getVertexPath() . ' = ' . $walk->getTotalWeight() . "\n";
}
// AMS-LHR-JFK = 8.5
// AMS-LHR-AMS-JFK = 11.5
// AMS-JFK = 8.5
// AMS-JFK-AMS-JFK = 25
```

Right after `calculate()`, `getResults()` returns the walks in the order the search discovered them. That order is stable for a given graph, but you should not build on it.

### Sorting

To get the results ordered by cost, call `calculateTotalWeight()`. From then on, `getResults()` returns them sorted **ascending by total weight**. Walks with the same weight are ordered by the number of edges (fewest first), and then by vertex path (alphabetically):

```php
$walks->calculateTotalWeight();

foreach ($walks->getResults() as $walk) {
    echo $walk->getVertexPath() . ' = ' . $walk->getTotalWeight() . "\n";
}
// AMS-JFK = 8.5
// AMS-LHR-JFK = 8.5
// AMS-LHR-AMS-JFK = 11.5
// AMS-JFK-AMS-JFK = 25
```

The two eight-and-a-half-hour routes tie on weight, so the one with fewer edges comes first. If you want to sort without recomputing any weights, call `sortResults()`, which sorts in place and returns the algorithm.

### Shortest and Longest

`getShortestResult()` returns the first walk of that sorted order, which is the one with the lowest total weight. `getLongestResult()` returns the last, which has the highest total weight:

```php
echo $walks->getShortestResult()->getVertexPath(); // AMS-JFK
echo $walks->getLongestResult()->getVertexPath();  // AMS-JFK-AMS-JFK
```

Both return `null` when the search found nothing, so guard against that when a route might not exist:

```php
$graph->createVertex('SFO'); // no flights go there

$none = new PathFindingAlgorithm($graph);
$none->setSource('AMS')->setDestination('SFO')->calculate();

var_dump($none->getShortestResult()); // NULL
```

::: info
Calling `getShortestResult()` or `getLongestResult()` before the results have been sorted sorts them for you, which changes the order `getResults()` returns afterwards. If you need the discovery order, copy `getResults()` first.
:::

### Total Weight and "Longest"

The word "longest" refers to total weight, not to the number of edges. A two-edge route can be longer than a three-edge route if its edges are heavier. If you give every edge the default weight of `1.0`, the two notions coincide.

## Recalculating Weights {#recalculating-weights}

A walk stores its total weight when the algorithm creates it. If you change an edge weight afterwards, stored totals are stale until you refresh them. Do that with the algorithm's `calculateTotalWeight()`, which reads every edge weight once and updates all walks in a single pass. That is much faster than calling `calculate()` again:

```php
$graph->getEdge('Edge_3')->setWeight(20);

$walks->calculateTotalWeight();

echo $walks->getShortestResult()->getVertexPath() . "\n"; // AMS-LHR-JFK
echo $walks->getShortestResult()->getTotalWeight();       // 8.5
```

This is the pattern to use for live data such as traffic, latencies, or load: find the walks once, then recompute their weights whenever the data moves. It throws an `OutOfBoundsException` if a stored walk uses an edge that has since been removed from the graph. When that happens, remove the stale results by running a new search.

### Updating Only What Changed {#updating-only-what-changed}

If you know which edges changed, pass their IDs to `updateTotalWeightForEdges()`. It recomputes only the walks that use at least one of them and returns how many that were:

```php
$graph->getEdge('Edge_3')->setWeight(21);
$walks->updateTotalWeightForEdges(['Edge_3']);

$graph->getEdge('Edge_3')->setWeight(20);
echo $walks->updateTotalWeightForEdges(['Edge_3']); // 3
```

Totals, order, and the shortest and longest walk are then exactly what `calculateTotalWeight()` would give.

::: warning
Pass *every* edge that changed since the last recalculation. Walks that use none of the given edges are not looked at, so a change you leave out keeps their totals stale.
:::

### Filtering by Weight

`getResultsWithTotalWeightAbove($threshold)` returns the walks whose total weight is strictly greater than a number. It does not sort anything, which makes it the cheapest way to answer "which routes beat this value?" It returns a plain re-indexed list in no guaranteed order:

```php
// Edge_3 now costs 20, so three of the four walks exceed 10
$expensive = $walks->getResultsWithTotalWeightAbove(10.0);

echo count($expensive); // 3
```

Use `getResults()` if you also need the sorted order.

## Running an Algorithm Twice

Results accumulate. Each call to `calculate()` appends to what is already there instead of replacing it, so calling it twice on the same object doubles the results. Create a fresh algorithm object when you want a fresh search, or call `calculate()` once and keep updating weights with `calculateTotalWeight()`:

```php
$once = new PathFindingAlgorithm($graph);
$once->setSource('AMS')->setDestination('JFK');

$once->calculate();
$once->calculate();

echo $once->countResults(); // 4, not 2
```

## Exceptions

| When | Exception |
|---|---|
| A source or destination ID is not in the graph | `LogicException` |
| `calculate()` with no sources or no destinations | `LogicException` |
| The numbers of sources and destinations differ | `LogicException` |
| A walk, trail, or path pair uses the same source and destination | `LogicException` |
| A circuit or cycle pair uses different vertices | `LogicException` |
| No `setMaxSteps()` or `setSteps()` for a walk, trail, or circuit | `LogicException` |
| A step value below `1`, or a minimum above the maximum | `LogicException` |
| `calculateTotalWeight()` after one of the walk's edges was removed | `OutOfBoundsException` |
| `updateTotalWeightForEdges()` with an edge ID that is not in the graph, or when an affected walk uses a removed edge | `OutOfBoundsException` |

See [Error Handling](/digging-deeper/error-handling) for all messages.

## Available Methods

- [`setSource()`, `setSources()`, `addSource()`, `getSources()`](#sources)
- [`setDestination()`, `setDestinations()`, `addDestination()`, `getDestinations()`](#destinations)
- [`setSteps()`, `setMinSteps()`, `setMaxSteps()`](#set-steps)
- [`getSteps()`, `getMinSteps()`, `getMaxSteps()`](#get-steps)
- [`calculate()`](#calculate)
- [`getResults()`](#getresults)
- [`countResults()`](#countresults)
- [`calculateTotalWeight()`](#calculatetotalweight)
- [`updateTotalWeightForEdges()`](#updatetotalweightforedges)
- [`sortResults()`](#sortresults)
- [`getShortestResult()`](#getshortestresult)
- [`getLongestResult()`](#getlongestresult)
- [`getResultsWithTotalWeightAbove()`](#getresultswithtotalweightabove)
- [`getGraph()`](#getgraph)

### Sources {#sources}

```php
public function setSource(string $sourceId): self
public function setSources(array $sourceIds): self
public function addSource(string $sourceId): self
public function getSources(): array
```

`setSource()` and `setSources()` replace the current sources. `addSource()` appends one. All throw a `LogicException` for an unknown vertex.

### Destinations {#destinations}

```php
public function setDestination(string $destinationId): self
public function setDestinations(array $destinationIds): self
public function addDestination(string $destinationId): self
public function getDestinations(): array
```

These behave exactly like their source counterparts.

### Setting Step Limits {#set-steps}

```php
public function setSteps(?int $steps = null): self
public function setMinSteps(int $minSteps): self
public function setMaxSteps(int $maxSteps): self
```

Each throws a `LogicException` for a value below `1`. `setMinSteps()` and `setMaxSteps()` also throw when the new value would make the minimum exceed the maximum. Pass `null` to `setSteps()` to clear it.

### Reading Step Limits {#get-steps}

```php
public function getSteps(): ?int
public function getMinSteps(): ?int
public function getMaxSteps(): ?int
```

`getSteps()` and `getMaxSteps()` return `null` when unset. `getMinSteps()` returns `1` by default.

### `calculate()` {#calculate}

Runs the search for every source and destination pair and appends the walks it finds to the results. Returns the algorithm.

```php
public function calculate(): self
```

### `getResults()` {#getresults}

Returns the found walks. Right after `calculate()` they are in discovery order. After `calculateTotalWeight()` or `sortResults()` they are sorted ascending by total weight, then edge count, then vertex path.

```php
public function getResults(): array
```

### `countResults()` {#countresults}

Returns the number of walks found. It never triggers a sort.

```php
public function countResults(): int
```

### `calculateTotalWeight()` {#calculatetotalweight}

Recomputes every walk's total weight from the graph's current edge weights. Sorting is deferred until you actually read the order. See [Recalculating Weights](#recalculating-weights).

```php
public function calculateTotalWeight(): void
```

### `updateTotalWeightForEdges()` {#updatetotalweightforedges}

Recomputes only the walks that use at least one of the given edges, and returns how many were recomputed. An empty array changes nothing, and an edge that no walk uses is ignored. An unknown ID throws an `OutOfBoundsException` before any walk is changed. Sorting is deferred, as with `calculateTotalWeight()`. See [Updating Only What Changed](#updating-only-what-changed). *Added in 2.3.0.*

```php
public function updateTotalWeightForEdges(array $changedEdgeIds): int
```

### `sortResults()` {#sortresults}

Sorts the results ascending by total weight, then by edge count, then by vertex path. Walks that tie on all three keep their relative order. Returns the algorithm.

```php
public function sortResults(): self
```

### `getShortestResult()` {#getshortestresult}

Returns the walk with the lowest total weight (the first in sorted order), or `null` if there are no results.

```php
public function getShortestResult(): ?Walk
```

### `getLongestResult()` {#getlongestresult}

Returns the walk with the highest total weight (the last in sorted order), or `null` if there are no results.

```php
public function getLongestResult(): ?Walk
```

### `getResultsWithTotalWeightAbove()` {#getresultswithtotalweightabove}

Returns the walks whose total weight is strictly greater than `$threshold`, re-indexed from zero, without sorting. *Added in 2.2.0.*

```php
public function getResultsWithTotalWeightAbove(float $threshold): array
```

### `getGraph()` {#getgraph}

Returns the graph the algorithm searches.

```php
public function getGraph(): Graph
```
