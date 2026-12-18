# Core Concepts

[[toc]]

## Introduction

Graph theory has a small vocabulary, and Graphita uses it precisely. This page walks through the terms you will see throughout the documentation. If you have worked with graphs before, skim the tables and move on to the [Quick Start](/guide/getting-started).

## Graphs, Vertices, and Edges

A **graph** is a collection of **vertices** (also called nodes) joined by **edges** (also called links). A road map is a graph: cities are the vertices and roads are the edges. So is a set of build tasks and the order they depend on each other, or a network of servers and the latency between them.

In Graphita, every graph is an instance of `Graphita\Graphita\Graph`, and you create its contents through that object:

```php
use Graphita\Graphita\Graph;

$graph = new Graph();

$graph->createVertex('Lisbon');
$graph->createVertex('Madrid');
$graph->createUndirectedEdge('Lisbon', 'Madrid');

echo $graph->countVertices(); // 2
echo $graph->countEdges();    // 1
```

Vertices are identified by **string IDs** that you choose. Edges are identified by IDs that Graphita generates for you: `Edge_1`, `Edge_2`, and so on. You always refer to graph elements by ID, never by passing objects around.

## Directed and Undirected Edges

An **undirected edge** is a two-way connection. A **directed edge** goes from a *source* vertex to a *destination* vertex and can only be followed in that direction. A graph can mix both kinds freely.

```php
$graph->createVertex('Paris');

// A two-way road
$graph->createUndirectedEdge('Madrid', 'Paris');

// A one-way flight from Paris to Lisbon
$graph->createDirectedEdge('Paris', 'Lisbon');
```

## Weights

Every edge has a **weight**, which defaults to `1.0`. A weight can stand for anything you like: kilometres, minutes, a delay, a probability, a cost. Algorithms that care about "shortest" or "cheapest" add up the weights along a route.

```php
$road = $graph->getEdge('Edge_1');
$road->setWeight(625.0);

echo $road->getWeight(); // 625
```

## Parallel Edges and Self-Loops

Graphita graphs are **multigraphs**: you may create any number of edges between the same two vertices. A graph may also contain a **self-loop**, an edge that starts and ends on the same vertex.

```php
// A second, slower road between the same two cities
$graph->createUndirectedEdge('Lisbon', 'Madrid')->setWeight(700);

echo count($graph->getOutgoingEdgesTo('Lisbon', 'Madrid')); // 2
```

## Walks, Trails, Paths, Circuits, and Cycles

A **walk** is a route through a graph: a sequence of vertices where each vertex is joined to the next by an edge. Graph theory gives special names to walks that follow stricter rules. Graphita implements each one as a class in the `Graphita\Graphita\Walks` namespace, and each has a matching [finding algorithm](/algorithms/walk-finding).

| Type | Repeats vertices | Repeats edges | Closed (starts and ends on the same vertex) | Class |
|---|:---:|:---:|:---:|---|
| [Walk](/traversals/walk) | Yes | Yes | No | `Walk` |
| [Trail](/traversals/trail) | Yes | No | No | `Trail` |
| [Path](/traversals/path) | No | No | No | `Path` |
| [Circuit](/traversals/circuit) | Yes | No | Yes | `Circuit` |
| [Cycle](/traversals/cycle) | No (except the start, which is also the end) | No | Yes | `Cycle` |

Said another way: a path is the cleanest kind of route, because it never doubles back. A cycle is a path that returns to where it started. A trail relaxes a path by letting you pass through the same vertex more than once, as long as you never reuse a road. A circuit is a closed trail. A walk has no restrictions at all.

::: info
Walks, trails, and paths that are not closed must end on a different vertex than they started on. If you need a route that comes back to its starting point, use a circuit or a cycle.
:::

## Shortest Paths

The **shortest path** between two vertices is the path with the smallest total weight. When all weights are equal, that is simply the path with the fewest edges. Graphita offers four algorithms for this problem and helps you [choose between them](/algorithms/choosing).

## Spanning Trees and Topological Order

Two further problems look at the graph as a whole rather than at a route between two vertices:

- A **minimum spanning tree** is the cheapest set of edges that connects every vertex without forming a loop. See [Minimum Spanning Trees](/algorithms/minimum-spanning-trees).
- A **topological order** lists the vertices of a directed graph so that every edge points forward. It is how you decide which task to run first. See [Topological Sorting](/algorithms/topological-sorting).

## Where to Go Next

Continue with [The Graph](/core/graph) to learn the building blocks in detail, or jump straight to [Choosing an Algorithm](/algorithms/choosing).
