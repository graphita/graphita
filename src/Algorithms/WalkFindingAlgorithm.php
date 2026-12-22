<?php

namespace Graphita\Graphita\Algorithms;

use Exception;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Support\SerializationSupport;
use Graphita\Graphita\Support\WalkResultsCodec;
use Graphita\Graphita\Walks\Walk;
use LogicException;
use OutOfBoundsException;

class WalkFindingAlgorithm
{
    private Graph $graph;

    /**
     * @var array<string>
     */
    private array $sources = [];

    /**
     * @var array<string>
     */
    private array $destinations = [];

    private ?int $steps = null;

    private int $minSteps = 1;

    private ?int $maxSteps = null;

    /**
     * @var array<Walk>
     */
    private array $results = [];

    private bool $resultsSorted = false;

    /**
     * True when calculateTotalWeight() changed the weights and the re-sort is
     * deferred until the order is actually needed (getResults(), sortResults()).
     */
    private bool $sortPending = false;

    /**
     * Longest/shortest walk captured by calculateTotalWeight(), so they can be
     * answered while the sort is pending. Valid only while $extremesValid.
     * Derived data: never serialized, the defaults make a restored instance valid.
     */
    private ?Walk $cachedLongest = null;

    private ?Walk $cachedShortest = null;

    private bool $extremesValid = false;

    /**
     * Dense rank of every walk by (edge count, vertex path), aligned with
     * $results (by position). Equal (count, path) share a rank. Sorting permutes
     * it together with $results, so it stays valid across sorts; empty = rebuild
     * lazily. Derived data: never serialized.
     *
     * @var array<int, int>
     */
    private array $pathRanks = [];

    /**
     * The walks using each edge, for updateTotalWeightForEdges(). The inner keys
     * number the walks, so merging several entries keeps every walk once. It
     * holds the Walk objects, not their positions, so sorting does not affect it;
     * empty = rebuild lazily. Derived data: never serialized.
     *
     * @var array<string, array<int, Walk>>
     */
    private array $walksByEdge = [];

    /**
     * updateTotalWeightForEdges() reads all edge weights at once when
     * (affected walks * this) reaches the edge count of the graph; below that it
     * looks up only the edges it needs. Roughly the measured break-even for
     * walks of 3 edges; it affects speed only, never the result.
     */
    private const FULL_READ_FACTOR = 7;

    const TRAVERSE_TYPE = Walk::class;

    /**
     * @param Graph $graph
     */
    public function __construct(Graph $graph)
    {
        $this->graph = $graph;
    }

    /**
     * Get the graph the walks are searched in.
     *
     * @return Graph
     */
    public function getGraph(): Graph
    {
        return $this->graph;
    }

    /**
     * Get the source vertex ids; the i-th source is paired with the i-th destination.
     *
     * @return array<string>
     */
    public function getSources(): array
    {
        return $this->sources;
    }

    /**
     * Append a source vertex.
     *
     * @param string $sourceId
     * @return self
     * @throws LogicException when the vertex is not in the graph
     */
    public function addSource(string $sourceId): self
    {
        if (!$this->getGraph()->hasVertex($sourceId)) {
            throw new LogicException("Source Vertex [{$sourceId}] must exist in Graph!");
        }

        $this->sources[] = $sourceId;

        return $this;
    }

    /**
     * Replace all sources.
     *
     * @param array<string> $sourceIds
     * @return self
     * @throws LogicException when a vertex is not in the graph
     */
    public function setSources(array $sourceIds): self
    {
        $this->sources = [];
        foreach ($sourceIds as $sourceId) {
            $this->addSource($sourceId);
        }

        return $this;
    }

    /**
     * Replace all sources with a single one.
     *
     * @param string $sourceId
     * @return self
     * @throws LogicException when the vertex is not in the graph
     */
    public function setSource(string $sourceId): self
    {
        return $this->setSources([$sourceId]);
    }

    /**
     * Get the destination vertex ids; the i-th destination is paired with the i-th source.
     *
     * @return array<string>
     */
    public function getDestinations(): array
    {
        return $this->destinations;
    }

    /**
     * Append a destination vertex.
     *
     * @param string $destinationId
     * @return self
     * @throws LogicException when the vertex is not in the graph
     */
    public function addDestination(string $destinationId): self
    {
        if (!$this->getGraph()->hasVertex($destinationId)) {
            throw new LogicException("Destination Vertex [{$destinationId}] must exist in Graph!");
        }

        $this->destinations[] = $destinationId;

        return $this;
    }

