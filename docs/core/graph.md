# Graphs

[[toc]]

## Introduction

The `Graph` class is the heart of Graphita. It owns every vertex and edge in your network, hands out edge IDs, and keeps track of which vertices are connected so that lookups stay fast. You never construct `Vertex` or edge objects yourself. You ask the graph to create them for you.

```php
use Graphita\Graphita\Graph;

$graph = new Graph();
```

## Creating a Graph

A graph can carry [attributes](/core/attributes) of its own, which is a handy place to keep a name, a version, or the time you built it. Pass them to the constructor if you like:

```php
$graph = new Graph([
    'name' => 'Transport network',
    'built_at' => '2026-01-15',
]);

echo $graph->getAttribute('name'); // Transport network
```

## Adding Vertices

Use `createVertex()` to add a vertex. It takes a string ID, which must be unique within the graph, and an optional array of attributes. It returns the new `Vertex`:

```php
$london = $graph->createVertex('London', ['country' => 'UK']);
$paris = $graph->createVertex('Paris');

echo $london->getId(); // London
```

If a vertex with that ID already exists, a `LogicException` is thrown.

```php
try {
    $graph->createVertex('London');
} catch (LogicException $e) {
    echo $e->getMessage(); // Vertex [London] already exists!
}
```

## Adding Edges

Edges connect two vertices that are already in the graph. Create a one-way edge with `createDirectedEdge()` and a two-way edge with `createUndirectedEdge()`:

```php
$flight = $graph->createDirectedEdge('London', 'Paris');
$train = $graph->createUndirectedEdge('London', 'Paris');

echo $flight->getId(); // Edge_1
echo $train->getId();  // Edge_2
```

Both methods accept an optional attributes array as the last argument, and both throw an `OutOfBoundsException` if either vertex is missing. See [Edges](/core/edges) for weights, parallel edges, and more.

## Retrieving Elements

You may fetch a vertex or an edge by ID, or fetch everything at once. The collection methods return arrays keyed by ID:

```php
$vertex = $graph->getVertex('London');
$edge = $graph->getEdge('Edge_1');

echo count($graph->getVertices()); // 2
echo count($graph->getEdges());    // 2
```

Looking up an ID that does not exist throws an `OutOfBoundsException`. If you would rather check first, use `hasVertex()` and `hasEdge()`:

```php
var_dump($graph->hasVertex('Tokyo')); // bool(false)

try {
    $graph->getVertex('Tokyo');
} catch (OutOfBoundsException $e) {
    echo $e->getMessage(); // Vertex [Tokyo] does not exist in the graph.
}
```

::: tip
Array keys that look like integers, such as `'42'`, become integers in PHP arrays. If you loop over `getVertices()` and your IDs are numeric strings, cast the key with `(string) $id` before passing it back to a method that expects a string.
:::

## Removing Elements

`removeEdge()` and `removeVertex()` return `true` when something was removed and `false` when the ID was unknown. Removing a vertex also removes every edge attached to it, so you never end up with an edge that points nowhere:

```php
$graph->createVertex('Berlin');
$graph->createUndirectedEdge('Paris', 'Berlin');

var_dump($graph->removeVertex('Berlin')); // bool(true)
var_dump($graph->removeVertex('Berlin')); // bool(false)

echo $graph->countEdges(); // 2
```

Edge IDs are never reused. After the removal above, the next edge you create continues the sequence instead of filling the gap.

## Available Methods

