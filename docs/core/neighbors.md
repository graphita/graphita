# Neighbors & Degree

[[toc]]

## Introduction

Two vertices are *neighbors* when an edge connects them. Graphita's `Graph` class answers neighbor questions directly, and because it tracks each vertex's edges, the answers do not require scanning the whole graph.

Direction matters. For a directed edge from `A` to `B`, `B` is an *outgoing* neighbor of `A` and `A` is an *incoming* neighbor of `B`. An undirected edge makes each end both an incoming and an outgoing neighbor of the other.

The examples on this page use this small graph:

```php
use Graphita\Graphita\Graph;

$graph = new Graph();
foreach (['London', 'Paris', 'Brussels'] as $city) {
    $graph->createVertex($city);
}

$graph->createDirectedEdge('London', 'Paris');       // a one-way flight
$graph->createUndirectedEdge('Paris', 'Brussels');   // a two-way train
```

## Querying Neighbors

Each query comes in three flavors: all neighbors, incoming neighbors, and outgoing neighbors. They return arrays of `Vertex` objects keyed by vertex ID, without duplicates:

```php
echo implode(', ', array_keys($graph->getNeighbors('Paris')));         // London, Brussels
echo implode(', ', array_keys($graph->getIncomingNeighbors('Paris'))); // London, Brussels
echo implode(', ', array_keys($graph->getOutgoingNeighbors('Paris'))); // Brussels
```

`getNeighbors()` ignores direction. Parallel edges do not produce duplicate entries, because the results are keyed by vertex ID.

## Checking for a Neighbor

When you only need a yes or no, use the `has` methods:

```php
var_dump($graph->hasNeighbor('London', 'Paris'));         // bool(true)
var_dump($graph->hasOutgoingNeighbor('Paris', 'London')); // bool(false)
var_dump($graph->hasIncomingNeighbor('Paris', 'London')); // bool(true)
```

## Counting Neighbors

The `count` methods return the number of *distinct* neighbors:

```php
echo $graph->countNeighbors('Paris');         // 2
echo $graph->countIncomingNeighbors('Paris'); // 2
echo $graph->countOutgoingNeighbors('Paris'); // 1
```

## Degree

In graph theory the *degree* of a vertex is the number of edges attached to it. Graphita gives you two related numbers:

- `Vertex::countEdges()` counts edges, so parallel edges count separately. It is the closest thing to the textbook degree.
- `Graph::countNeighbors()` counts distinct neighboring vertices.

```php
$graph->createDirectedEdge('London', 'Paris'); // a second, parallel flight

echo $graph->getVertex('Paris')->countEdges(); // 3
echo $graph->countNeighbors('Paris');          // 2
```

To get an in-degree or out-degree, count the IDs from the vertex. Remember that undirected edges are listed separately from directed ones:

```php
$paris = $graph->getVertex('Paris');

echo count($paris->getIncomingEdgeIds());   // 2
echo count($paris->getOutgoingEdgeIds());   // 0
echo count($paris->getUndirectedEdgeIds()); // 1
```

## Self-Loops

A self-loop behaves a little differently depending on its kind. A *directed* self-loop makes a vertex its own incoming and outgoing neighbor. An *undirected* self-loop, and `getNeighbors()` in general, never lists the vertex itself:

```php
$graph->createDirectedEdge('London', 'London');

echo implode(', ', array_keys($graph->getOutgoingNeighbors('London'))); // Paris, London
echo implode(', ', array_keys($graph->getNeighbors('London')));         // Paris
```

## Exceptions

Every method on this page throws an `OutOfBoundsException` if a vertex ID you pass does not exist in the graph.

## Available Methods

- [`getNeighbors()`](#getneighbors)
- [`getIncomingNeighbors()`](#getincomingneighbors)
- [`getOutgoingNeighbors()`](#getoutgoingneighbors)
- [`hasNeighbor()`](#hasneighbor)
- [`hasIncomingNeighbor()`](#hasincomingneighbor)
- [`hasOutgoingNeighbor()`](#hasoutgoingneighbor)
- [`countNeighbors()`](#countneighbors)
- [`countIncomingNeighbors()`](#countincomingneighbors)
- [`countOutgoingNeighbors()`](#countoutgoingneighbors)

All methods below belong to `Graph`.

### `getNeighbors()` {#getneighbors}

Every vertex joined to the given vertex by any edge, in either direction. The vertex itself is never included.

```php
public function getNeighbors(string $vertexId): array
```

### `getIncomingNeighbors()` {#getincomingneighbors}

Vertices with a directed edge into the given vertex, plus vertices joined by an undirected edge.

```php
public function getIncomingNeighbors(string $vertexId): array
```

### `getOutgoingNeighbors()` {#getoutgoingneighbors}

Vertices the given vertex has a directed edge to, plus vertices joined by an undirected edge. These are the vertices you can step to next, which is exactly what traversal algorithms use.

```php
public function getOutgoingNeighbors(string $vertexId): array
```

### `hasNeighbor()` {#hasneighbor}

```php
public function hasNeighbor(string $vertexId, string $neighborId): bool
```

### `hasIncomingNeighbor()` {#hasincomingneighbor}

```php
public function hasIncomingNeighbor(string $vertexId, string $neighborId): bool
```

### `hasOutgoingNeighbor()` {#hasoutgoingneighbor}

```php
public function hasOutgoingNeighbor(string $vertexId, string $neighborId): bool
```

### `countNeighbors()` {#countneighbors}

```php
public function countNeighbors(string $vertexId): int
```

### `countIncomingNeighbors()` {#countincomingneighbors}

```php
public function countIncomingNeighbors(string $vertexId): int
```

### `countOutgoingNeighbors()` {#countoutgoingneighbors}

```php
public function countOutgoingNeighbors(string $vertexId): int
```
