# Serialization & Caching

[[toc]]

## Introduction

Searching a large graph for cycles or paths can take a while, but the answer rarely changes. Graphita lets you store the finished work and load it later: `Graph`, `Vertex`, edges, walks, and the finding algorithms can all be turned into a string with PHP's `serialize()` and restored with `unserialize()`. That string can go into Redis, Memcached, a file, or a database column.

You do not need to write any code to make this work. The classes take care of the details, and in 2.2.0 they do so in a compact format.

## Caching an Algorithm

Serialize the algorithm itself. It already holds its graph and every walk it found:

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;

$graph = new Graph();
foreach (['Depot', 'Harbor', 'Airport'] as $hub) {
    $graph->createVertex($hub);
}
foreach ([['Depot', 'Harbor'], ['Harbor', 'Airport'], ['Airport', 'Depot'], ['Harbor', 'Depot']] as [$from, $to]) {
    $graph->createDirectedEdge($from, $to);
}

$cycles = new CycleFindingAlgorithm($graph);
$cycles->setSource('Depot')->setDestination('Depot')->calculate();

$blob = serialize($cycles);

// Store it anywhere that holds strings: Redis, Memcached, a file...
file_put_contents(sys_get_temp_dir() . '/graphita-cycles.cache', $blob);
```

Later, possibly in another process, load it back:

```php
$blob = file_get_contents(sys_get_temp_dir() . '/graphita-cycles.cache');

$restored = unserialize($blob);

echo get_class($restored) . "\n";      // Graphita\Graphita\Algorithms\CycleFindingAlgorithm
echo $restored->countResults() . "\n"; // 2
```

You get back a fully working algorithm. There is no need to run `calculate()` again.

::: warning
Only call `unserialize()` on data you wrote yourself. Unserializing untrusted input is a security risk in PHP, whatever library is involved.
:::

## The Graph Is Shared

An algorithm and all of its walks refer to **one** graph, and that stays true after you restore them. You can reach the graph through the algorithm, change a weight, and every walk sees the change:

```php
$restoredGraph = $restored->getGraph();

var_dump($restoredGraph === $restored->getResults()[0]->getGraph());
// bool(true)
```

This is what makes the cache useful for live data such as traffic. Restore the algorithm, update the weights on its graph, and call `calculateTotalWeight()`:

```php
foreach ($restoredGraph->getEdges() as $edge) {
    $edge->setWeight(0.25);
}

$restored->calculateTotalWeight();

echo $restored->getLongestResult()->getVertexPath() . ' = ' . $restored->getLongestResult()->getTotalWeight();
// Depot-Harbor-Airport-Depot = 0.75
```

Walks that you serialize *on their own*, one at a time, each carry a copy of the graph. Serialize the algorithm, or put several walks in one array, to keep them sharing a graph:

```php
[$first, $second] = unserialize(serialize($cycles->getResults()));

var_dump($first->getGraph() === $second->getGraph()); // bool(true)
```

## What Is Preserved

Everything you would expect survives the round trip: the sources and destinations, the step limits, the walks and their total weights, and [attributes](/core/attributes) on the graph, vertices, edges, and walks. The sort state survives too. The helper data that only exists to speed up sorting is rebuilt on demand and is deliberately never written to the blob.

## Version Compatibility

| Blob written by | Read by 2.2 or later | Read by 2.1 or earlier |
|---|:---:|:---:|
| 2.1.x or earlier | Yes | Yes |
| 2.2.0 or later | Yes | **No** |

Older blobs still load. Graphita recognizes the old format and converts it as it reads, so you can upgrade without flushing your cache first.

The reverse is not true. Blobs written by 2.2.0 use a new packed format that earlier versions cannot read. If you ever roll back to 2.1.x, clear any cached serialized algorithms first. See the [Upgrade Guide](/guide/upgrading).

## Size and Speed

2.2.0 stores all the walks of an algorithm in a compact packed form instead of one object per walk. For about 1,000 cycles, the serialized size dropped from 727 KB to 211 KB, and `serialize()` and `unserialize()` became faster. The restored object also uses much less memory, because all walks share one string per vertex and edge ID.

Walks of your own subclasses, which may carry extra properties or custom serialization hooks, are stored as ordinary objects, so nothing is lost. The same is true when a vertex or edge ID contains certain control characters (bytes `0x1b` to `0x1f`).

## Tips

- **Include a version in your cache key** (for example the library version, or a hash of the graph's structure), so a changed graph never meets a stale cache.
- **Cache the search, not the weights.** Weights that change every second are better recomputed with `calculateTotalWeight()` than re-cached.
- **Consider igbinary.** If the `igbinary` extension is installed, it can serialize PHP objects into a smaller, faster binary form. Test it with your own data. Graphita's classes implement PHP's standard `__serialize()` and `__unserialize()` hooks, which igbinary should honour in recent versions.
- **Compress large blobs** with `gzcompress()` when storage or network bandwidth matters more than CPU.
