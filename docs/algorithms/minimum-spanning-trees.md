# Minimum Spanning Trees

[[toc]]

## Introduction

Suppose you are laying fiber-optic cable between offices. Every pair of offices has a cost for the cable that would join them, and you want every office connected at the lowest total cost, with no redundant links. The cheapest such set of links is a **minimum spanning tree**.

Graphita implements Kruskal's algorithm in `KruskalAlgorithm`. It sorts the edges by weight and keeps each one that does not close a loop. Instead of returning routes, it returns a new `Graph` that contains all the original vertices and only the edges it chose.

## Basic Usage

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\KruskalAlgorithm;

$offices = new Graph(['name' => 'Fiber plan']);
foreach (['HQ', 'North', 'South', 'East'] as $office) {
    $offices->createVertex($office);
}

$offices->createUndirectedEdge('HQ', 'North')->setWeight(4);
$offices->createUndirectedEdge('HQ', 'South')->setWeight(1);
$offices->createUndirectedEdge('North', 'South')->setWeight(2);
$offices->createUndirectedEdge('South', 'East')->setWeight(7);
$offices->createUndirectedEdge('North', 'East')->setWeight(5);

$kruskal = new KruskalAlgorithm($offices);
$kruskal->calculate();

$tree = $kruskal->getResultGraph();

echo $offices->countEdges() . ' links on offer, ' . $tree->countEdges() . " cables\n";
// 5 links on offer, 3 cables

$total = 0;
foreach ($tree->getEdges() as $edge) {
    echo implode(' - ', $edge->getEndpointIds()) . ' (' . $edge->getWeight() . ")\n";
    $total += $edge->getWeight();
}
// HQ - South (1)
// North - South (2)
// North - East (5)

echo 'Total: ' . $total; // Total: 8
```

A tree over `n` vertices always has `n - 1` edges. Here we kept three of the five links for a total of 8.

## What the Result Contains

The result graph is a **new** graph. Your original is never modified. It contains:

- every vertex of the original, with its attributes,
- the chosen edges, recreated as the same kind (directed or undirected) with the same weight and attributes,
- the original graph's attributes.

Edge IDs in the result are generated afresh, in the order the edges were chosen, so they do not match the IDs in the original graph. If you need to relate them, store the original ID as an edge attribute before you run the algorithm.

```php
echo $tree->getAttribute('name');                      // Fiber plan
echo implode(', ', array_keys($tree->getEdges()));     // Edge_1, Edge_2, Edge_3
```

## Disconnected Graphs

If the graph is not connected, no tree can span it. Kruskal's algorithm then produces a *minimum spanning forest*: the cheapest tree for each connected piece.

```php
$offices->createVertex('Remote'); // no links at all

$forest = new KruskalAlgorithm($offices);
$forest->calculate();

echo $forest->getResultGraph()->countVertices(); // 5
echo $forest->getResultGraph()->countEdges();    // 3
```

## Things to Know

- **Direction is ignored.** The algorithm treats a directed edge as a plain link between its two endpoints, and it keeps its direction in the result. A true minimum spanning arborescence for directed graphs is a different problem, and Graphita does not solve it.
- **Self-loops are never chosen.** They would close a loop by definition.
- **Ties** between equal weights may be resolved either way, so two equally cheap trees can exist. Do not depend on which one you get.
- **Before `calculate()`**, `getResultGraph()` returns `null`.
- An empty graph produces an empty graph.

## Available Methods

### `calculate()` {#calculate}

Computes the spanning tree (or forest) and stores the result. Returns the algorithm.

```php
public function calculate(): self
```

### `getResultGraph()` {#getresultgraph}

Returns the resulting `Graph`, or `null` if `calculate()` has not been called.

```php
public function getResultGraph(): ?Graph
```

### `getGraph()` {#getgraph}

Returns the graph the algorithm was given.

```php
public function getGraph(): Graph
```
