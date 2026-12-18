# Quick Start

[[toc]]

## Introduction

This page is a five-minute tour. You will build a small road map, find the cheapest route across it, list every possible route, sort a set of tasks by their dependencies, and list the delivery loops through a hub. Each section stands on its own, so feel free to jump to the one that matches your problem.

If you have not installed Graphita yet, start with the [Installation](/guide/installation) page.

## Building a Graph

Everything starts with a `Graph`. You add vertices by ID, then connect them with edges. Here is a map of five European cities, where each edge weight is the road distance in kilometres:

```php
use Graphita\Graphita\Graph;

$map = new Graph(['name' => 'Road map']);

foreach (['Lisbon', 'Madrid', 'Barcelona', 'Paris', 'Berlin'] as $city) {
    $map->createVertex($city);
}

$map->createUndirectedEdge('Lisbon', 'Madrid')->setWeight(625);
$map->createUndirectedEdge('Madrid', 'Barcelona')->setWeight(620);
$map->createUndirectedEdge('Madrid', 'Paris')->setWeight(1270);
$map->createUndirectedEdge('Barcelona', 'Paris')->setWeight(1030);
$map->createUndirectedEdge('Paris', 'Berlin')->setWeight(1050);

echo $map->countVertices() . ' cities, ' . $map->countEdges() . ' roads';
// 5 cities, 5 roads
```

Roads can be driven in both directions, so we used undirected edges. Use `createDirectedEdge()` for one-way connections. See [Graphs](/core/graph) and [Edges](/core/edges) for the details.

## Finding the Shortest Route

To find the cheapest route between two cities, give an algorithm a source and a destination, then call `calculate()`:

```php
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$dijkstra = new DijkstraAlgorithm($map);
$dijkstra->setSource('Lisbon')
    ->setDestination('Berlin')
    ->calculate();

$route = $dijkstra->getShortestResult();

echo implode(' -> ', $route->getVertices()) . "\n";
// Lisbon -> Madrid -> Paris -> Berlin

echo $route->getTotalWeight() . ' km';
// 2945 km
```

The result is a `Path` object that knows its vertices, its edges, and its total weight. If there is no route at all, `getShortestResult()` returns `null`, so check for that when your graph might not be connected. Read more in [Shortest Paths](/algorithms/shortest-path).

## Listing Every Route

Sometimes the shortest route is not enough, and you want to see every option. The `PathFindingAlgorithm` finds all paths between two vertices. Once you call `calculateTotalWeight()`, the results are sorted from cheapest to most expensive:

```php
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;

$finder = new PathFindingAlgorithm($map);
$finder->setSource('Lisbon')
    ->setDestination('Berlin')
    ->calculate();
$finder->calculateTotalWeight();

echo $finder->countResults() . " routes\n";
// 2 routes

foreach ($finder->getResults() as $path) {
    echo $path->getVertexPath() . ' (' . $path->getTotalWeight() . " km)\n";
}
// Lisbon-Madrid-Paris-Berlin (2945 km)
// Lisbon-Madrid-Barcelona-Paris-Berlin (3325 km)
```

The same family of algorithms finds [walks, trails, circuits, and cycles](/algorithms/walk-finding).

## Ordering Tasks

If your edges mean "must come before", a topological sort gives you a valid order to do things in:

```php
use Graphita\Graphita\Algorithms\TopologicalSortAlgorithm;

$tasks = new Graph();
foreach (['install-php', 'install-composer', 'install-graphita', 'run-tests'] as $task) {
    $tasks->createVertex($task);
}

$tasks->createDirectedEdge('install-php', 'install-composer');
$tasks->createDirectedEdge('install-composer', 'install-graphita');
$tasks->createDirectedEdge('install-graphita', 'run-tests');

$sort = new TopologicalSortAlgorithm($tasks);
$sort->calculate();

echo implode(', ', $sort->getResults());
// install-php, install-composer, install-graphita, run-tests
```

If two tasks depend on each other, there is no valid order and a `LogicException` is thrown. See [Topological Sorting](/algorithms/topological-sorting).

## Finding Delivery Loops

A delivery company runs vans between three hubs, and each leg takes a different number of minutes. A *cycle* is a loop that leaves a hub and comes back to it without visiting any other hub twice. The cycle finder lists every such loop, and you can keep only the ones above a time you care about:

```php
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;

$hubs = new Graph();
foreach (['Depot', 'Harbor', 'Airport'] as $hub) {
    $hubs->createVertex($hub);
}

$legs = [
    ['Depot', 'Harbor', 20],
    ['Harbor', 'Airport', 15],
    ['Airport', 'Depot', 25],
    ['Depot', 'Airport', 30],
    ['Airport', 'Harbor', 10],
    ['Harbor', 'Depot', 18],
];

foreach ($legs as [$from, $to, $minutes]) {
    $hubs->createDirectedEdge($from, $to)->setWeight($minutes);
}

$loops = new CycleFindingAlgorithm($hubs);
$loops->setSource('Depot')->setDestination('Depot')->calculate();
$loops->calculateTotalWeight();

foreach ($loops->getResultsWithTotalWeightAbove(50.0) as $loop) {
    echo $loop->getVertexPath() . ' takes ' . $loop->getTotalWeight() . " minutes\n";
}
// Depot-Harbor-Airport-Depot takes 60 minutes
// Depot-Airport-Depot takes 55 minutes
// Depot-Airport-Harbor-Depot takes 58 minutes
```

The order of the filtered list is not guaranteed. Call `getResults()` instead if you need the loops sorted by total time.

This is the workload Graphita is tuned for: find the routes once, then keep re-weighting them as conditions change. See [Cycles](/traversals/cycle) and [Performance](/digging-deeper/performance).

## Next Steps

You have now seen the main building blocks. To go deeper:

- Learn the vocabulary in [Core Concepts](/guide/core-concepts).
- Read about [Graphs](/core/graph), [Vertices](/core/vertices), and [Edges](/core/edges).
- Decide which algorithm fits your problem in [Choosing an Algorithm](/algorithms/choosing).
