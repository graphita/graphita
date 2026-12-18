# Walks

[[toc]]

## Introduction

A walk is the most general kind of route through a graph: a sequence of vertices in which every vertex is connected to the next by an edge. A walk may pass through the same vertex or the same edge as many times as it likes. Every other traversal type in Graphita (trails, paths, circuits, and cycles) is a walk with extra rules, and each of those classes extends `Walk`. That means everything on this page applies to all of them.

You will normally receive walks from an [algorithm](/algorithms/walk-finding), but you can also [build them by hand](/traversals/building-walks).

## Getting a Walk

Let's use a small graph with a round trip between `A` and `B`, and a one-way road on to `C`:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;

$graph = new Graph();
foreach (['A', 'B', 'C'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('A', 'B')->setWeight(2); // Edge_1
$graph->createDirectedEdge('B', 'A')->setWeight(3); // Edge_2
$graph->createDirectedEdge('B', 'C')->setWeight(4); // Edge_3

$finder = new WalkFindingAlgorithm($graph);
$finder->setSource('A')->setDestination('C')->setMaxSteps(4)->calculate();

echo $finder->countResults(); // 2
```

Because a walk can bounce between `A` and `B` forever, a finder that allows repetition needs a step limit. Here we allowed at most four edges and found two walks: the direct one, and one that makes a round trip first.

## Reading a Walk

A walk records the IDs of its vertices and edges in order. Take the longer of the two:

```php
$walk = $finder->getLongestResult();

print_r($walk->getVertices());
// ['A', 'B', 'A', 'B', 'C']

print_r($walk->getEdges());
// ['Edge_1', 'Edge_2', 'Edge_1', 'Edge_3']

echo $walk->getVertexPath(); // A-B-A-B-C
```

`getSteps()` interleaves the two lists so you can read the route from start to finish:

```php
echo implode(' ', $walk->getSteps());
// A Edge_1 B Edge_2 A Edge_1 B Edge_3 C
```

You can also ask about the ends of the walk and its size:

```php
echo $walk->getFirstStep();   // A
echo $walk->getLastStep();    // C
echo $walk->countVertices();  // 5
echo $walk->countEdges();     // 4
echo $walk->countSteps();     // 9
```

Despite their names, `getFirstStep()` and `getLastStep()` return the first and last *vertex* IDs. `countSteps()` counts vertices and edges together, so it is always one less than twice the number of vertices.

## Total Weight

A walk adds up the weights of its edges as it is built. A repeated edge counts every time it is used:

```php
echo $walk->getTotalWeight(); // 11  (2 + 3 + 2 + 4)
```

That total is a snapshot taken when the walk was created. If you later change an edge weight, ask the algorithm to refresh every walk it found. See [Recalculating Weights](/algorithms/walk-finding#recalculating-weights).

## Inspecting the Rules

Each walk type declares what it allows. You can read the rules from any walk object:

```php
var_dump($walk->canRepeatVertices()); // bool(true)
var_dump($walk->canRepeatEdges());    // bool(true)
var_dump($walk->isLoop());            // bool(false)
```

See [Core Concepts](/guide/core-concepts#walks-trails-paths-circuits-and-cycles) for how the five types differ.

## Available Methods

- [`getGraph()`](#getgraph)
- [`getVertices()`](#getvertices)
- [`getEdges()`](#getedges)
- [`getSteps()`](#getsteps)
- [`getVertexPath()`](#getvertexpath)
- [`getFirstStep()`](#getfirststep)
- [`getLastStep()`](#getlaststep)
- [`countVertices()`](#countvertices)
- [`countEdges()`](#countedges)
- [`countSteps()`](#countsteps)
- [`getTotalWeight()`](#gettotalweight)
- [`calculateTotalWeight()`](#calculatetotalweight)
- [`canRepeatVertices()`, `canRepeatEdges()`, `isLoop()`](#rules)
- [`isStarted()`, `isFinished()`](#state)
- [`start()`, `addStep()`, `finish()`](#building)

### `getGraph()` {#getgraph}

Returns the `Graph` the walk belongs to.

```php
public function getGraph(): Graph
```

### `getVertices()` {#getvertices}

Returns the vertex IDs in order. The list is empty for a walk that has not started.

```php
public function getVertices(): array
```

### `getEdges()` {#getedges}

Returns the edge IDs in order. A walk that visits `n` vertices has `n - 1` edges.

```php
public function getEdges(): array
```

### `getSteps()` {#getsteps}

Returns vertex IDs and edge IDs interleaved: `[vertex, edge, vertex, edge, ..., vertex]`.

```php
public function getSteps(): array
```

### `getVertexPath()` {#getvertexpath}

Returns the vertex IDs joined with `-`, which is convenient for logging and as an array key. The string is cached until the walk changes.

```php
public function getVertexPath(): string
```

::: warning
If your vertex IDs contain a hyphen, two different walks can produce the same path string. Compare `getVertices()` arrays when that matters.
:::

### `getFirstStep()` {#getfirststep}

Returns the ID of the first vertex. Throws an `Exception` with the message `Walk is not Started !` if the walk has not started.

```php
public function getFirstStep(): string
```

### `getLastStep()` {#getlaststep}

Returns the ID of the last vertex. Throws an `Exception` if the walk has not started.

```php
public function getLastStep(): string
```

### `countVertices()` {#countvertices}

```php
public function countVertices(): int
```

### `countEdges()` {#countedges}

This is the length of the walk in edges, and the number that `setSteps()`, `setMinSteps()`, and `setMaxSteps()` on a finder refer to.

```php
public function countEdges(): int
```

### `countSteps()` {#countsteps}

Counts vertices and edges together.

```php
public function countSteps(): int
```

### `getTotalWeight()` {#gettotalweight}

Returns the stored total weight.

```php
public function getTotalWeight(): float
```

### `calculateTotalWeight()` {#calculatetotalweight}

Recomputes the total from the current edge weights in the graph. When a walk came from an algorithm, prefer the algorithm's `calculateTotalWeight()`, which refreshes all of its walks in a single pass.

```php
public function calculateTotalWeight(): void
```

Throws an `OutOfBoundsException` if one of the walk's edges has been removed from the graph.

### Rules: `canRepeatVertices()`, `canRepeatEdges()`, `isLoop()` {#rules}

```php
public function canRepeatVertices(): bool
public function canRepeatEdges(): bool
public function isLoop(): bool
```

### State: `isStarted()`, `isFinished()` {#state}

```php
public function isStarted(): bool
public function isFinished(): bool
```

Walks returned by an algorithm are always started and finished.

### Building: `start()`, `addStep()`, `finish()` {#building}

These construct a walk by hand. See [Building Walks Manually](/traversals/building-walks).
