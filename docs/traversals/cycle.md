# Cycles

[[toc]]

## Introduction

A cycle is a closed path: a route that starts and ends on the same vertex and visits every other vertex at most once. It is a clean ring with no figure eights. Cycles show up wherever "going around in a circle" is meaningful: circular dependencies between modules, deadlocks between processes, and delivery loops that start and end at the same hub.

In Graphita a cycle is an instance of `Graphita\Graphita\Walks\Cycle`, which extends [`Walk`](/traversals/walk).

## The Rules

| Repeat vertices | Repeat edges | Closed |
|:---:|:---:|:---:|
| No (the start is also the end) | No | Yes |

A cycle must use at least one edge. A directed self-loop is a cycle of length one, and `A-B-A` over two parallel or opposite edges is a cycle of length two.

## Finding Cycles

`CycleFindingAlgorithm` finds every cycle through a vertex. Give it the same vertex as both source and destination:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;

$graph = new Graph();
foreach (['A', 'B', 'C'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('A', 'B')->setWeight(1);
$graph->createDirectedEdge('B', 'C')->setWeight(2);
$graph->createDirectedEdge('C', 'A')->setWeight(3);
$graph->createDirectedEdge('B', 'A')->setWeight(4);

$finder = new CycleFindingAlgorithm($graph);
$finder->setSource('A')->setDestination('A')->calculate();
$finder->calculateTotalWeight();

foreach ($finder->getResults() as $cycle) {
    echo $cycle->getVertexPath() . ' = ' . $cycle->getTotalWeight() . "\n";
}
// A-B-A = 5
// A-B-C-A = 6
```

Since a cycle cannot repeat vertices, the search always ends on its own and you do not need a step limit. You may still set `setMinSteps()`, `setMaxSteps()`, or `setSteps()` to restrict the length of the cycles you want:

```php
$triangles = new CycleFindingAlgorithm($graph);
$triangles->setSource('A')->setDestination('A')->setSteps(3)->calculate();

echo $triangles->getResults()[0]->getVertexPath(); // A-B-C-A
```

### Several Starting Points

To find the cycles through several vertices at once, pass equally long lists of sources and destinations. The pairs are matched by position, and each pair must name the same vertex:

```php
$all = new CycleFindingAlgorithm($graph);
$all->setSources(['A', 'B'])->setDestinations(['A', 'B'])->calculate();

echo $all->countResults(); // 4
```

Each cycle is found once per vertex it passes through, so the triangle appears as both `A-B-C-A` and `B-C-A-B`, and the two-vertex cycle as both `A-B-A` and `B-A-B`. If you only want one rotation of each cycle, deduplicate them yourself, for example by sorting the vertex IDs.

## Building a Cycle by Hand

```php
use Graphita\Graphita\Walks\Cycle;

$cycle = new Cycle($graph);
$cycle->start('A');
$cycle->addStep('B', 'Edge_1');
$cycle->addStep('C', 'Edge_2');

$cycle->addStep('A', 'Edge_3'); // closing the ring is allowed
$cycle->finish();

echo $cycle->getVertexPath(); // A-B-C-A
```

Trying to revisit a vertex in the middle of the ring throws `You can't Repeat Vertex!`. Only the starting vertex may be revisited, and only to close the loop. See [Building Walks Manually](/traversals/building-walks).