    /**
     * Replace all destinations.
     *
     * @param array<string> $destinationIds
     * @return self
     * @throws LogicException when a vertex is not in the graph
     */
    public function setDestinations(array $destinationIds): self
    {
        $this->destinations = [];
        foreach ($destinationIds as $destinationId) {
            $this->addDestination($destinationId);
        }

        return $this;
    }

    /**
     * Replace all destinations with a single one.
     *
     * @param string $destinationId
     * @return self
     * @throws LogicException when the vertex is not in the graph
     */
    public function setDestination(string $destinationId): self
    {
        return $this->setDestinations([$destinationId]);
    }

    /**
     * Get the exact number of edges every walk must have (null = no exact length).
     *
     * @return int|null
     */
    public function getSteps(): ?int
    {
        return $this->steps;
    }

    /**
     * Require walks of exactly $steps edges; null removes the restriction.
     *
     * @param int|null $steps
     * @return self
     * @throws LogicException when $steps is below 1
     */
    public function setSteps(?int $steps = null): self
    {
        if ($steps !== null && $steps < 1) {
            throw new LogicException('Steps must be a positive integer equal to or greater than 1!');
        }
        $this->steps = $steps;

        return $this;
    }

    /**
     * Get the minimum number of edges per walk (the declared ?int is kept for BC; it is never null).
     *
     * @return int|null
     */
    public function getMinSteps(): ?int
    {
        return $this->minSteps;
    }

    /**
     * Set the minimum number of edges per walk.
     *
     * @param int $minSteps
     * @return self
     * @throws LogicException when below 1 or above the max steps
     */
    public function setMinSteps(int $minSteps): self
    {
        if ($minSteps < 1) {
            throw new LogicException('Min Steps must be a positive integer equal to or greater than 1!');
        }
        if ($this->getMaxSteps() !== null && $minSteps > $this->getMaxSteps()) {
            throw new LogicException('Min Steps must be less than or equal to Max Steps!');
        }
        $this->minSteps = $minSteps;

        return $this;
    }

    /**
     * Get the maximum number of edges per walk (null = unlimited).
     *
     * @return int|null
     */
    public function getMaxSteps(): ?int
    {
        return $this->maxSteps;
    }

    /**
     * Set the maximum number of edges per walk.
     *
     * @param int $maxSteps
     * @return self
     * @throws LogicException when below 1 or below the min steps
     */
    public function setMaxSteps(int $maxSteps): self
    {
        if ($maxSteps < 1) {
            throw new LogicException('Max Steps must be a positive integer equal to or greater than 1!');
        }
        if ($this->getMinSteps() !== null && $maxSteps < $this->getMinSteps()) {
            throw new LogicException('Max Steps must be equal to or greater than Min Steps!');
        }
        $this->maxSteps = $maxSteps;

        return $this;
    }

    /**
     * Get all found walks, sorted by weight, edge count and vertex path.
     *
     * @return array<Walk>
     */
    public function getResults(): array
    {
        if ($this->sortPending) {
            $this->sortResults();
        }

        return $this->results;
    }

    /**
     * Walks whose total weight is strictly greater than $threshold.
     *
     * Does NOT trigger the deferred sort: walks come in the current internal
     * order, which is unspecified (not necessarily sorted) after
     * calculateTotalWeight(). Keys are reindexed (0..n-1, array_values semantics).
     *
     * @param float $threshold
     * @return array<Walk>
     */
    public function getResultsWithTotalWeightAbove(float $threshold): array
    {
        $heavierWalks = [];
        foreach ($this->results as $walk) {
            if ($walk->getTotalWeight() > $threshold) {
                $heavierWalks[] = $walk;
            }
        }

        return $heavierWalks;
    }

    /**
     * Count the found walks (does not trigger the deferred sort).
     *
     * @return int
     */
    public function countResults(): int
    {
        return count($this->results);
    }

