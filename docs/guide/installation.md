# Installation

[[toc]]

## Introduction

Graphita is a plain PHP library. It has no runtime dependencies, does not need any PHP extension beyond the ones that ship with PHP itself, and works in any framework or in a script with no framework at all.

## Requirements

Graphita requires **PHP 7.4 or later**. The test suite runs against every PHP release from 7.4 through 8.4.

## Installing via Composer

You may install Graphita into your project using [Composer](https://getcomposer.org):

```bash
composer require graphita/graphita
```

If you would like to pin the release line you are using, require a version constraint instead:

```bash
composer require graphita/graphita:^2.2
```

Everything in the library lives under the `Graphita\Graphita` namespace and is autoloaded by Composer's PSR-4 autoloader. As soon as the package is installed, the classes are available:

```php
require __DIR__ . '/vendor/autoload.php';

use Graphita\Graphita\Graph;

$graph = new Graph();
$graph->createVertex('Hello');
$graph->createVertex('World');
$graph->createDirectedEdge('Hello', 'World');

echo $graph->countVertices() . ' vertices, ' . $graph->countEdges() . ' edge';
// 2 vertices, 1 edge
```

If that prints `2 vertices, 1 edge`, you are ready to go.

## Namespaces at a Glance

You will import classes from just a handful of namespaces:

| Namespace | Contains |
|---|---|
| `Graphita\Graphita` | `Graph`, `Vertex`, `DirectedEdge`, `UndirectedEdge` |
| `Graphita\Graphita\Walks` | `Walk`, `Trail`, `Path`, `Circuit`, `Cycle` |
| `Graphita\Graphita\Algorithms` | `WalkFindingAlgorithm`, `PathFindingAlgorithm`, `TrailFindingAlgorithm`, `CircuitFindingAlgorithm`, `CycleFindingAlgorithm`, `BreadthFirstSearchAlgorithm`, `DijkstraAlgorithm`, `BellmanFordAlgorithm`, `AStarAlgorithm`, `KruskalAlgorithm`, `TopologicalSortAlgorithm` |

The edge base class, `Graphita\Graphita\Abstracts\AbstractEdge`, is useful for type hints. Classes under `Graphita\Graphita\Support` are internal and may change without notice.

## Upgrading

Coming from an earlier release? Read the [Upgrade Guide](/guide/upgrading) before you bump the version constraint, and the [Release Notes](/guide/release-notes) to see what changed.

## Next Steps

Take the five-minute tour in the [Quick Start](/guide/getting-started), or read [Core Concepts](/guide/core-concepts) first if graph vocabulary is new to you.
