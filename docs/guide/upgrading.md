# Upgrade Guide

[[toc]]

## Upgrading From 2.2 to 2.3 {#upgrading-from-2-2-to-2-3}

*Estimated upgrade time: a minute.*

Version 2.3 does not break the public API, and the serialization format is unchanged, so 2.2 and 2.3 can share cached blobs. Update your constraint and run your tests:

```bash
composer require graphita/graphita:^2.3
```

If you know which edges changed, you may want to replace `calculateTotalWeight()` with [`updateTotalWeightForEdges()`](/algorithms/walk-finding#updating-only-what-changed).

## Upgrading From 2.1 to 2.2 {#upgrading-from-2-1-to-2-2}

*Estimated upgrade time: a few minutes.*

Version 2.2 does not break the public API. Update your constraint and run your tests:

```bash
composer require graphita/graphita:^2.2
```

There are three things to review.

### Cached Blobs

Algorithms and walks serialized by 2.1 or earlier still load in 2.2. But blobs written by 2.2 **cannot be read by 2.1 or earlier**. This matters in two situations:

- If you run old and new code side by side, for example during a rolling deploy that shares a cache, the old code will fail to read blobs the new code wrote. Give the new version its own cache keys.
- If you roll back, flush the cached serialized algorithms first.

### Sorting Is Now Lazy

`$algo->calculateTotalWeight()` recomputes every total as before, but it no longer sorts immediately. The order is applied when you call `getResults()` or `sortResults()`. `getShortestResult()` and `getLongestResult()` give the same answers without needing a sort, and `countResults()` never sorts. Code that reads results through these methods needs no change.

### Custom Serialization Code

If you subclass `Walk` or `WalkFindingAlgorithm`, your own properties are still serialized, and `__wakeup()` and `__sleep()` on your subclass are still honoured. The old `__wakeup()` on the algorithm, which shared ID strings between walks, is gone, because the new format does that on its own.

If you inspect or edit the *text* of `serialize()` output yourself, or rely on property names inside it, that format has changed. Use `unserialize()` instead.

### What Is New

You may want to adopt:

- [`getResultsWithTotalWeightAbove()`](/algorithms/walk-finding#filtering-by-weight) to filter walks by weight without sorting.
- The [hot-path pattern](/digging-deeper/performance#structure-your-code-for-the-hot-path): search once, then refresh weights with `calculateTotalWeight()`.

## Upgrading From 1.x to 2.x {#upgrading-from-1-x-to-2-x}

*Estimated upgrade time: an hour or two, depending on how much code touches Graphita.*

Version 2.0 was a rewrite. The code that builds graphs and calls algorithms changes in a handful of mechanical ways.

### 1. Pass String IDs, Not Objects

In 1.x you passed `Vertex` objects around. In 2.x you pass the vertex IDs, and the graph looks the objects up for you:

```diff
- $edge = $graph->createDirectedEdge($vertexA, $vertexB);
- $algorithm->addSource($vertexA);
+ $edge = $graph->createDirectedEdge('A', 'B');
+ $algorithm->addSource('A');
```

Vertex IDs are now always strings.

### 2. No More Pass-By-Reference

The 1.x constructors took the graph by reference (`Graph &$graph`). 2.x uses ordinary object handling, so you pass the graph normally.

### 3. Walk Classes Moved

The walk classes moved into their own namespace:

| 1.x | 2.x |
|---|---|
| `Graphita\Graphita\Walk` | `Graphita\Graphita\Walks\Walk` |
| `Graphita\Graphita\Trail` | `Graphita\Graphita\Walks\Trail` |
| `Graphita\Graphita\Path` | `Graphita\Graphita\Walks\Path` |
| `Graphita\Graphita\Circuit` | `Graphita\Graphita\Walks\Circuit` |
| `Graphita\Graphita\Cycle` | `Graphita\Graphita\Walks\Cycle` |

### 4. Walks Return IDs

`Walk::getFirstStep()` and `getLastStep()` used to return `Vertex` objects and now return vertex IDs. `getVertices()` and `getEdges()` return arrays of IDs as well. `start()`, `addStep()`, and `finish()` take IDs.

### 5. Missing Elements Throw

`Graph::getVertex()` used to return `null` for an unknown ID. It now throws an `OutOfBoundsException`, and so does `getEdge()`. Use `hasVertex()` and `hasEdge()` to check first. Creating a vertex with an ID that exists throws a `LogicException`.

### 6. Neighbor Queries Live on the Graph

Neighbor and edge lookups that used to be methods on `Vertex` are now methods on `Graph` that take a vertex ID: `getNeighbors($id)`, `getIncomingNeighbors($id)`, `getOutgoingNeighbors($id)`, and the matching `has` and `count` methods. See [Neighbors & Degree](/core/neighbors).

### 7. Weights Are Calculated Differently

Walks add up their weight as they are built. 1.x had `$algorithm->calculateTotalWeight(bool $sort = false)`. In 2.x, call `$algorithm->calculateTotalWeight()` to refresh the totals, and read `getResults()` for sorted results. See [Recalculating Weights](/algorithms/walk-finding#recalculating-weights).

### 8. Loop Searches Are Validated Up Front

Running a `CircuitFindingAlgorithm` or `CycleFindingAlgorithm` with a source and a destination that differ now throws a `LogicException` as soon as you call `calculate()`. Running a walk, trail, or path search with identical endpoints throws one too.

### 9. New Algorithms

2.x adds `BreadthFirstSearchAlgorithm`, `DijkstraAlgorithm`, `BellmanFordAlgorithm`, `AStarAlgorithm`, `KruskalAlgorithm`, and `TopologicalSortAlgorithm`. Nothing to change here, but see [Choosing an Algorithm](/algorithms/choosing).