    /**
     * Find every walk from each source to its paired destination within the step limits.
     *
     * @return self
     * @throws LogicException when sources/destinations are missing or unpaired, or the
     *                        source/destination pair contradicts the walk type
     * @throws Exception
     */
    public function calculate(): self
    {
        if (empty($this->getSources())) {
            throw new LogicException('Sources must be set before calculating!');
        }

        if (empty($this->getDestinations())) {
            throw new LogicException('Destinations must be set before calculating!');
        }

        if (count($this->getSources()) !== count($this->getDestinations())) {
            throw new LogicException('The number of sources must exactly match the number of destinations!');
        }

        $walkClass = static::TRAVERSE_TYPE;
        $rules = [
            'repeatVertices' => constant($walkClass . '::REPEAT_VERTICES'),
            'repeatEdges'    => constant($walkClass . '::REPEAT_EDGES'),
            'isLoop'         => constant($walkClass . '::IS_LOOP'),
        ];

        $sourceCount = count($this->sources);
        for ($i = 0; $i < $sourceCount; $i++) {
            $sourceId = $this->sources[$i];
            $destinationId = $this->destinations[$i];

            if ($rules['isLoop'] && $sourceId !== $destinationId) {
                throw new LogicException("For loop traversals, the source and destination MUST be identical.");
            }

            if (!$rules['isLoop'] && $sourceId === $destinationId) {
                throw new LogicException("For non-loop traversals, the source and destination CANNOT be identical.");
            }
        }

        if (($rules['repeatVertices'] || $rules['repeatEdges']) && $this->maxSteps === null && $this->steps === null) {
            throw new LogicException(
                'Traversals that allow repeating elements (Walk/Trail/Circuit) must have a strictly defined setMaxSteps() or setSteps() limit to prevent mathematically infinite loops.'
            );
        }

        $this->invalidateResultCaches();

        // per-call adjacency cache (vertexId => [neighborId => edgeIds]); a local, so it is never serialized
        $adjacency = [];

        for ($i = 0; $i < $sourceCount; $i++) {
            $sourceId = $this->sources[$i];
            $destinationId = $this->destinations[$i];

            $pathVertices = [$sourceId];
            $pathEdges = [];
            $visitedVertices = [$sourceId => true];
            $visitedEdges = [];

            $this->dfs(
                $sourceId,
                $destinationId,
                $pathVertices,
                $pathEdges,
                $visitedVertices,
                $visitedEdges,
                0,
                $rules,
                $adjacency
            );
        }

        return $this;
    }

    // ------------------------------------------------------------------
    // Total weight, sorting and extremes
    // ------------------------------------------------------------------

    /**
     * Recomputes the total weight of every walk from the current edge weights.
     *
     * Every edge weight is read once and applied to all walks; the sum runs in
     * edge order from 0.0 so the result is bit-identical to Walk::calculateTotalWeight().
     * The sort is deferred until getResults()/sortResults() needs it, and the
     * longest/shortest walk are captured meanwhile so they stay available.
     *
     * @return void
     * @throws OutOfBoundsException when a walk uses an edge that is no longer in the graph
     */
    public function calculateTotalWeight(): void
    {
        $weights = $this->readAllWeights();

        $totals = [];
        foreach ($this->results as $key => $walk) {
            $totals[$key] = $walk->applyEdgeWeights($weights);
        }

        $this->resultsSorted = false;
        $this->sortPending = true;
        $this->captureExtremes($totals);
    }

    /**
     * Recomputes only the walks that use at least one of the given edges.
     *
     * Pass every edge whose weight changed since the last recalculation: the
     * results are then the same as after calculateTotalWeight(), bit for bit.
     * Walks that use none of the given edges are not looked at, so a change that
     * is not passed leaves their totals stale.
     *
     * The sort is deferred, and the longest/shortest walk are only searched for
     * when asked. An empty array changes nothing.
     *
     * @param array<string> $changedEdgeIds
     * @return int number of walks recomputed
     * @throws OutOfBoundsException when an id is not in the graph (no walk is changed then),
     *                              or an affected walk uses an edge that is no longer in the graph
     */
    public function updateTotalWeightForEdges(array $changedEdgeIds): int
    {
        if ($changedEdgeIds === []) {
            return 0;
        }

        $changed = array_flip($changedEdgeIds); // duplicates collapse into one key
        $edges = $this->graph->getEdges();
        $unknown = array_diff_key($changed, $edges);
        if ($unknown !== []) {
            throw new OutOfBoundsException('Edge [' . array_key_first($unknown) . '] does not exist in the graph.');
        }

        // with every edge given, every walk is affected: no need to merge the index
        $affectedWalks = count($changed) === count($edges) ? $this->results : $this->walksUsing($changed);

        // before the totals change, so an exception below cannot leave a stale order behind
        $this->resultsSorted = false;
        $this->sortPending = true;
        $this->invalidateResultCaches();

        $weights = $this->readWeightsFor($affectedWalks);
        foreach ($affectedWalks as $walk) {
            $walk->applyEdgeWeights($weights);
        }

        return count($affectedWalks);
    }