- [`__construct()`](#construct)
- [`createVertex()`](#createvertex)
- [`createDirectedEdge()`](#createdirectededge)
- [`createUndirectedEdge()`](#createundirectededge)
- [`getVertex()`](#getvertex)
- [`hasVertex()`](#hasvertex)
- [`getVertices()`](#getvertices)
- [`countVertices()`](#countvertices)
- [`removeVertex()`](#removevertex)
- [`getEdge()`](#getedge)
- [`hasEdge()`](#hasedge)
- [`getEdges()`](#getedges)
- [`countEdges()`](#countedges)
- [`removeEdge()`](#removeedge)
- [`getOutgoingEdgesTo()`](#getoutgoingedgesto)
- [`getIncomingEdgesFrom()`](#getincomingedgesfrom)

The `Graph` class also exposes the neighbor methods described in [Neighbors & Degree](/core/neighbors), and the attribute methods described in [Attributes](/core/attributes).

### `__construct()` {#construct}

Creates an empty graph, optionally with attributes.

```php
public function __construct(array $attributes = [])
```

### `createVertex()` {#createvertex}

Adds a vertex and returns it. Throws a `LogicException` if the ID is already taken.

```php
public function createVertex(string $id, array $attributes = []): Vertex
```

### `createDirectedEdge()` {#createdirectededge}

Adds a one-way edge and returns it. Throws an `OutOfBoundsException` if either vertex does not exist.

```php
public function createDirectedEdge(string $sourceId, string $destinationId, array $attributes = []): DirectedEdge
```

### `createUndirectedEdge()` {#createundirectededge}

Adds a two-way edge and returns it. Throws an `OutOfBoundsException` if either vertex does not exist.

```php
public function createUndirectedEdge(string $nodeAId, string $nodeBId, array $attributes = []): UndirectedEdge
```

### `getVertex()` {#getvertex}

Returns the vertex with the given ID, or throws an `OutOfBoundsException`.

```php
public function getVertex(string $id): Vertex
```

### `hasVertex()` {#hasvertex}

Tells you whether a vertex exists.

```php
public function hasVertex(string $id): bool
```

### `getVertices()` {#getvertices}

Returns every vertex, keyed by ID, in creation order.

```php
public function getVertices(): array
```

### `countVertices()` {#countvertices}

Returns the number of vertices.

```php
public function countVertices(): int
```

### `removeVertex()` {#removevertex}

Removes a vertex and all edges attached to it. Returns `false` if the vertex does not exist.

```php
public function removeVertex(string $id): bool
```

### `getEdge()` {#getedge}

Returns the edge with the given ID, or throws an `OutOfBoundsException`.

```php
public function getEdge(string $id): AbstractEdge
```

### `hasEdge()` {#hasedge}

Tells you whether an edge exists.

```php
public function hasEdge(string $id): bool
```

### `getEdges()` {#getedges}

Returns every edge, keyed by ID, in creation order.

```php
public function getEdges(): array
```

### `countEdges()` {#countedges}

Returns the number of edges.

```php
public function countEdges(): int
```

### `removeEdge()` {#removeedge}

Removes an edge. Returns `false` if the edge does not exist.

```php
public function removeEdge(string $id): bool
```

### `getOutgoingEdgesTo()` {#getoutgoingedgesto}

Returns every edge you can follow from `$vertexId` to `$destinationVertexId`, keyed by edge ID. Directed edges from the first vertex to the second are included, and so are undirected edges between them. Throws an `OutOfBoundsException` if either vertex is missing. This is the method to use when you need to pick between [parallel edges](/core/edges#parallel-edges).

```php
public function getOutgoingEdgesTo(string $vertexId, string $destinationVertexId): array
```

```php
$graph->createVertex('Rome');
$graph->createDirectedEdge('Paris', 'Rome')->setWeight(1400);
$graph->createDirectedEdge('Paris', 'Rome')->setWeight(900);

foreach ($graph->getOutgoingEdgesTo('Paris', 'Rome') as $id => $edge) {
    echo $id . ': ' . $edge->getWeight() . "\n";
}
// Edge_4: 1400
// Edge_5: 900
```

### `getIncomingEdgesFrom()` {#getincomingedgesfrom}

The mirror image of the previous method: every edge you can follow from `$sourceVertexId` into `$vertexId`. Throws an `OutOfBoundsException` if either vertex is missing.

```php
public function getIncomingEdgesFrom(string $vertexId, string $sourceVertexId): array
```

```php
echo implode(', ', array_keys($graph->getIncomingEdgesFrom('Rome', 'Paris')));
// Edge_4, Edge_5
```
