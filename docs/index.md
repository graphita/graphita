---
layout: home

hero:
  name: "Graphita"
  text: "Graph theory and pathfinding for PHP"
  tagline: "Model networks, find the shortest route, enumerate every walk and cycle, and cache the answer. Fast, strictly typed, and free of dependencies."
  actions:
    - theme: brand
      text: Get Started
      link: /guide/getting-started
    - theme: alt
      text: Core Concepts
      link: /guide/core-concepts
    - theme: alt
      text: GitHub
      link: https://github.com/graphita/graphita

features:
  - title: Shortest paths
    details: Dijkstra, Bellman-Ford with negative weights, A* with your own heuristic, and breadth-first search, all behind the same small API.
    link: /algorithms/shortest-path
    linkText: Shortest paths
  - title: Walks, trails, paths, circuits, and cycles
    details: Enumerate every route that fits the exact graph-theory rules you need, with step limits, weights, sorting, and filtering.
    link: /algorithms/walk-finding
    linkText: Finding walks and cycles
  - title: Spanning trees and ordering
    details: Kruskal's minimum spanning tree and topological sorting for dependency graphs and network design.
    link: /algorithms/minimum-spanning-trees
    linkText: Whole-graph algorithms
  - title: Built for hot loops
    details: Update weights and re-rank thousands of cycles in a fraction of a millisecond, then cache the whole search compactly.
    link: /digging-deeper/performance
    linkText: Performance
  - title: Strict by design
    details: String IDs, typed signatures, and clear exceptions. Invalid steps and impossible searches fail loudly instead of returning wrong answers.
    link: /digging-deeper/error-handling
    linkText: Error handling
  - title: Multigraphs and mixed graphs
    details: Parallel edges, self-loops, and directed and undirected edges in the same graph, with attributes on everything.
    link: /core/edges
    linkText: Edges
---

## A Taste of Graphita

<div class="vp-doc" style="max-width: 760px; margin: 0 auto; padding: 0 24px 64px;">

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\DijkstraAlgorithm;

$map = new Graph();
foreach (['Lisbon', 'Madrid', 'Paris', 'Berlin'] as $city) {
    $map->createVertex($city);
}

$map->createUndirectedEdge('Lisbon', 'Madrid')->setWeight(625);
$map->createUndirectedEdge('Madrid', 'Paris')->setWeight(1270);
$map->createUndirectedEdge('Paris', 'Berlin')->setWeight(1050);
$map->createDirectedEdge('Lisbon', 'Berlin')->setWeight(3100);

$route = (new DijkstraAlgorithm($map))
    ->setSource('Lisbon')
    ->setDestination('Berlin')
    ->calculate()
    ->getShortestResult();

echo $route->getVertexPath() . ' = ' . $route->getTotalWeight() . ' km';
// Lisbon-Madrid-Paris-Berlin = 2945 km
```

</div>
