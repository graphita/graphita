# Topological Sorting

[[toc]]

## Introduction

Many problems come with the rule "this must happen before that": install PHP before Composer, compile a library before the program that uses it, take Calculus I before Calculus II. If you draw each rule as a directed edge, you get a graph. A **topological sort** is a list of all its vertices in an order that respects every edge.

Graphita provides `TopologicalSortAlgorithm` for this. It works on directed graphs that contain no cycles (called DAGs). It returns the vertex IDs as a plain array.

## Basic Usage

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\TopologicalSortAlgorithm;

$tasks = new Graph();
foreach (['php', 'composer', 'graphita', 'tests'] as $task) {
    $tasks->createVertex($task);
}

// An edge from X to Y means "X must come before Y"
$tasks->createDirectedEdge('php', 'composer');
$tasks->createDirectedEdge('composer', 'graphita');
$tasks->createDirectedEdge('graphita', 'tests');
$tasks->createDirectedEdge('php', 'tests');

$sort = new TopologicalSortAlgorithm($tasks);
$sort->calculate();

echo implode(' -> ', $sort->getResults());
// php -> composer -> graphita -> tests
```

Often more than one order is valid. The result is deterministic for a given graph, but when two vertices could go in either order, do not depend on which one comes first.

## Circular Dependencies

If tasks depend on each other in a circle, no valid order exists, and `calculate()` throws a `LogicException`. This makes the algorithm handy as a cycle check:

```php
$tasks->createDirectedEdge('tests', 'php'); // now tests must come before php, too

try {
    (new TopologicalSortAlgorithm($tasks))->calculate();
} catch (LogicException $e) {
    echo $e->getMessage();
    // Graph contains a cycle! Topological sort requires a Directed Acyclic Graph (DAG). You cannot resolve dependencies if they depend on each other.
}
```

If you need to know *which* vertices form the cycle, use a [`CycleFindingAlgorithm`](/algorithms/walk-finding).

::: warning
Undirected edges count as a connection in both directions, which is always a cycle. A graph with any undirected edge cannot be sorted, and `calculate()` will throw.
:::

## Edge Cases

An empty graph sorts to an empty array. Vertices with no edges are included in the output. Parallel edges do not change the result.

## Available Methods

### `calculate()` {#calculate}

Sorts the graph. Throws a `LogicException` if the graph contains a cycle. Returns the algorithm.

```php
public function calculate(): self
```

### `getResults()` {#getresults}

Returns the sorted vertex IDs. The list is empty before `calculate()`.

```php
public function getResults(): array
```

### `getGraph()` {#getgraph}

```php
public function getGraph(): Graph
```
