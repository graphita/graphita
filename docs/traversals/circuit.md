# Circuits

[[toc]]

## Introduction

A circuit is a closed trail: a route that starts and ends on the same vertex and never uses an edge twice. It may pass through other vertices (including the start) more than once, so a circuit can look like a figure eight. Circuits are what you want for a postal round, a garbage collection loop, or any tour that must come home without retracing a road.

In Graphita a circuit is an instance of `Graphita\Graphita\Walks\Circuit`, which extends [`Walk`](/traversals/walk).

## The Rules

| Repeat vertices | Repeat edges | Closed |
|:---:|:---:|:---:|
| Yes | No | Yes |

A circuit must use at least one edge. If you want a loop that also never repeats a vertex, see [Cycles](/traversals/cycle).

## Finding Circuits

Imagine a depot with two round trips: one to `A` and back, and one to `B` and back.

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\CircuitFindingAlgorithm;

$graph = new Graph();
foreach (['Depot', 'A', 'B'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('Depot', 'A'); // Edge_1
$graph->createDirectedEdge('A', 'Depot'); // Edge_2
$graph->createDirectedEdge('Depot', 'B'); // Edge_3
$graph->createDirectedEdge('B', 'Depot'); // Edge_4

$finder = new CircuitFindingAlgorithm($graph);
$finder->setSource('Depot')->setDestination('Depot')->setMaxSteps(4)->calculate();

foreach ($finder->getResults() as $circuit) {
    echo $circuit->getVertexPath() . "\n";
}
// Depot-A-Depot
// Depot-A-Depot-B-Depot
// Depot-B-Depot
// Depot-B-Depot-A-Depot
```

The two four-edge circuits visit `Depot` three times. They are valid circuits because no *edge* is repeated. A cycle finder over the same graph would find only the two short ones.

For a loop, the source and the destination **must be the same vertex**. Anything else throws a `LogicException`. Circuits may revisit vertices, so you must also set `setMaxSteps()` or `setSteps()`. See [Finding Walks & Cycles](/algorithms/walk-finding#step-limits).

## Building a Circuit by Hand

```php
use Graphita\Graphita\Walks\Circuit;

$circuit = new Circuit($graph);
$circuit->start('Depot');
$circuit->addStep('A', 'Edge_1');
$circuit->addStep('Depot', 'Edge_2');
$circuit->addStep('B', 'Edge_3');
$circuit->addStep('Depot', 'Edge_4');
$circuit->finish();

echo $circuit->getVertexPath(); // Depot-A-Depot-B-Depot
```

`finish()` checks that the first and last vertices are equal and that at least one edge was used. See [Building Walks Manually](/traversals/building-walks).