    /**
     * @param array<string, mixed> $edgeIds edge ids as keys
     * @return array<int, Walk> every walk that uses at least one of the edges, once
     */
    private function walksUsing(array $edgeIds): array
    {
        if ($this->walksByEdge === []) {
            $this->walksByEdge = $this->buildWalksByEdge();
        }

        $walks = [];
        foreach ($edgeIds as $edgeId => $_) {
            $walks += $this->walksByEdge[$edgeId] ?? [];
        }

        return $walks;
    }

    /**
     * @return array<string, array<int, Walk>> edge id => the walks using it
     */
    private function buildWalksByEdge(): array
    {
        $walksByEdge = [];
        $walkNumber = 0;
        foreach ($this->results as $walk) {
            foreach ($walk->getEdges() as $edgeId) {
                $walksByEdge[$edgeId][$walkNumber] = $walk; // a repeated edge lands on the same key
            }
            $walkNumber++;
        }

        return $walksByEdge;
    }

    /**
     * Current weight of at least every edge the given walks use.
     *
     * For a few walks only their own edges are looked up. For many, reading the
     * whole graph once is cheaper, as calculateTotalWeight() does.
     *
     * @param array<int, Walk> $walks
     * @return array<string, float> edge id => weight
     * @throws OutOfBoundsException when a walk uses an edge that is no longer in the graph
     */
    private function readWeightsFor(array $walks): array
    {
        if (count($walks) * self::FULL_READ_FACTOR >= $this->graph->countEdges()) {
            return $this->readAllWeights();
        }

        $weights = [];
        foreach ($walks as $walk) {
            foreach ($walk->getEdges() as $edgeId) {
                if (!isset($weights[$edgeId])) {
                    $weights[$edgeId] = $this->graph->getEdge($edgeId)->getWeight();
                }
            }
        }

        return $weights;
    }

    /**
     * @return array<string, float> edge id => weight
     */
    private function readAllWeights(): array
    {
        $weights = [];
        foreach ($this->graph->getEdges() as $edgeId => $edge) {
            $weights[$edgeId] = $edge->getWeight();
        }

        return $weights;
    }

    /**
     * The first walk of the sorted order; answered without sorting while the sort is pending.
     *
     * @return Walk|null
     */
    public function getShortestResult(): ?Walk
    {
        if ($this->countResults() === 0) {
            return null;
        }

        if ($this->sortPending) {
            return $this->extremesValid ? $this->cachedShortest : $this->scanExtreme(false);
        }

        if (! $this->resultsSorted) {
            $this->sortResults();
        }

        return $this->results[0];
    }

    /**
     * The last walk of the sorted order; answered without sorting while the sort is pending.
     *
     * @return Walk|null
     */
    public function getLongestResult(): ?Walk
    {
        if ($this->countResults() === 0) {
            return null;
        }

        if ($this->sortPending) {
            return $this->extremesValid ? $this->cachedLongest : $this->scanExtreme(true);
        }

        if (! $this->resultsSorted) {
            $this->sortResults();
        }

        return $this->results[$this->countResults() - 1];
    }

    /**
     * Sorts by total weight, then edge count, then vertex path, ascending.
     * Exact ties keep their previous relative order (the original index is the
     * last sort key), which is what the legacy stable usort() produced.
     * array_multisort over plain columns is much faster than a usort callback.
     *
     * @return self
     */
    public function sortResults(): self
    {
        if ($this->results !== []) {
            $ranks = $this->pathRanks === [] ? $this->buildPathRanks() : $this->pathRanks;
            $weights = [];
            $originalKeys = [];
            foreach ($this->results as $key => $walk) {
                $weights[] = $walk->getTotalWeight();
                $originalKeys[] = $key;
            }

            $results = array_values($this->results);
            // $ranks is reordered along with $results, so it stays aligned
            array_multisort(
                $weights, SORT_NUMERIC, SORT_ASC,
                $ranks, SORT_NUMERIC, SORT_ASC,
                $originalKeys, SORT_NUMERIC, SORT_ASC, // last key: keeps ties stable
                $results
            );
            $this->results = $results;
            $this->pathRanks = $ranks;
        }

        $this->resultsSorted = true;
        $this->sortPending = false;
        $this->invalidateResultCaches();

        return $this;
    }

