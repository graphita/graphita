# Paths

[[toc]]

## Introduction

A path is the cleanest kind of route: it never visits a vertex twice, and therefore never uses an edge twice either. When people say "the route from A to B", a path is usually what they mean. The shortest-path algorithms (Dijkstra, Bellman-Ford, A*, and breadth-first search) all return paths.

In Graphita a path is an instance of `Graphita\Graphita\Walks\Path`, which extends [`Walk`](/traversals/walk).

## The Rules

| Repeat vertices | Repeat edges | Closed |
|:---:|:---:|:---:|
| No | No | No |

A path must end on a different vertex than it started on. Its closed counterpart is the [cycle](/traversals/cycle).

## Finding Paths

`PathFindingAlgorithm` finds every path between a source and a destination. Because a path can never loop, no step limit is needed:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;

$graph = new Graph();
foreach (['A', 'B', 'C', 'D'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('A', 'B')->setWeight(1);
$graph->createDirectedEdge('B', 'D')->setWeight(5);
$graph->createDirectedEdge('A', 'C')->setWeight(2);
$graph->createDirectedEdge('C', 'D')->setWeight(2);
$graph->createDirectedEdge('C', 'B')->setWeight(1);

$finder = new PathFindingAlgorithm($graph);
$finder->setSource('A')->setDestination('D')->calculate();
$finder->calculateTotalWeight();

foreach ($finder->getResults() as $path) {
    echo $path->getVertexPath() . ' = ' . $path->getTotalWeight() . "\n";
}
// A-C-D = 4
// A-B-D = 6
// A-C-B-D = 8
```

If you only care about the cheapest route, [Dijkstra](/algorithms/shortest-path#dijkstra) is much faster than listing all of them. Use `PathFindingAlgorithm` when you want every alternative, for example to offer a user a choice of routes.

## Building a Path by Hand

A `Path` refuses to visit a vertex a second time:

```php
use Graphita\Graphita\Walks\Path;

$graph->createDirectedEdge('B', 'C'); // Edge_6, a road back to C

$path = new Path($graph);
$path->start('A');
$path->addStep('C', 'Edge_3');
$path->addStep('B', 'Edge_5');

try {
    $path->addStep('C', 'Edge_6'); // C is already on the path
} catch (Exception $e) {
    echo $e->getMessage() . "\n"; // You can't Repeat Vertex!
}

$path->addStep('D', 'Edge_2');
$path->finish();

echo $path->getVertexPath(); // A-C-B-D
```

See [Building Walks Manually](/traversals/building-walks) for everything `addStep()` checks.
