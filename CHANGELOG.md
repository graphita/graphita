# Changelog

## 2.2.0 (unreleased)

No breaking change: public signatures and observable results are unchanged.

### Added
- `WalkFindingAlgorithm::getResultsWithTotalWeightAbove(float $threshold)`: walks with total weight above the threshold, reindexed, in current internal order (does not trigger the deferred sort).
- `Walk::getVertexPath()` (cached `implode('-', vertices)`) and `Walk::applyEdgeWeights(array $weights)` (returns the computed total as float).

### Performance
- `sortResults()` uses `array_multisort` on precomputed keys (total weight, a cached dense rank of edge count + vertex path, previous index); ordering is identical to the previous `usort` comparator, including stable tie order. The rank column is derived data, rebuilt lazily and never serialized.
- `calculateTotalWeight()` finds the longest/shortest walk with `max()`/`min()` over the totals and runs the full comparator only among walks tied on the extreme (full scan fallback when a total is NaN).
- `calculateTotalWeight()` reads each edge weight once and defers sorting. `getResults()`, `sortResults()` sort on demand; `getLongestResult()`/`getShortestResult()` use an O(n) scan while the sort is pending; `countResults()` never sorts.
- `calculate()` is much faster (about 15x at ~1k cycles, 32x at ~10k; same results, same order). The DFS reads neighbours/edges from a per-call adjacency cache built through the existing `Graph` lookups, and found walks are built with an internal `Walk::initializeFromTrustedPath()` instead of replaying `start()`/`addStep()`/`finish()`. The public `Walk::start()/addStep()/finish()` are unchanged.
- Packed serialization: `WalkFindingAlgorithm::__serialize()`/`__unserialize()` store the graph once and all walks as packed columns (vertex/edge ids joined into strings, total weights as raw doubles, attributes/flags/class only for walks that need them) instead of one object entry per walk. Finder blobs are about 70% smaller than 2.1.2 (1k cycles: 727 KB -> 211 KB; 10k: 6.8 MB -> 1.4 MB), `serialize()`/`unserialize()` are faster than 2.1.2 (about 10-25%), and after `unserialize()` all walks share one string per vertex/edge id (about 55-65% less memory than 2.1.2). The old `__wakeup()` interning is gone. Walks of custom classes with their own state/serialization hooks (and graphs whose ids contain control characters 0x1b-0x1f) are stored as ordinary objects, so nothing is lost; subclasses of the algorithm keep their own properties and `__wakeup()`.
- `Walk` has its own compact `__serialize()`/`__unserialize()` (short keys, no cached vertex path) for walks serialized on their own; it also accepts the old property array. `Walk::exportPacked()`/`restorePacked()` are `@internal`.
- Subclasses of `Walk` that declare their own properties are serialized too (and an existing `__wakeup()`/`__sleep()` on them is still honoured).

### Compatibility
- Blobs written by older versions (`serialize()` output from 2.1.x and earlier, and by 2.2.0 development builds) are still readable; ids are re-shared with the graph on load. The algorithm and all its walks still share one `Graph` instance after `unserialize()`.

### Downgrade note
- Blobs written by 2.2.0 use the new packed format and are **not readable by graphita < 2.2.0**. If you roll back, clear cached serialized finders first.