    /**
     * Dense rank per walk (list aligned with array_values($results)) by edge
     * count, then vertex path compared like strcmp(). Replaces two key columns
     * (and their per-walk method calls) in every later sort by one integer.
     *
     * @return array<int, int>
     */
    private function buildPathRanks(): array
    {
        $counts = [];
        $paths = [];
        $originalPositions = [];
        foreach ($this->results as $walk) {
            $counts[] = $walk->countEdges();
            $paths[] = $walk->getVertexPath();
            $originalPositions[] = count($originalPositions);
        }

        // sorts $originalPositions along with the two key columns
        array_multisort($counts, SORT_NUMERIC, SORT_ASC, $paths, SORT_STRING, SORT_ASC, $originalPositions);

        $ranks = [];
        $rank = 0;
        $previousCount = $previousPath = null;
        foreach ($originalPositions as $sortedPosition => $original) {
            // walks equal on (edge count, path) share a rank
            if ($counts[$sortedPosition] !== $previousCount || $paths[$sortedPosition] !== $previousPath) {
                $rank++;
                $previousCount = $counts[$sortedPosition];
                $previousPath = $paths[$sortedPosition];
            }
            $ranks[$original] = $rank;
        }
        ksort($ranks);

        return $ranks;
    }

    /**
     * Same ordering as sortResults(): weight, then edge count, then vertex path.
     */
    private function compareWalks(Walk $first, Walk $second): int
    {
        $firstWeight = $first->getTotalWeight();
        $secondWeight = $second->getTotalWeight();
        if ($firstWeight == $secondWeight) {
            $firstEdgeCount = $first->countEdges();
            $secondEdgeCount = $second->countEdges();
            if ($firstEdgeCount == $secondEdgeCount) {
                return strcmp($first->getVertexPath(), $second->getVertexPath());
            }

            return $firstEdgeCount <=> $secondEdgeCount;
        }

        return $firstWeight <=> $secondWeight;
    }

    /**
     * O(n) scan for the first/last element of the sorted order without sorting,
     * for a pending sort without captured extremes (after
     * updateTotalWeightForEdges() or unserialize()). It goes through
     * captureExtremes(), so the answer is the one calculateTotalWeight() would
     * have captured, and it is kept for the next call.
     *
     * Only called with a non-empty result set.
     */
    private function scanExtreme(bool $longest): Walk
    {
        $totals = [];
        foreach ($this->results as $key => $walk) {
            $totals[$key] = $walk->getTotalWeight();
        }
        $this->captureExtremes($totals);

        /** @var Walk $extreme captureExtremes() sets both for a non-empty result set */
        $extreme = $longest ? $this->cachedLongest : $this->cachedShortest;

        return $extreme;
    }

    /**
     * Longest (max, exact ties -> last) and shortest (min, exact ties -> first),
     * with the same ordering as compareWalks().
     *
     * max()/min() and array_keys() run in C and leave only the walks tied on
     * the extreme total for the full comparator. NaN (or INF - INF) breaks
     * their semantics, so then every walk goes through compareWalks().
     *
     * @param array<int, float> $totals total weight per walk, keyed like $results
     */
    private function captureExtremes(array $totals): void
    {
        if ($totals === []) {
            $this->invalidateResultCaches();

            return;
        }

        $sum = array_sum($totals);
        if (is_nan($sum)) {
            $this->captureExtremesByFullScan();

            return;
        }

        $max = max($totals);
        $min = min($totals);
        $longest = $this->pickExtreme(array_keys($totals, $max, true), true);
        $shortest = $this->pickExtreme(array_keys($totals, $min, true), false);

        $this->cachedLongest = $longest;
        $this->cachedShortest = $shortest;
        $this->extremesValid = true;
    }

    /**
     * Starts from the first candidate; comparing it with itself yields 0 and keeps it.
     *
     * @param array<int, int> $candidateKeys keys of $results tied on the extreme total, in current order (never empty: max()/min() come from the same totals)
     */
    private function pickExtreme(array $candidateKeys, bool $longest): Walk
    {
        $best = $this->results[$candidateKeys[0]];
        foreach ($candidateKeys as $key) {
            $walk = $this->results[$key];
            $comparison = $this->compareWalks($walk, $best);
            if ($longest ? $comparison >= 0 : $comparison < 0) {
                $best = $walk;
            }
        }

        return $best;
    }

