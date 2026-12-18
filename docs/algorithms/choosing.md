# Choosing an Algorithm

[[toc]]

## Introduction

Graphita has eleven algorithms, and each solves a different question. Picking the right one is mostly a matter of asking what kind of answer you want: one best route, every possible route, or a property of the whole graph. This page helps you decide.

## What Do You Need?

| If you need... | Use | Returns |
|---|---|---|
| The cheapest route between two vertices (weights are zero or positive) | [`DijkstraAlgorithm`](/algorithms/shortest-path#dijkstra) | One `Path` |
| The route with the fewest edges | [`BreadthFirstSearchAlgorithm`](/algorithms/shortest-path#breadth-first-search) | One `Path` |
| The cheapest route when some weights are negative, or to detect a negative cycle | [`BellmanFordAlgorithm`](/algorithms/shortest-path#bellman-ford) | One `Path` |
| The cheapest route, guided by an estimate of the remaining distance | [`AStarAlgorithm`](/algorithms/shortest-path#a-star) | One `Path` |
| Every route between two vertices that never repeats a vertex | [`PathFindingAlgorithm`](/algorithms/walk-finding) | Many `Path`s |
| Every route that may revisit vertices but not edges | [`TrailFindingAlgorithm`](/algorithms/walk-finding) | Many `Trail`s |
| Every route with no restrictions, up to a length limit | [`WalkFindingAlgorithm`](/algorithms/walk-finding) | Many `Walk`s |
| Every loop through a vertex that never repeats a vertex | [`CycleFindingAlgorithm`](/algorithms/walk-finding) | Many `Cycle`s |
| Every closed route through a vertex that never repeats an edge | [`CircuitFindingAlgorithm`](/algorithms/walk-finding) | Many `Circuit`s |
| The cheapest set of edges connecting every vertex | [`KruskalAlgorithm`](/algorithms/minimum-spanning-trees) | A new `Graph` |
| An order that respects "A before B" dependencies | [`TopologicalSortAlgorithm`](/algorithms/topological-sorting) | An array of vertex IDs |

## Route Between Two Vertices

When you want a single best route, prefer a shortest-path algorithm. They stop as soon as they have the answer, while the exhaustive finders enumerate every route, and the number of routes can be enormous.

1. **Are all weights equal, or do you only care about hops?** Use breadth-first search.
2. **Can any weight be negative?** Use Bellman-Ford.
3. **Do you have a good estimate of the remaining distance, such as straight-line distance on a map?** Use A*.
4. **Otherwise,** use Dijkstra.

Because the shortest-path algorithms share one API, switching between them is a one-line change:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\BreadthFirstSearchAlgorithm;
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$graph = new Graph();
foreach (['A', 'B', 'C'] as $id) {
    $graph->createVertex($id);
}
$graph->createDirectedEdge('A', 'C')->setWeight(10);
$graph->createDirectedEdge('A', 'B')->setWeight(1);
$graph->createDirectedEdge('B', 'C')->setWeight(1);

foreach ([BreadthFirstSearchAlgorithm::class, DijkstraAlgorithm::class] as $class) {
    $algorithm = new $class($graph);
    $algorithm->setSource('A')->setDestination('C')->calculate();

    echo $class . ': ' . $algorithm->getShortestResult()->getVertexPath() . "\n";
}
// Graphita\Graphita\Algorithms\BreadthFirstSearchAlgorithm: A-C
// Graphita\Graphita\Algorithms\DijkstraAlgorithm: A-B-C
```

## Every Route Between Two Vertices

The finders differ only in what they let a route repeat. Start from the strictest one that fits your problem, because stricter rules mean fewer results and a faster search. See the table in [Core Concepts](/guide/core-concepts#walks-trails-paths-circuits-and-cycles).

- Use **paths** for "all the ways to get there" in the everyday sense.
- Use **trails** when passing through the same hub twice is fine, but reusing a road is not.
- Use **walks** only when you really need unrestricted movement, and always keep the step limit small.
- Use **cycles** and **circuits** for loops. Delivery loops and circular-dependency reports are typical uses.

## Whole-Graph Questions

Minimum spanning trees and topological sorting do not take a source or a destination. They look at the entire graph.

## Complexity at a Glance

*V* is the number of vertices and *E* the number of edges.

| Algorithm | Cost | Notes |
|---|---|---|
| Breadth-first search | roughly *V + E* | Grows about linearly with the size of the graph |
| Dijkstra | about *V² + E* | Scans for the next closest vertex, which suits graphs of up to a few thousand vertices |
| A* | about *V² + E* in the worst case | Often explores far fewer vertices with a good heuristic |
| Bellman-Ford | up to *V × E* | Stops early when a pass changes nothing |
| Kruskal | about *E log E* | Dominated by sorting the edges |
| Topological sort | roughly *V + E* | Grows about linearly with the size of the graph |
| Path, trail, walk, circuit, cycle finders | Exponential in the worst case | Grows with the number of routes. See [Performance](/digging-deeper/performance) |

These are the costs of the algorithms as implemented in Graphita, and they describe the shape of the growth rather than exact timings.
