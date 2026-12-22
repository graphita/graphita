# Release Notes

[[toc]]

## Versioning

Graphita follows [semantic versioning](https://semver.org). Patch releases fix bugs, minor releases add features without breaking your code, and major releases may include breaking changes. Every release is listed on the [GitHub releases page](https://github.com/graphita/graphita/releases), and the complete history lives in [`CHANGELOG.md`](https://github.com/graphita/graphita/blob/main/CHANGELOG.md).

## Version 2.3

Version 2.3.0 makes re-weighting much faster when only a few edges changed. It breaks nothing: existing signatures, results, and the serialization format are unchanged.

::: info
2.3.0 is the version these docs describe. If you are still on an earlier release, read the [Upgrade Guide](/guide/upgrading) first.
:::

### New: `updateTotalWeightForEdges()`

```php
public function updateTotalWeightForEdges(array $changedEdgeIds): int
```

Recomputes only the walks that use at least one of the given edges, and returns how many that were. When you pass every edge that changed, the totals, the order, and the shortest and longest walk are exactly what `calculateTotalWeight()` would give.

On PHP 8.4 CLI with 746 edges and 1,118 cycles, changing four ordinary edges takes 0.005 ms instead of 0.22 ms. Changing two hub edges that appear in 746 of the cycles takes 0.16 ms. If nearly every edge changes each time, keep using `calculateTotalWeight()`. See [Updating Only What Changed](/algorithms/walk-finding#updating-only-what-changed) and [Performance](/digging-deeper/performance#update-only-what-changed).

### Improved: Shortest and Longest While a Sort Is Pending

After `updateTotalWeightForEdges()` or `unserialize()`, the first `getShortestResult()` or `getLongestResult()` call takes about half the time it did, and the answer is kept for the next call.

## Version 2.2

Version 2.2.0 is a performance release. It makes finding, re-weighting, and caching walks and cycles much faster and smaller, and it changes no public signature and no observable result.

### Highlights

- **`calculate()` is much faster.** About 15 times faster at roughly 1,000 cycles and about 32 times faster at roughly 10,000, with identical results in the identical order. On PHP 8.4 CLI, a search over about 1,000 cycles went from 65 ms to 4.3 ms.
- **Re-weighting is about five times faster.** A hot iteration of `calculateTotalWeight()`, filtering, and `getLongestResult()` over about 1,000 cycles went from 2.55 ms to 0.51 ms. Edge weights are read once, and sorting is postponed until you read the order.
- **Serialized algorithms are about 70 percent smaller.** A finder with about 1,000 cycles shrank from 727 KB to 211 KB, `serialize()` and `unserialize()` became faster, and a restored algorithm uses 55 to 65 percent less memory.
- **A new filter method,** `getResultsWithTotalWeightAbove()`, to find walks above a threshold without sorting.

### New: `getResultsWithTotalWeightAbove()`

```php
public function getResultsWithTotalWeightAbove(float $threshold): array
```

Returns the walks whose total weight is strictly greater than the threshold, as a re-indexed list in no guaranteed order. It never triggers the deferred sort, so it is the cheapest way to answer "which routes beat this value?". See [Filtering by Weight](/algorithms/walk-finding#filtering-by-weight).

### New: `Walk::getVertexPath()` and `Walk::applyEdgeWeights()`

`getVertexPath()` returns the walk's vertex IDs joined with `-`, cached until the walk changes. `applyEdgeWeights(array $weights)` sets a walk's total from a map of edge ID to weight and returns the total. The algorithms use it to read each edge weight once for all walks, and you rarely need to call it yourself.

### Improved: Deferred Sorting

`calculateTotalWeight()` still gives you the same sorted order as before, but it now sorts lazily:

- `getResults()` and `sortResults()` sort on demand.
- `getLongestResult()` and `getShortestResult()` answer with a single pass while the sort is pending, without sorting.
- `countResults()` never sorts.

Ordering rules are unchanged: ascending by total weight, then by edge count, then by vertex path, with exact ties keeping their previous order.

### Improved: Faster Search

The depth-first search reads neighbors and edges from a per-search adjacency cache, and found walks are built directly instead of replaying `start()`, `addStep()`, and `finish()`. The public methods for building walks by hand are unchanged.

### Improved: Compact Serialization

`WalkFindingAlgorithm` and `Walk` now serialize compactly. An algorithm stores its graph once and all of its walks as packed columns. Walks of custom subclasses that declare their own state or serialization hooks are stored as ordinary objects, so nothing is lost. See [Serialization & Caching](/digging-deeper/serialization).

### Compatibility

Blobs written by earlier versions, and by 2.2.0 development builds, can still be read. An algorithm and all of its walks still share one `Graph` instance after `unserialize()`.

::: warning
Blobs written by 2.2.0 use the new packed format and **cannot be read by versions older than 2.2.0**. If you roll back, clear any cached serialized algorithms first.
:::

## Version 2.0

Version 2.0 was a complete rewrite around string IDs and hash-map lookups, and it added the shortest-path algorithms, Kruskal's minimum spanning tree, and topological sorting. If you are coming from 1.x, the [Upgrade Guide](/guide/upgrading#upgrading-from-1-x-to-2-x) lists every breaking change.