    /**
     * Fallback when totals cannot be ranked with max()/min(): one pass using
     * compareWalks() for everything but strict weight differences.
     *
     * Starts from the first walk; comparing it with itself is a tie that keeps it.
     */
    private function captureExtremesByFullScan(): void
    {
        $first = reset($this->results);
        if ($first === false) {
            $this->invalidateResultCaches();

            return;
        }

        $longest = $shortest = $first;
        $longestWeight = $shortestWeight = $first->getTotalWeight();
        foreach ($this->results as $walk) {
            $weight = $walk->getTotalWeight();
            // "!($a < $b)" rather than "$a >= $b": a NaN weight counts as a tie and goes to compareWalks()
            if ($weight > $longestWeight || (!($weight < $longestWeight) && $this->compareWalks($walk, $longest) >= 0)) {
                $longest = $walk;
                $longestWeight = $weight;
            }
            if ($weight < $shortestWeight || (!($weight > $shortestWeight) && $this->compareWalks($walk, $shortest) < 0)) {
                $shortest = $walk;
                $shortestWeight = $weight;
            }
        }
        $this->cachedLongest = $longest;
        $this->cachedShortest = $shortest;
        $this->extremesValid = true;
    }

    /**
     * The result set changed: drop the extremes cache.
     */
    private function invalidateResultCaches(): void
    {
        $this->extremesValid = false;
        $this->cachedLongest = $this->cachedShortest = null;
    }

    /**
     * The walks themselves changed (appended or replaced): the rank column and
     * the edge index no longer match them. Reordering alone does not need this.
     */
    private function invalidateWalkIndexes(): void
    {
        $this->pathRanks = [];
        $this->walksByEdge = [];
    }

    // ------------------------------------------------------------------
    // Depth-first search
    // ------------------------------------------------------------------

    /**
     * Outgoing adjacency of a vertex, built once per calculate() through the
     * regular Graph lookups so neighbour/edge order and every legacy quirk
     * (self-loops, undirected edges, ...) are preserved exactly.
     *
     * @param string $vertexId
     * @param array<string, array<string, array<string>>> $adjacency cache, filled on demand
     * @return array<string, array<string>> neighborId => ordered edge ids
     */
    private function adjacencyOf(string $vertexId, array &$adjacency): array
    {
        if (isset($adjacency[$vertexId])) {
            return $adjacency[$vertexId];
        }

        $list = [];
        foreach ($this->graph->getOutgoingNeighbors($vertexId) as $neighborId => $_) {
            $neighborId = (string) $neighborId;
            $edgeIds = [];
            foreach ($this->graph->getOutgoingEdgesTo($vertexId, $neighborId) as $edgeId => $__) {
                $edgeIds[] = (string) $edgeId;
            }
            $list[$neighborId] = $edgeIds;
        }

        return $adjacency[$vertexId] = $list;
    }

    /**
     * @param string $currentVertex
     * @param string $targetVertex
     * @param array<string> $pathVertices
     * @param array<string> $pathEdges
     * @param array<string, bool> $visitedVertices
     * @param array<string, bool> $visitedEdges
     * @param int $depth
     * @param array{repeatVertices: bool, repeatEdges: bool, isLoop: bool} $rules
     * @param array<string, array<string, array<string>>> $adjacency
     * @return void
     * @throws Exception
     */
    private function dfs(
        string $currentVertex,
        string $targetVertex,
        array &$pathVertices,
        array &$pathEdges,
        array &$visitedVertices,
        array &$visitedEdges,
        int $depth,
        array $rules,
        array &$adjacency
    ): void {
        if ($this->steps !== null && $depth > $this->steps) {
            return;
        }

        if ($this->maxSteps !== null && $depth > $this->maxSteps) {
            return;
        }

        $minRequired = $this->steps ?? $this->minSteps;

        if ($depth >= $minRequired && $currentVertex === $targetVertex) {
            if ($this->steps === null || $depth === $this->steps) {
                $this->buildAndStoreWalk($pathVertices, $pathEdges);
            }

            if ($rules['isLoop'] && !$rules['repeatVertices']) {
                return;
            }
        }

        foreach ($this->adjacencyOf($currentVertex, $adjacency) as $neighborId => $edgeIds) {
            $neighborId = (string) $neighborId;

            foreach ($edgeIds as $edgeId) {
                if (!$rules['repeatEdges'] && isset($visitedEdges[$edgeId])) {
                    continue;
                }

                if (!$rules['repeatVertices'] && isset($visitedVertices[$neighborId])) {
                    if (!($rules['isLoop'] && $neighborId === $pathVertices[0])) {
                        continue;
                    }
                }

                $pathVertices[] = $neighborId;
                $pathEdges[] = $edgeId;

                $wasEdgeVisited = isset($visitedEdges[$edgeId]);
                $visitedEdges[$edgeId] = true;

                $wasVertexVisited = isset($visitedVertices[$neighborId]);
                $visitedVertices[$neighborId] = true;

                $this->dfs(
                    $neighborId,
                    $targetVertex,
                    $pathVertices,
                    $pathEdges,
                    $visitedVertices,
                    $visitedEdges,
                    $depth + 1,
                    $rules,
                    $adjacency
                );

                array_pop($pathVertices);
                array_pop($pathEdges);

                if (!$wasEdgeVisited) {
                    unset($visitedEdges[$edgeId]);
                }

                if (!$wasVertexVisited) {
                    unset($visitedVertices[$neighborId]);
                }
            }
        }
    }

