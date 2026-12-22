# Graphita

[![Latest Packagist Version](https://img.shields.io/packagist/v/graphita/graphita?logo=github&logoColor=white&style=flat-square)](https://packagist.org/packages/graphita/graphita)
[![Total Downloads](https://img.shields.io/packagist/dt/graphita/graphita.svg?logo=github&logoColor=white&style=flat-square)](https://packagist.org/packages/graphita/graphita)
[![GitHub Checks Status](https://img.shields.io/github/actions/workflow/status/graphita/graphita/php.yml?logo=github-actions&logoColor=white&style=flat-square)](https://github.com/graphita/graphita/actions)
[![Quality Score](https://img.shields.io/scrutinizer/quality/g/graphita/graphita.svg?logo=scrutinizer&style=flat-square)](https://scrutinizer-ci.com/g/graphita/graphita)

Graphita is a high-performance graph theory and pathfinding library for PHP. Model any network of vertices and edges (road maps, dependency graphs, delivery routes), then find the shortest route, enumerate every walk, trail, path, circuit, or cycle, build a minimum spanning tree, or sort tasks by their dependencies. Graphs and search results can be serialized and cached compactly.

## Features

- **Shortest paths:** Dijkstra, Bellman-Ford (negative weights and negative-cycle detection), A* with your own heuristic, and breadth-first search.
- **Exhaustive search:** find every walk, trail, path, circuit, or cycle between vertices, with step limits, weights, sorting, and threshold filtering.
- **Whole-graph algorithms:** Kruskal's minimum spanning tree and topological sorting.
- **Flexible graphs:** directed and undirected edges in one graph, parallel edges, self-loops, edge weights, and attributes on everything.
- **Built for hot loops:** update weights and re-rank thousands of cycles in about half a millisecond, refresh only the walks that use a changed edge in microseconds, and cache whole searches in a compact serialized form.
- **Strict and predictable:** string IDs, typed signatures, and clear exceptions for invalid input.

## Installation

Graphita requires PHP 7.4 or later.

```bash
composer require graphita/graphita
```

## Quick Start

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$graph = new Graph();

foreach (['NewYork', 'Chicago', 'LosAngeles'] as $city) {
    $graph->createVertex($city);
}

$graph->createDirectedEdge('NewYork', 'Chicago')->setWeight(800);
$graph->createDirectedEdge('Chicago', 'LosAngeles')->setWeight(2000);
$graph->createDirectedEdge('NewYork', 'LosAngeles')->setWeight(2900); // a pricier direct flight

$algorithm = new DijkstraAlgorithm($graph);
$algorithm->setSource('NewYork')->setDestination('LosAngeles')->calculate();

$route = $algorithm->getShortestResult();

echo implode(' -> ', $route->getVertices()); // NewYork -> Chicago -> LosAngeles
echo $route->getTotalWeight();               // 2800
```

## Updating Weights in a Hot Loop

Find the walks once, then refresh their totals whenever weights change. If you know which edges changed, `updateTotalWeightForEdges()` recomputes only the walks that use them:

```php
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;

$graph->createDirectedEdge('LosAngeles', 'NewYork')->setWeight(2500);

$cycles = new CycleFindingAlgorithm($graph);
$cycles->setSource('NewYork')->setDestination('NewYork')->calculate();

$edge = $graph->getEdge('Edge_1')->setWeight(950); // NewYork -> Chicago

echo $cycles->updateTotalWeightForEdges([$edge->getId()]); // 1 (walk recomputed)
echo $cycles->getLongestResult()->getTotalWeight();        // 5450
```

Pass **every** edge that changed since the last refresh; the result is then identical to a full `calculateTotalWeight()`. On a graph with 746 edges and 1,118 cycles, changing 4 edges takes about 0.005 ms instead of 0.22 ms.

## Documentation

The full documentation, with guides and a reference for every class, is at **[graphita.github.io/graphita](https://graphita.github.io/graphita/)**.

- [Installation](https://graphita.github.io/graphita/guide/installation) and [Quick Start](https://graphita.github.io/graphita/guide/getting-started)
- [Choosing an Algorithm](https://graphita.github.io/graphita/algorithms/choosing)
- [Release Notes](https://graphita.github.io/graphita/guide/release-notes) and [Upgrade Guide](https://graphita.github.io/graphita/guide/upgrading)
- [Contribution Guide](https://graphita.github.io/graphita/guide/contributing)

See also the [Changelog](CHANGELOG.md).

## Contributing

Contributions are welcome. Run the tests with `vendor/bin/phpunit`, and read the [Contribution Guide](https://graphita.github.io/graphita/guide/contributing) before you open a pull request.

## License

Graphita is open-sourced software licensed under the [MIT license](LICENSE).
