<?php

namespace Graphita\Graphita\Algorithms;

use Exception;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Support\SerializationSupport;
use Graphita\Graphita\Support\WalkResultsCodec;
use Graphita\Graphita\Walks\Walk;
use LogicException;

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
     * it together with $results, so it stays valid across sorts; null = rebuild
     * lazily. Derived data: never serialized.
     *
     * @var array<int, int>|null
     */
    private ?array $pathRanks = null;

    const TRAVERSE_TYPE = Walk::class;

    /**
     * @param Graph $graph
     */
    public function __construct(Graph $graph)
    {
        $this->graph = $graph;
    }

    /**
     * @return Graph
     */
    public function getGraph(): Graph
    {
        return $this->graph;
    }

    /**
     * @return array<string>
     */
    public function getSources(): array
    {
        return $this->sources;
    }

    /**
     * @param string $sourceId
     * @return self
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
     * @param array<string> $sourceIds
     * @return self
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
     * @param string $sourceId
     * @return self
     */
    public function setSource(string $sourceId): self
    {
        return $this->setSources([$sourceId]);
    }

    /**
     * @return array<string>
     */
    public function getDestinations(): array
    {
        return $this->destinations;
    }

    /**
     * @param string $destinationId
     * @return self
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
     * @param array<string> $destinationIds
     * @return self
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
     * @param string $destinationId
     * @return self
     */
    public function setDestination(string $destinationId): self
    {
        return $this->setDestinations([$destinationId]);
    }

    /**
     * @return int|null
     */
    public function getSteps(): ?int
    {
        return $this->steps;
    }

    /**
     * @param int|null $steps
     * @return self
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
     * @return int|null
     */
    public function getMinSteps(): ?int
    {
        return $this->minSteps;
    }

    /**
     * @param int $minSteps
     * @return self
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
     * @return int|null
     */
    public function getMaxSteps(): ?int
    {
        return $this->maxSteps;
    }

    /**
     * @param int $maxSteps
     * @return self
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
        $out = [];
        foreach ($this->results as $walk) {
            if ($walk->getTotalWeight() > $threshold) {
                $out[] = $walk;
            }
        }

        return $out;
    }

    /**
     * @return int
     */
    public function countResults(): int
    {
        return count($this->results);
    }

    /**
     * @return self
     * @throws LogicException|Exception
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
     * @throws \OutOfBoundsException when a walk uses an edge that is no longer in the graph
     */
    public function calculateTotalWeight(): void
    {
        $weights = [];
        foreach ($this->graph->getEdges() as $id => $edge) {
            $weights[$id] = $edge->getWeight();
        }

        $totals = [];
        foreach ($this->results as $key => $walk) {
            $totals[$key] = $walk->applyEdgeWeights($weights);
        }

        $this->resultsSorted = false;
        $this->sortPending = true;
        $this->captureExtremes($totals);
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
            $ranks = $this->pathRanks ?? $this->buildPathRanks();
            $weights = [];
            $index = [];
            foreach ($this->results as $i => $walk) {
                $weights[] = $walk->getTotalWeight();
                $index[] = $i;
            }

            $results = array_values($this->results);
            // $ranks is reordered along with $results, so it stays aligned
            array_multisort(
                $weights, SORT_NUMERIC, SORT_ASC,
                $ranks, SORT_NUMERIC, SORT_ASC,
                $index, SORT_NUMERIC, SORT_ASC,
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
        $index = [];
        foreach ($this->results as $walk) {
            $counts[] = $walk->countEdges();
            $paths[] = $walk->getVertexPath();
            $index[] = count($index);
        }

        array_multisort($counts, SORT_NUMERIC, SORT_ASC, $paths, SORT_STRING, SORT_ASC, $index);

        $ranks = [];
        $rank = 0;
        $previousCount = $previousPath = null;
        foreach ($index as $position => $original) {
            if ($counts[$position] !== $previousCount || $paths[$position] !== $previousPath) {
                $rank++;
                $previousCount = $counts[$position];
                $previousPath = $paths[$position];
            }
            $ranks[$original] = $rank;
        }
        ksort($ranks);

        return $ranks;
    }

    /**
     * Same ordering as sortResults(): weight, then edge count, then vertex path.
     */
    private function compareWalks(Walk $a, Walk $b): int
    {
        $wa = $a->getTotalWeight();
        $wb = $b->getTotalWeight();
        if ($wa == $wb) {
            $ca = $a->countEdges();
            $cb = $b->countEdges();
            if ($ca == $cb) {
                return strcmp($a->getVertexPath(), $b->getVertexPath());
            }

            return $ca <=> $cb;
        }

        return $wa <=> $wb;
    }

    /**
     * O(n) scan for the first/last element of the sorted order without sorting
     * or mutating. Ties go to the later walk for "longest" and the earlier one
     * for "shortest", matching a stable sort.
     */
    private function scanExtreme(bool $longest): Walk
    {
        $best = null;
        foreach ($this->results as $walk) {
            if ($best === null) {
                $best = $walk;
                continue;
            }
            $c = $this->compareWalks($walk, $best);
            if ($longest ? $c >= 0 : $c < 0) {
                $best = $walk;
            }
        }

        return $best;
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
        if ($sum !== $sum) {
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
     * @param array<int> $candidateKeys keys of $results tied on the extreme total, in current order
     */
    private function pickExtreme(array $candidateKeys, bool $longest): Walk
    {
        $best = null;
        foreach ($candidateKeys as $key) {
            $walk = $this->results[$key];
            if ($best === null) {
                $best = $walk;
                continue;
            }
            $c = $this->compareWalks($walk, $best);
            if ($longest ? $c >= 0 : $c < 0) {
                $best = $walk;
            }
        }

        return $best;
    }

    /**
     * Fallback when totals cannot be ranked with max()/min(): one pass using
     * compareWalks() for everything but strict weight differences.
     */
    private function captureExtremesByFullScan(): void
    {
        $longest = $shortest = null;
        $lw = $sw = 0.0;
        foreach ($this->results as $walk) {
            $w = $walk->getTotalWeight();
            if ($longest === null) {
                $longest = $shortest = $walk;
                $lw = $sw = $w;
                continue;
            }
            if ($w > $lw || (!($w < $lw) && $this->compareWalks($walk, $longest) >= 0)) {
                $longest = $walk;
                $lw = $w;
            }
            if ($w < $sw || (!($w > $sw) && $this->compareWalks($walk, $shortest) < 0)) {
                $shortest = $walk;
                $sw = $w;
            }
        }
        $this->cachedLongest = $longest;
        $this->cachedShortest = $shortest;
        $this->extremesValid = $longest !== null;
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
     * The walks themselves changed (appended or replaced): the rank column no
     * longer matches them. Reordering alone does not need this.
     */
    private function invalidateRanks(): void
    {
        $this->pathRanks = null;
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
     * @param array $rules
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

        $minRequired = $this->steps ?? $this->minSteps ?? 1;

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
        $walk = new $class($this->graph);

        // the DFS already enforces the repeat/loop rules, so skip the re-validation
        $walk->initializeFromTrustedPath($pathVertices, $pathEdges);
        $this->results[] = $walk;
        $this->resultsSorted = false;
        $this->invalidateResultCaches();
        $this->invalidateRanks();
    }

    // ------------------------------------------------------------------
    // Serialization
    //
    // The walks are written in the packed column format (see WalkResultsCodec);
    // older blobs (2.1.x and 2.2.0-dev) are still readable. The caches
    // ($cachedLongest, $cachedShortest, $extremesValid, $pathRanks) are never
    // written: they point into $results, and are cheap to rebuild on demand.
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
        $this->invalidateRanks();

        SerializationSupport::restoreExtraState($this, $extra);

        // PHP skips __wakeup() once __unserialize() exists; keep it working for subclasses
        if (method_exists($this, '__wakeup')) {
            $this->__wakeup();
        }
    }
}
