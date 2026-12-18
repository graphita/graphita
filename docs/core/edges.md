# Edges

[[toc]]

## Introduction

Edges are the connections in your network: roads, dependencies, network links. Graphita has two kinds, `DirectedEdge` and `UndirectedEdge`, and both extend `AbstractEdge`. You can mix them in the same graph and create as many edges between the same pair of vertices as you need.

## Creating Edges

Create edges through the graph, using the IDs of two existing vertices:

```php
use Graphita\Graphita\Graph;

$graph = new Graph();
foreach (['Lisbon', 'Madrid', 'Paris'] as $city) {
    $graph->createVertex($city);
}

$oneWay = $graph->createDirectedEdge('Lisbon', 'Madrid');
$twoWay = $graph->createUndirectedEdge('Madrid', 'Paris');

echo get_class($oneWay) . "\n"; // Graphita\Graphita\DirectedEdge
echo get_class($twoWay) . "\n"; // Graphita\Graphita\UndirectedEdge
```

You can follow a directed edge only from its source to its destination. You can follow an undirected edge in either direction.

## Edge IDs

Graphita generates edge IDs for you. They have the form `Edge_1`, `Edge_2`, `Edge_3`, and so on, counting up in creation order across the whole graph. IDs are never reused, even after you remove an edge.

```php
echo $oneWay->getId(); // Edge_1
echo $twoWay->getId(); // Edge_2

$graph->removeEdge('Edge_1');
echo $graph->createDirectedEdge('Madrid', 'Lisbon')->getId(); // Edge_3
```

## Weights

Every edge has a weight, a `float` that defaults to `1.0`. Set it with `setWeight()`, which returns the edge so you can chain it right onto the creation call:

```php
$road = $graph->createUndirectedEdge('Lisbon', 'Paris')->setWeight(1750.5);

echo $road->getWeight(); // 1750.5
```

Weights can be zero or negative. Most algorithms are happy with that, but Dijkstra's algorithm and A* are not. See [Choosing an Algorithm](/algorithms/choosing).

::: tip
Changing a weight after you have found some walks does not update their totals on its own. See [Recalculating Weights](/algorithms/walk-finding#recalculating-weights).
:::

## Inspecting Endpoints

Every edge can tell you which vertices it connects:

```php
echo implode(', ', $road->getEndpointIds());
// Lisbon, Paris

var_dump($road->hasVertexId('Paris')); // bool(true)
var_dump($road->hasVertexId('Rome'));  // bool(false)
```

A directed edge also knows which end is which:

```php
$flight = $graph->createDirectedEdge('Madrid', 'Paris');

echo $flight->getSourceId();      // Madrid
echo $flight->getDestinationId(); // Paris
```

## Parallel Edges

You are free to add several edges between the same two vertices, for example a fast toll road and a slow free one. Ask the graph for the candidates with `getOutgoingEdgesTo()`:

```php
$graph->createDirectedEdge('Lisbon', 'Madrid')->setWeight(700);
$graph->createDirectedEdge('Lisbon', 'Madrid')->setWeight(625);

foreach ($graph->getOutgoingEdgesTo('Lisbon', 'Madrid') as $id => $edge) {
    echo $id . ' => ' . $edge->getWeight() . "\n";
}
// Edge_6 => 700
// Edge_7 => 625
```

Algorithms treat parallel edges sensibly. The finding algorithms such as `PathFindingAlgorithm` explore each one and return a separate result per edge. Dijkstra, Bellman-Ford, and A* use the cheapest one. Breadth-first search uses the first one created, because it ignores weights. When you build a walk by hand, you must name the edge you want, as described in [Building Walks Manually](/traversals/building-walks).

## Self-Loops

An edge may start and end on the same vertex:

```php
$graph->createDirectedEdge('Paris', 'Paris');
```

Self-loops are legal, but be aware of how they interact with neighbor lookups. See [Neighbors & Degree](/core/neighbors#self-loops).

## Removing Edges

Use `$graph->removeEdge($id)`. It returns `true` if the edge existed:

```php
var_dump($graph->removeEdge('Edge_7')); // bool(true)
var_dump($graph->removeEdge('Edge_7')); // bool(false)
```

Edges can also carry [attributes](/core/attributes), for example to store a road name or a speed limit.

## Available Methods

- [`getId()`](#getid)
- [`getWeight()`](#getweight)
- [`setWeight()`](#setweight)
- [`getEndpointIds()`](#getendpointids)
- [`hasVertexId()`](#hasvertexid)
- [`getSourceId()`](#getsourceid)
- [`getDestinationId()`](#getdestinationid)

### `getId()` {#getid}

Returns the generated edge ID.

```php
public function getId(): string
```

### `getWeight()` {#getweight}

Returns the weight. The default is `1.0`.

```php
public function getWeight(): float
```

### `setWeight()` {#setweight}

Sets the weight and returns the edge for chaining. An `int` is converted to a `float`.

```php
public function setWeight(float $weight): self
```

### `getEndpointIds()` {#getendpointids}

Returns the two vertex IDs the edge connects. For a directed edge the order is `[source, destination]`. For an undirected edge it is the order in which you passed the vertices.

```php
public function getEndpointIds(): array
```

### `hasVertexId()` {#hasvertexid}

Tells you whether a vertex is one of the edge's endpoints.

```php
public function hasVertexId(string $id): bool
```

### `getSourceId()` {#getsourceid}

*`DirectedEdge` only.* Returns the ID of the vertex the edge leaves.

```php
public function getSourceId(): string
```

### `getDestinationId()` {#getdestinationid}

*`DirectedEdge` only.* Returns the ID of the vertex the edge enters.

```php
public function getDestinationId(): string
```
