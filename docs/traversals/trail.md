# Trails

[[toc]]

## Introduction

A trail is a walk that never uses the same edge twice, although it may pass through the same vertex more than once. Think of a delivery van that has to cross a central depot several times but never drives down the same one-way street again.

In Graphita a trail is an instance of `Graphita\Graphita\Walks\Trail`, which extends [`Walk`](/traversals/walk), so all the reading methods you know are available. You will usually get trails from the `TrailFindingAlgorithm`.

## The Rules

| Repeat vertices | Repeat edges | Closed |
|:---:|:---:|:---:|
| Yes | No | No |

A trail must end on a different vertex than it started on. For a closed route that never reuses an edge, see [Circuits](/traversals/circuit).

## Finding Trails

This graph has a hub with a side trip to `X` and back. The stores `S` and `T` sit on either side:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\TrailFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;

$graph = new Graph();
foreach (['S', 'Hub', 'X', 'T'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('S', 'Hub');
$graph->createDirectedEdge('Hub', 'X');
$graph->createDirectedEdge('X', 'Hub');
$graph->createDirectedEdge('Hub', 'T');

$trails = new TrailFindingAlgorithm($graph);
$trails->setSource('S')->setDestination('T')->setMaxSteps(5)->calculate();

foreach ($trails->getResults() as $trail) {
    echo $trail->getVertexPath() . "\n";
}
// S-Hub-X-Hub-T
// S-Hub-T
```

The first trail goes through `Hub` twice, using a different edge each time, which a trail permits. A [path](/traversals/path) could not do that, so a `PathFindingAlgorithm` over the same graph finds only the second route:

```php
$paths = new PathFindingAlgorithm($graph);
$paths->setSource('S')->setDestination('T')->calculate();

echo $paths->countResults(); // 1
```

::: warning
Because a trail may revisit vertices, `TrailFindingAlgorithm` must be given `setMaxSteps()` or `setSteps()`. Otherwise `calculate()` throws a `LogicException`. See [Finding Walks & Cycles](/algorithms/walk-finding#step-limits).
:::

## Building a Trail by Hand

You may also construct a trail step by step. A `Trail` rejects any step that would reuse an edge:

```php
use Graphita\Graphita\Walks\Trail;

$trail = new Trail($graph);
$trail->start('S');
$trail->addStep('Hub', 'Edge_1');
$trail->addStep('X', 'Edge_2');
$trail->addStep('Hub', 'Edge_3'); // Hub again, through a different edge: fine

try {
    $trail->addStep('X', 'Edge_2'); // Edge_2 was already used
} catch (Exception $e) {
    echo $e->getMessage(); // You can't Repeat Edge!
}

$trail->addStep('T', 'Edge_4');
$trail->finish();

echo $trail->getVertexPath(); // S-Hub-X-Hub-T
```

The details of `start()`, `addStep()`, and `finish()` are covered in [Building Walks Manually](/traversals/building-walks).
