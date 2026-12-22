# Changelog

## 2.3.0 (unreleased)

No breaking change: existing signatures, results and the serialization format are unchanged.

### Added
- `WalkFindingAlgorithm::updateTotalWeightForEdges(array $changedEdgeIds): int` recomputes only the walks that use at least one of the given edges, and returns how many that were. When every changed edge is passed, totals, order, longest and shortest walk are bit-identical to a full `calculateTotalWeight()`. An id that is not in the graph throws `OutOfBoundsException` before any walk is changed.

### Performance
- On 746 edges and 1,118 cycles (PHP 8.4 CLI, no OPcache), `updateTotalWeightForEdges()` takes 0.005 ms for two ordinary markets (10 walks) and 0.16 ms for the hub market (746 walks), against 0.22 ms for `calculateTotalWeight()`. The first call also builds an index of the walks per edge (about 0.2 ms); the index is rebuilt after `calculate()` and `unserialize()`, and is never serialized.
- `getLongestResult()`/`getShortestResult()` on a pending sort without captured extremes (after `updateTotalWeightForEdges()` or `unserialize()`) take about half the time, and the answer is kept for the next call.

## 2.2.2 (2026-12-18)

No behaviour, signature or serialization change.

### Changed
- `src/` passes PHPStan level 8: array value types in docblocks, possibly-undefined variables initialised in `WalkResultsCodec`, `Walk|null` and `string|false` narrowing, Kruskal's edge type annotated, and the redundant checks removed (`=== INF` in Dijkstra, `?? 1` on `minSteps`).
- Readability: descriptive local names, why-comments on non-obvious logic, and `@throws` tags that match the code.

## 2.2.1 (2026-12-18)

No library code change; tooling and dependencies only.

### Fixed
- Scrutinizer builds failed because its default analysis installs `squizlabs/php_codesniffer` 3.7.1, which Composer now blocks for security advisories. A `.scrutinizer.yml` now runs only the PHP analyzer.
- The CI Composer cache key is now per PHP version, so a `vendor/` built on one PHP version is no longer restored on another.

### Changed
- PHPUnit `^9.6.39` (the newest line that still supports PHP 7.4).
- Docs toolchain: Vite 7.3, esbuild 0.28, PostCSS 8.5.35, Vue 3.5.48. Vite 8 is not used because VitePress 1.6.4 does not build with it.
- GitHub Actions: checkout v7, cache v6, setup-node v7, configure-pages v6, upload-pages-artifact v5, deploy-pages v5.

## 2.2.0 (2026-12-18)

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