    /**
     * @param array<string> $pathVertices
     * @param array<string> $pathEdges
     * @return void
     * @throws Exception
     */
    private function buildAndStoreWalk(array $pathVertices, array $pathEdges): void
    {
        if ($this->sortPending) {
            // keep the legacy "sorted prefix + appended walks" order
            $this->sortResults();
        }

        $class = static::TRAVERSE_TYPE;
        /** @var Walk $walk */
        $walk = new $class($this->graph);

        // the DFS already enforces the repeat/loop rules, so skip the re-validation
        $walk->initializeFromTrustedPath($pathVertices, $pathEdges);
        $this->results[] = $walk;
        $this->resultsSorted = false;
        $this->invalidateResultCaches();
        $this->invalidateWalkIndexes();
    }

    // ------------------------------------------------------------------
    // Serialization
    //
    // The walks are written in the packed column format (see WalkResultsCodec);
    // older blobs (2.1.x and 2.2.0-dev) are still readable. The caches
    // ($cachedLongest, $cachedShortest, $extremesValid, $pathRanks, $walksByEdge)
    // are never written: they are derived from $results and rebuilt on demand.
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = [
            'graph' => $this->graph,
            'sources' => $this->sources,
            'destinations' => $this->destinations,
            'steps' => $this->steps,
            'minSteps' => $this->minSteps,
            'maxSteps' => $this->maxSteps,
            'resultsSorted' => $this->resultsSorted,
            'sortPending' => $this->sortPending,
        ];
        $data += WalkResultsCodec::pack($this->results, $this->graph);

        $extra = SerializationSupport::extraState($this, self::class);
        if ($extra !== []) {
            $data['x'] = $extra;
        }

        return $data;
    }

    /**
     * Reads the packed format and every older one: the 2.1.x default object
     * serialization and the 2.2.0-dev one both arrive as a property array with
     * mangled keys, and their walks were already restored by Walk::__unserialize()
     * because nested objects finish first.
     *
     * @param array<string, mixed> $data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        $legacyPrefix = "\0" . self::class . "\0";

        if (array_key_exists($legacyPrefix . 'graph', $data)) {
            $state = WalkResultsCodec::legacyState($data, $legacyPrefix);
            $extra = $state['extra'];
            unset($state['extra']);
        } else {
            $state = $data;
            $state['results'] = WalkResultsCodec::unpack($data, $data['graph']);
            $extra = $data['x'] ?? [];
        }

        $this->graph = $state['graph'];
        $this->sources = $state['sources'];
        $this->destinations = $state['destinations'];
        $this->steps = $state['steps'];
        $this->minSteps = $state['minSteps'];
        $this->maxSteps = $state['maxSteps'];
        $this->resultsSorted = $state['resultsSorted'];
        $this->sortPending = $state['sortPending'];
        $this->results = $state['results'];
        $this->invalidateWalkIndexes();

        SerializationSupport::restoreExtraState($this, $extra);

        // PHP skips __wakeup() once __unserialize() exists; keep it working for subclasses
        if (method_exists($this, '__wakeup')) {
            $this->__wakeup();
        }
    }
}
