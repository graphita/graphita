# Error Handling

[[toc]]

## Introduction

Graphita is strict. When you ask for something that cannot be done, such as connecting a vertex that does not exist, asking for a route between a vertex and itself, or sorting a graph that has a circular dependency, it throws an exception instead of returning a half-right answer. This page lists every exception the library throws and when, so you can decide which ones to catch.

All exceptions are standard PHP exceptions. Graphita does not define its own exception classes in 2.x, which means you can catch them with the built-in types:

```php
use Graphita\Graphita\Graph;

$graph = new Graph();

try {
    $graph->createDirectedEdge('A', 'B');
} catch (OutOfBoundsException $e) {
    echo $e->getMessage(); // Source and Destination Vertices must exist in the graph.
}
```

## Exception Types

| Exception | Meaning in Graphita |
|---|---|
| `OutOfBoundsException` | You referred to a vertex or an edge that is not in the graph. |
| `LogicException` | You configured something impossible: a duplicate vertex, a bad step limit, mismatched endpoints, or a graph that has no valid answer (a negative cycle, a dependency cycle). |
| `Exception` | A walk you are building by hand broke its rules. |

Note that `LogicException` and `OutOfBoundsException` both extend `Exception`, so `catch (Exception $e)` handles everything on this page. Prefer catching the specific type when you can.

## `OutOfBoundsException`

| Where | Message |
|---|---|
| `Graph::getVertex()` | `Vertex [id] does not exist in the graph.` |
| `Graph::getEdge()` | `Edge [id] does not exist in the graph.` |
| `Graph::createDirectedEdge()` | `Source and Destination Vertices must exist in the graph.` |
| `Graph::createUndirectedEdge()` | `Both Vertices must exist in the graph.` |
| Every neighbor method, `getOutgoingEdgesTo()`, `getIncomingEdgesFrom()` | `Vertex [id] does not exist in the graph.` |
| `calculateTotalWeight()` on an algorithm or a walk, after a walk's edge was removed | `Edge [id] does not exist in the graph.` |

Use `hasVertex()` and `hasEdge()` when you would rather check than catch. Graphita does not return `null` for a missing vertex or edge.

## `LogicException`

### In the Graph

| Where | Message |
|---|---|
| `Graph::createVertex()` | `Vertex [id] already exists!` |

### In the Finding Algorithms

These apply to `WalkFindingAlgorithm` and its subclasses. See [Finding Walks & Cycles](/algorithms/walk-finding).

| Where | Message |
|---|---|
| `addSource()`, `setSource()`, `setSources()` | `Source Vertex [id] must exist in Graph!` |
| `addDestination()`, `setDestination()`, `setDestinations()` | `Destination Vertex [id] must exist in Graph!` |
| `setSteps()` | `Steps must be a positive integer equal to or greater than 1!` |
| `setMinSteps()` | `Min Steps must be a positive integer equal to or greater than 1!` |
| `setMinSteps()` | `Min Steps must be less than or equal to Max Steps!` |
| `setMaxSteps()` | `Max Steps must be a positive integer equal to or greater than 1!` |
| `setMaxSteps()` | `Max Steps must be equal to or greater than Min Steps!` |
| `calculate()` | `Sources must be set before calculating!` |
| `calculate()` | `Destinations must be set before calculating!` |
| `calculate()` | `The number of sources must exactly match the number of destinations!` |
| `calculate()`, circuits and cycles | `For loop traversals, the source and destination MUST be identical.` |
| `calculate()`, walks, trails, paths | `For non-loop traversals, the source and destination CANNOT be identical.` |
| `calculate()`, walks, trails, circuits | `Traversals that allow repeating elements (Walk/Trail/Circuit) must have a strictly defined setMaxSteps() or setSteps() limit to prevent mathematically infinite loops.` |

### In the Shortest-Path Algorithms

For `BreadthFirstSearchAlgorithm`, `DijkstraAlgorithm`, `BellmanFordAlgorithm`, and `AStarAlgorithm`. See [Shortest Paths](/algorithms/shortest-path).

| Where | Message |
|---|---|
| `addSource()` and the other source setters | `Source Vertex [id] must exist in Graph!` |
| `addDestination()` and the other destination setters | `Destination Vertex [id] must exist in Graph!` |
| `calculate()` | `Sources and Destinations must be set before calculating!` |
| `calculate()` | `The number of sources must exactly match the number of destinations!` |
| `calculate()` | `For non-loop traversals, the source and destination CANNOT be identical.` |
| `BellmanFordAlgorithm::calculate()` | `Graph contains a negative-weight cycle! A shortest path cannot be mathematically determined.` |

### In Topological Sorting

`TopologicalSortAlgorithm::calculate()` throws `Graph contains a cycle! Topological sort requires a Directed Acyclic Graph (DAG). You cannot resolve dependencies if they depend on each other.` See [Topological Sorting](/algorithms/topological-sorting).

### In Walks

`Walk::addStep()` throws a `LogicException` with `Vertices must be in the same Graph!` or `Edges must be in the same Graph!` when the vertex or the edge is not in the walk's graph.

## `Exception`

These come from building a walk by hand and from reading a walk that has not started. The full table is on [Building Walks Manually](/traversals/building-walks#exceptions).

## Missing Results Are Not Errors

In the 2.x series, an algorithm that finds nothing does not throw. It returns an empty list, or `null` from the single-result getters:

| Call | When nothing was found |
|---|---|
| `getResults()` | `[]` |
| `countResults()` | `0` |
| `getShortestResult()`, `getLongestResult()` | `null` |
| `KruskalAlgorithm::getResultGraph()` before `calculate()` | `null` |

Always check for `null` before you use a single result:

```php
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$graph = new Graph();
$graph->createVertex('A');
$graph->createVertex('B'); // not connected to A

$dijkstra = new DijkstraAlgorithm($graph);
$dijkstra->setSource('A')->setDestination('B')->calculate();

$route = $dijkstra->getShortestResult();

if ($route === null) {
    echo 'No route found'; // No route found
}
```

## Handling Errors in Practice

A few rules of thumb:

- **Validate input at the edge of your system.** If a user supplies vertex IDs, call `hasVertex()` first, or catch the `LogicException` the algorithm throws.
- **Treat `LogicException` from `calculate()` as a configuration bug** in most cases, and fix the code. The exceptions are `BellmanFordAlgorithm` (a negative cycle) and `TopologicalSortAlgorithm` (a dependency cycle), which depend on your *data* and are worth catching and reporting.
- **Catch `OutOfBoundsException` around `calculateTotalWeight()`** if your graph's edges can be removed after a search, and re-run the search when it happens.
