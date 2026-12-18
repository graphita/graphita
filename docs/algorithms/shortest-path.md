# Shortest Paths

[[toc]]

## Introduction

When you need the best route between two vertices and nothing else, a shortest-path algorithm is the right tool. Unlike the [exhaustive finders](/algorithms/walk-finding), these algorithms stop looking as soon as they know the answer, so they stay fast on large graphs.

Graphita ships four of them. They share almost the same API and differ in what "best" means and what kind of graph they accept:

| Algorithm | "Shortest" means | Negative weights | Use it for |
|---|---|:---:|---|
| [`BreadthFirstSearchAlgorithm`](#breadth-first-search) | Fewest edges | Ignored | Unweighted graphs, "degrees of separation" |
| [`DijkstraAlgorithm`](#dijkstra) | Lowest total weight | No | Road maps, costs, durations |
| [`BellmanFordAlgorithm`](#bellman-ford) | Lowest total weight | Yes | Gains and losses, rebates, discounts |
| [`AStarAlgorithm`](#a-star) | Lowest total weight | No | Dijkstra with a heuristic that points toward the goal |

Every algorithm returns [`Path`](/traversals/path) objects.

## Shared API

The four algorithms are used the same way. Here is a small map to work with, where the roads are two-way and there is also a direct flight from Lisbon to Berlin:

```php
use Graphita\Graphita\Graph;

$map = new Graph();
foreach (['Lisbon', 'Madrid', 'Barcelona', 'Paris', 'Berlin'] as $city) {
    $map->createVertex($city);
}

$map->createUndirectedEdge('Lisbon', 'Madrid')->setWeight(625);
$map->createUndirectedEdge('Madrid', 'Barcelona')->setWeight(620);
$map->createUndirectedEdge('Madrid', 'Paris')->setWeight(1270);
$map->createUndirectedEdge('Barcelona', 'Paris')->setWeight(1030);
$map->createUndirectedEdge('Paris', 'Berlin')->setWeight(1050);
$map->createDirectedEdge('Lisbon', 'Berlin')->setWeight(3100); // a direct flight
```

Give the algorithm a source and a destination, call `calculate()`, and read the result:

```php
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$algorithm = new DijkstraAlgorithm($map);
$algorithm->setSource('Lisbon')->setDestination('Berlin')->calculate();

$route = $algorithm->getShortestResult();

echo $route->getVertexPath() . ' = ' . $route->getTotalWeight() . ' km';
// Lisbon-Madrid-Paris-Berlin = 2945 km
```

### Result Methods

- `getShortestResult()` returns the `Path`, or `null` when the destination cannot be reached.
- `getResults()` returns every path found, one per source and destination pair. For an unreachable pair there is none.
- `countResults()` returns how many paths were found.

```php
$map->createVertex('Reykjavik'); // not connected to anything

$lost = new DijkstraAlgorithm($map);
$lost->setSource('Lisbon')->setDestination('Reykjavik')->calculate();

var_dump($lost->getShortestResult()); // NULL
echo $lost->countResults();           // 0
```

### Several Pairs

Like the finding algorithms, you can pass several sources and destinations, which are **paired by position**. Each pair produces its own path, in order:

```php
$pairs = new DijkstraAlgorithm($map);
$pairs->setSources(['Lisbon', 'Paris'])
    ->setDestinations(['Berlin', 'Barcelona'])
    ->calculate();

foreach ($pairs->getResults() as $path) {
    echo $path->getVertexPath() . "\n";
}
// Lisbon-Madrid-Paris-Berlin
// Paris-Barcelona
```

::: warning
With several pairs, `getShortestResult()` returns the **first** result, which belongs to the first pair. It does not compare the pairs with each other. If you want the cheapest of several results, compare `getTotalWeight()` yourself.
:::

### Rules and Exceptions

- The source and destination of a pair must differ. Otherwise `calculate()` throws a `LogicException`.
- `calculate()` throws a `LogicException` if no source or destination was set, or if their counts differ.
- `setSource()` and friends throw a `LogicException` for an ID that is not in the graph.
- As with the finders, `calculate()` **appends** to the existing results. Use a new object for a new search.

## Breadth-First Search {#breadth-first-search}

Breadth-first search looks outward one step at a time, so the first time it reaches the destination it has found the path with the **fewest edges**. It ignores weights when it chooses a route. The weight of the route it finds is still available through `getTotalWeight()`.

```php
use Graphita\Graphita\Algorithms\BreadthFirstSearchAlgorithm;

$bfs = new BreadthFirstSearchAlgorithm($map);
$bfs->setSource('Lisbon')->setDestination('Berlin')->calculate();

$route = $bfs->getShortestResult();

echo $route->getVertexPath() . ' (' . $route->countEdges() . ' edge, ' . $route->getTotalWeight() . ' km)';
// Lisbon-Berlin (1 edge, 3100 km)
```

The flight has one edge and the road trip has three, so breadth-first search picks the flight even though it covers more distance. Choose it when every connection costs about the same, or when the number of hops is what you care about.

When two vertices are joined by several parallel edges, breadth-first search uses the first one that was created, not the cheapest.

## Dijkstra's Algorithm {#dijkstra}

Dijkstra's algorithm finds the route with the **lowest total weight**. It is the one to reach for first on road maps, cost graphs, and anything where weights are zero or positive. The example from the beginning of this page already used it, and it chose the road trip because 2,945 km beats the 3,100 km flight.

When there are parallel edges, Dijkstra picks the cheapest one for each step.

::: danger
Dijkstra's algorithm gives wrong answers on graphs with negative weights, and it does not warn you. Use [Bellman-Ford](#bellman-ford) if any weight can be negative.
:::

## Bellman-Ford {#bellman-ford}

Bellman-Ford handles negative weights. That makes it the right choice when an edge can represent a refund, a discount, or any gain. Consider a payment network where the edge weights are fees, and the route through `B` earns a rebate:

```php
use Graphita\Graphita\Algorithms\BellmanFordAlgorithm;

$fees = new Graph();
foreach (['Start', 'A', 'B', 'End'] as $id) {
    $fees->createVertex($id);
}

$fees->createDirectedEdge('Start', 'A')->setWeight(4);
$fees->createDirectedEdge('Start', 'B')->setWeight(5);
$fees->createDirectedEdge('B', 'A')->setWeight(-3); // a rebate
$fees->createDirectedEdge('A', 'End')->setWeight(2);

$bellmanFord = new BellmanFordAlgorithm($fees);
$bellmanFord->setSource('Start')->setDestination('End')->calculate();

$route = $bellmanFord->getShortestResult();

echo $route->getVertexPath() . ' = ' . $route->getTotalWeight();
// Start-B-A-End = 4
```

Dijkstra on the same graph would answer `Start-A-End = 6`, which is not the cheapest.

### Negative Cycles

If you can follow a loop whose weights add up to less than zero, you can go around it forever and make the total as small as you like. No shortest path exists then, and Bellman-Ford throws a `LogicException` rather than return a meaningless answer:

```php
$fees->createDirectedEdge('A', 'B')->setWeight(1); // A -> B -> A now costs 1 + -3 = -2

try {
    $loop = new BellmanFordAlgorithm($fees);
    $loop->setSource('Start')->setDestination('End')->calculate();
} catch (LogicException $e) {
    echo $e->getMessage();
    // Graph contains a negative-weight cycle! A shortest path cannot be mathematically determined.
}
```

Only negative cycles that can be *reached from the source* matter. A negative cycle in a different part of the graph is ignored.

::: warning
An undirected edge with a negative weight counts as a negative cycle by itself, because you can walk it back and forth. Use directed edges for negative weights.
:::

Bellman-Ford is slower than Dijkstra, so use it only when you need negative weights or negative-cycle detection.

## A* {#a-star}

A* is Dijkstra's algorithm with a sense of direction. You provide a **heuristic**, a function that estimates how far any vertex is from the destination, and the algorithm uses it to explore the most promising vertices first. On a map, the straight-line distance is the classic heuristic.

Set it with `setHeuristic()`. The callable receives the current vertex ID and the target vertex ID, and returns a `float`:

```php
use Graphita\Graphita\Algorithms\AStarAlgorithm;

$grid = new Graph();

$coordinates = ['A' => [0, 0], 'B' => [1, 0], 'C' => [2, 0], 'D' => [1, 1]];
foreach ($coordinates as $id => [$x, $y]) {
    $grid->createVertex($id, ['x' => $x, 'y' => $y]);
}

$grid->createUndirectedEdge('A', 'B')->setWeight(1);
$grid->createUndirectedEdge('B', 'C')->setWeight(1);
$grid->createUndirectedEdge('A', 'D')->setWeight(1.5);
$grid->createUndirectedEdge('D', 'C')->setWeight(1.5);

$aStar = new AStarAlgorithm($grid);
$aStar->setSource('A')
    ->setDestination('C')
    ->setHeuristic(function (string $current, string $target) use ($grid): float {
        $from = $grid->getVertex($current);
        $to = $grid->getVertex($target);

        return hypot(
            $from->getAttribute('x') - $to->getAttribute('x'),
            $from->getAttribute('y') - $to->getAttribute('y')
        );
    })
    ->calculate();

echo $aStar->getShortestResult()->getVertexPath(); // A-B-C
```

For A* to return the truly shortest path, the heuristic must be *admissible*: it must never overestimate the real remaining cost. Straight-line distance is admissible whenever edge weights are at least as large as the distance they cover. An overestimating heuristic can make A* return a path that is not the shortest.

Without a heuristic, A* uses a function that always returns `0`, which turns it into Dijkstra's algorithm. Like Dijkstra, A* does not support negative weights.

## Available Methods

All four algorithms provide the following. `A*` additionally provides `setHeuristic()`.

- [`setSource()`, `setSources()`, `addSource()`](#sources)
- [`setDestination()`, `setDestinations()`, `addDestination()`](#destinations)
- [`calculate()`](#calculate)
- [`getResults()`](#getresults)
- [`countResults()`](#countresults)
- [`getShortestResult()`](#getshortestresult)
- [`setHeuristic()`](#setheuristic)
- [`getGraph()`](#getgraph)

### Sources {#sources}

```php
public function setSource(string $sourceId): self
public function setSources(array $sourceIds): self
public function addSource(string $sourceId): self
```

`set` replaces the current sources and `add` appends. All throw a `LogicException` for an unknown vertex.

### Destinations {#destinations}

```php
public function setDestination(string $destinationId): self
public function setDestinations(array $destinationIds): self
public function addDestination(string $destinationId): self
```

### `calculate()` {#calculate}

Runs the search for every source and destination pair and appends each path it finds.

```php
public function calculate(): self
```

### `getResults()` {#getresults}

Returns every path found, in pair order.

```php
public function getResults(): array
```

### `countResults()` {#countresults}

```php
public function countResults(): int
```

### `getShortestResult()` {#getshortestresult}

Returns the first path found, or `null` if there is none. For a single pair that is the shortest path.

```php
public function getShortestResult(): ?Path
```

### `setHeuristic()` {#setheuristic}

*`AStarAlgorithm` only.* Sets the heuristic callable, `function (string $current, string $target): float`.

```php
public function setHeuristic(callable $heuristic): self
```

### `getGraph()` {#getgraph}

```php
public function getGraph(): Graph
```
