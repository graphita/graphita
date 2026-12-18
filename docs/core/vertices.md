# Vertices

[[toc]]

## Introduction

A vertex is a point in your network: a city, a task, a server, a user. In Graphita a vertex is little more than an ID, a bag of [attributes](/core/attributes), and the list of edges attached to it. The graph does the heavy lifting of relating vertices to each other.

## Creating Vertices

Create vertices through the graph. The ID must be a unique string:

```php
use Graphita\Graphita\Graph;

$graph = new Graph();

$vertex = $graph->createVertex('Lisbon', [
    'country' => 'Portugal',
    'population' => 545000,
]);

echo $vertex->getId();                    // Lisbon
echo $vertex->getAttribute('country');    // Portugal
```

Creating a second vertex with the same ID throws a `LogicException`.

## Retrieving Vertices

Fetch a vertex later with `getVertex()`. Because the graph stores a single instance per vertex, you always get the same object back:

```php
$same = $graph->getVertex('Lisbon');

var_dump($same === $vertex); // bool(true)
```

## Inspecting Connected Edges

A vertex remembers the IDs of the edges attached to it, grouped by kind. Directed edges that point at the vertex are *incoming*, directed edges that leave it are *outgoing*, and undirected edges are listed separately:

```php
$graph->createVertex('Madrid');
$graph->createVertex('Paris');

$graph->createDirectedEdge('Lisbon', 'Madrid');   // Edge_1
$graph->createDirectedEdge('Paris', 'Lisbon');    // Edge_2
$graph->createUndirectedEdge('Lisbon', 'Paris');  // Edge_3

echo implode(',', $vertex->getOutgoingEdgeIds());   // Edge_1
echo implode(',', $vertex->getIncomingEdgeIds());   // Edge_2
echo implode(',', $vertex->getUndirectedEdgeIds()); // Edge_3
echo implode(',', $vertex->getAllEdgeIds());        // Edge_2,Edge_1,Edge_3
echo $vertex->countEdges();                         // 3
var_dump($vertex->hasEdgeId('Edge_2'));             // bool(true)
```

These methods return edge IDs rather than edge objects. To get at the edges themselves, look the IDs up with `$graph->getEdge()`. To ask about *neighboring vertices*, use the [graph's neighbor methods](/core/neighbors).

## Removing Vertices

Remove a vertex from the graph, not from the vertex itself. All attached edges go with it:

```php
$graph->removeVertex('Lisbon');

echo $graph->countEdges(); // 0
```

## Available Methods

- [`getId()`](#getid)
- [`getAttribute()` and friends](#attributes)
- [`getIncomingEdgeIds()`](#getincomingedgeids)
- [`getOutgoingEdgeIds()`](#getoutgoingedgeids)
- [`getUndirectedEdgeIds()`](#getundirectededgeids)
- [`getAllEdgeIds()`](#getalledgeids)
- [`hasEdgeId()`](#hasedgeid)
- [`countEdges()`](#countedges)

### `getId()` {#getid}

Returns the vertex ID.

```php
public function getId(): string
```

### Attributes {#attributes}

Vertices use the same attribute methods as every other object. See [Attributes](/core/attributes).

### `getIncomingEdgeIds()` {#getincomingedgeids}

IDs of directed edges that end at this vertex.

```php
public function getIncomingEdgeIds(): array
```

### `getOutgoingEdgeIds()` {#getoutgoingedgeids}

IDs of directed edges that start at this vertex.

```php
public function getOutgoingEdgeIds(): array
```

### `getUndirectedEdgeIds()` {#getundirectededgeids}

IDs of undirected edges that touch this vertex.

```php
public function getUndirectedEdgeIds(): array
```

### `getAllEdgeIds()` {#getalledgeids}

IDs of every edge attached to this vertex: incoming, then outgoing, then undirected. A directed self-loop appears in both the incoming and the outgoing lists.

```php
public function getAllEdgeIds(): array
```

### `hasEdgeId()` {#hasedgeid}

Tells you whether an edge is attached to this vertex.

```php
public function hasEdgeId(string $edgeId): bool
```

### `countEdges()` {#countedges}

Counts incoming, outgoing, and undirected edge entries together. Note that a directed self-loop counts twice, once as incoming and once as outgoing.

```php
public function countEdges(): int
```

::: warning
The `Vertex` class also has `addIncomingEdgeId()`, `addOutgoingEdgeId()`, `addUndirectedEdgeId()`, and `removeEdgeId()`. These exist so the graph can keep its bookkeeping straight. Do not call them yourself. Use the graph's create and remove methods instead.
:::
