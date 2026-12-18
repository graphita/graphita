<?php

namespace Graphita\Graphita\Walks;

use Exception;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Support\SerializationSupport;
use Graphita\Graphita\Traits\AttributesHandlerTrait;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;

class Walk
{
    private Graph $graph;

    /**
     * @var array<string>
     */
    private array $vertexIds = [];

    /**
     * @var array<string>
     */
    private array $edgeIds = [];

    private bool $started = false;

    private bool $finished = false;

    private float $totalWeight = 0.0;

    /**
     * Lazily cached implode('-', $vertexIds); null when not computed / invalidated.
     */
    private ?string $vertexPath = null;

    const REPEAT_VERTICES = true;

    const REPEAT_EDGES = true;

    const IS_LOOP = false;

    use AttributesHandlerTrait;

    /**
     * Construct a new Walk instance.
     *
     * @param Graph $graph
     * @param array<string|int, mixed> $attributes
     */
    public function __construct(Graph $graph, array $attributes = [])
    {
        $this->graph = $graph;
        $this->setAttributes($attributes);
    }

    /**
     * Compact serialization: short keys, and the derived vertex-path cache is
     * left out (it is rebuilt lazily). State added by subclasses is kept under
     * 'x' (mangled key => value).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = [
            'g' => $this->graph,
            'v' => $this->vertexIds,
            'e' => $this->edgeIds,
            's' => $this->started,
            'f' => $this->finished,
            'w' => $this->totalWeight,
            'a' => $this->attributes,
        ];

        $extra = SerializationSupport::extraState($this, self::class);
        if ($extra !== []) {
            $data['x'] = $extra;
        }

        return $data;
    }

    /**
     * Accepts both the compact format and the legacy (< 2.2.0) property array,
     * whose keys are mangled ("\0Class\0name" private, "\0*\0name" protected).
     *
     * @param array<string, mixed> $data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        $prefix = "\0" . self::class . "\0";

        if (array_key_exists($prefix . 'graph', $data)) {
            $this->graph = $data[$prefix . 'graph'];
            $this->vertexIds = $data[$prefix . 'vertexIds'] ?? [];
            $this->edgeIds = $data[$prefix . 'edgeIds'] ?? [];
            $this->started = $data[$prefix . 'started'] ?? false;
            $this->finished = $data[$prefix . 'finished'] ?? false;
            $this->totalWeight = (float) ($data[$prefix . 'totalWeight'] ?? 0.0);
            $this->attributes = $data[$prefix . 'attributes'] ?? [];

            $extra = SerializationSupport::foreignEntries($data, $prefix);
        } else {
            $this->graph = $data['g'];
            $this->vertexIds = $data['v'];
            $this->edgeIds = $data['e'];
            $this->started = $data['s'];
            $this->finished = $data['f'];
            $this->totalWeight = $data['w'];
            $this->attributes = $data['a'];
            $extra = $data['x'] ?? [];
        }

        $this->vertexPath = null;
        SerializationSupport::restoreExtraState($this, $extra);

        // __wakeup is skipped by PHP once __unserialize exists; keep it working for subclasses
        if (method_exists($this, '__wakeup')) {
            $this->__wakeup();
        }
    }

    /**
     * Plain-array snapshot used by WalkFindingAlgorithm's packed serialization.
     *
     * @internal
     * @param string $separator joins the vertex ids and the edge ids
     * @return array{0: string, 1: string, 2: float, 3: array<string|int, mixed>, 4: bool, 5: bool}
     */
    public function exportPacked(string $separator): array
    {
        return [
            implode($separator, $this->vertexIds),
            implode($separator, $this->edgeIds),
            $this->totalWeight,
            $this->attributes,
            $this->started,
            $this->finished,
        ];
    }

    /**
     * Restore state on an instance created without its constructor
     * (counterpart of exportPacked()).
     *
     * @internal
     * @param Graph $graph
     * @param array<string> $vertexIds
     * @param array<string> $edgeIds
     * @param float $totalWeight
     * @param array<string|int, mixed> $attributes
     * @param bool $started
     * @param bool $finished
     * @return void
     */
    public function restorePacked(Graph $graph, array $vertexIds, array $edgeIds, float $totalWeight, array $attributes, bool $started, bool $finished): void
    {
        $this->graph = $graph;
        $this->vertexIds = $vertexIds;
        $this->edgeIds = $edgeIds;
        $this->totalWeight = $totalWeight;
        $this->attributes = $attributes;
        $this->started = $started;
        $this->finished = $finished;
    }

    /**
     * Get the graph associated with this walk.
     *
     * @return Graph
     */
    public function getGraph(): Graph
    {
        return $this->graph;
    }

    /**
     * Check if the walk allows repeating vertices.
     *
     * @return bool
     */
    public function canRepeatVertices(): bool
    {
        return static::REPEAT_VERTICES;
    }

    /**
     * Check if the walk allows repeating edges.
     *
     * @return bool
     */
    public function canRepeatEdges(): bool
    {
        return static::REPEAT_EDGES;
    }

    /**
     * Check if the walk is explicitly a loop.
     *
     * @return bool
     */
    public function isLoop(): bool
    {
        return static::IS_LOOP;
    }

    /**
     * Check if the walk has started.
     *
     * @return bool
     */
    public function isStarted(): bool
    {
        return $this->started;
    }

    /**
     * Check if the walk has finished.
     *
     * @return bool
     */
    public function isFinished(): bool
    {
        return $this->finished;
    }

    /**
     * Get all steps (interleaved vertex IDs and edge IDs).
     *
     * @return array<string>
     */
    public function getSteps(): array
    {
        $steps = [];
        foreach ($this->vertexIds as $index => $vertexId) {
            $steps[] = $vertexId;
            if (isset($this->edgeIds[$index])) {
                $steps[] = $this->edgeIds[$index];
            }
        }
        return $steps;
    }

    /**
     * Count the total number of steps (vertices + edges).
     *
     * @return int
     */
    public function countSteps(): int
    {
        return count($this->vertexIds) + count($this->edgeIds);
    }

    /**
     * Get the ID of the first vertex in the walk.
     *
     * @return string
     * @throws Exception
     */
    public function getFirstStep(): string
    {
        if ($this->isStarted()) {
            return $this->vertexIds[0];
        }

        throw new Exception('Walk is not Started !');
    }

    /**
     * Get the ID of the last vertex in the walk.
     *
     * @return string
     * @throws Exception
     */
    public function getLastStep(): string
    {
        if ($this->isStarted()) {
            /** @var string $lastVertexId a started walk always has at least one vertex */
            $lastVertexId = end($this->vertexIds);
            return $lastVertexId;
        }

        throw new Exception('Walk is not Started !');
    }

    /**
     * Get the total weight of the walk.
     *
     * @return float
     */
    public function getTotalWeight(): float
    {
        return $this->totalWeight;
    }

    /**
     * Recompute the total weight by looking up every edge in the graph.
     * Slower than applyEdgeWeights() for many walks, which reuses one weight map.
     *
     * @return void
     */
    public function calculateTotalWeight(): void
    {
        $this->totalWeight = 0.0;
        foreach ($this->getEdges() as $edgeId) {
            $this->totalWeight += $this->graph->getEdge($edgeId)->getWeight();
        }
    }

    /**
     * Set the total weight from a pre-read map of edge weights (edge id => weight).
     * Sums in edge order starting from 0.0, bit-identical to calculateTotalWeight().
     *
     * @param array<string|int, float|int> $weights
     * @return float the total that was stored, so callers need no second getTotalWeight() call
     * @throws OutOfBoundsException when an edge of this walk is missing from the map
     */
    public function applyEdgeWeights(array $weights): float
    {
        $total = 0.0;
        foreach ($this->edgeIds as $edgeId) {
            // isset() (not array_key_exists) is deliberate: it is faster and weights are never null
            if (!isset($weights[$edgeId])) {
                throw new OutOfBoundsException("Edge [{$edgeId}] does not exist in the graph.");
            }
            $total += $weights[$edgeId];
        }
        $this->totalWeight = $total;

        return $total;
    }

    /**
     * Vertex IDs joined with '-' (cached until the vertices change).
     *
     * @return string
     */
    public function getVertexPath(): string
    {
        return $this->vertexPath ??= implode('-', $this->vertexIds);
    }

    /**
     * Get an array of all vertex IDs in the walk.
     *
     * @return array<string>
     */
    public function getVertices(): array
    {
        return $this->vertexIds;
    }

    /**
     * Count the total number of vertices in the walk.
     *
     * @return int
     */
    public function countVertices(): int
    {
        return count($this->vertexIds);
    }

    /**
     * Get an array of all edge IDs in the walk.
     *
     * @return array<string>
     */
    public function getEdges(): array
    {
        return $this->edgeIds;
    }

    /**
     * Count the total number of edges in the walk.
     *
     * @return int
     */
    public function countEdges(): int
    {
        return count($this->edgeIds);
    }

    /**
     * Initialize a finished walk from a path that is already known to be valid
     * (used by the finding algorithms, which enforce the walk rules themselves).
     * Total weight is accumulated exactly like addStep() does.
     *
     * @internal
     * @param array<string> $vertexIds
     * @param array<string> $edgeIds
     * @return void
     */
    public function initializeFromTrustedPath(array $vertexIds, array $edgeIds): void
    {
        $total = 0.0;
        foreach ($edgeIds as $edgeId) {
            $total += $this->graph->getEdge($edgeId)->getWeight();
        }

        $this->vertexIds = $vertexIds;
        $this->edgeIds = $edgeIds;
        $this->started = true;
        $this->finished = true;
        $this->vertexPath = null;
        $this->totalWeight = $total;
    }

    /**
     * Replace id strings with the canonical instances from $canonical (id => id),
     * so many walks share one string per id. Memory optimization only.
     *
     * @internal
     * @param array<string|int, string> $canonical
     * @return void
     */
    public function internIds(array $canonical): void
    {
        foreach ($this->vertexIds as $i => $id) {
            $this->vertexIds[$i] = $canonical[$id] ?? $id;
        }
        foreach ($this->edgeIds as $i => $id) {
            $this->edgeIds[$i] = $canonical[$id] ?? $id;
        }
    }

    /**
     * Start the walk at a specific vertex.
     *
     * @param string $sourceVertexId
     * @return void
     * @throws Exception when the walk already started, or the vertex is invalid
     */
    public function start(string $sourceVertexId): void
    {
        if ($this->isStarted()) {
            throw new Exception('Walk started before !');
        }

        $this->addStep($sourceVertexId);
    }

    /**
     * Finish the walk, optionally adding a final destination vertex.
     *
     * @param string|null $destinationVertexId
     * @param string|null $throughEdgeId
     * @return void
     * @throws Exception
     */
    public function finish(?string $destinationVertexId = null, ?string $throughEdgeId = null): void
    {
        if ($destinationVertexId) {
            $this->addStep($destinationVertexId, $throughEdgeId);
        }

        if (empty($this->vertexIds)) {
            $this->finished = true;
            return;
        }

        $firstVertex = $this->vertexIds[0];
        $lastVertex = end($this->vertexIds);

        if ($this->isLoop() && empty($this->edgeIds)) {
            throw new Exception('A loop must traverse at least one edge!');
        }

        if ($this->isLoop() && $firstVertex !== $lastVertex) {
            throw new Exception('Source Vertex and Destination Vertex must be Equal for a loop!');
        }

        if (!$this->isLoop() && $firstVertex === $lastVertex) {
            throw new Exception("Source Vertex and Destination Vertex shouldn't be Equal for this path type!");
        }

        $this->finished = true;
    }

    /**
     * Add the next vertex to the walk, optionally specifying the edge.
     *
     * @param string $nextVertexId
     * @param string|null $throughEdgeId
     * @return bool|void true for the first step (the start vertex), nothing afterwards
     * @throws Exception when the step breaks a walk rule (finished walk, no edge, repeated vertex/edge, ambiguous edge)
     * @throws LogicException when the vertex or edge is not in the walk's graph
     */
    public function addStep(string $nextVertexId, ?string $throughEdgeId = null)
    {
        if (!$this->getGraph()->hasVertex($nextVertexId)) {
            throw new LogicException('Vertices must be in the same Graph!');
        }

        if ($throughEdgeId && !$this->getGraph()->hasEdge($throughEdgeId)) {
            throw new LogicException('Edges must be in the same Graph!');
        }

        if ($this->isFinished()) {
            throw new Exception('Walk is finished before!');
        }

        if (!$this->isStarted()) {
            $this->vertexIds[] = $nextVertexId;
            $this->vertexPath = null;
            $this->started = true;
            return true;
        }

        /** @var string $prevVertexId a started walk always has at least one vertex */
        $prevVertexId = end($this->vertexIds);

        if (!$this->graph->hasOutgoingNeighbor($prevVertexId, $nextVertexId)) {
            throw new Exception('Prev Vertex has no Edges to new Vertex!');
        }

        $nextEdges = $this->graph->getOutgoingEdgesTo($prevVertexId, $nextVertexId);

        if ($throughEdgeId !== null && !isset($nextEdges[$throughEdgeId])) {
            throw new Exception('The provided throughEdgeId is not a valid outgoing edge between these vertices!');
        }

        if (count($nextEdges) > 1 && $throughEdgeId === null) {
            throw new Exception('There are multiple Edges between Prev Vertex and Next Vertex. You must specify throughEdgeId!');
        }

        if (count($nextEdges) === 1 && $throughEdgeId === null) {
            $throughEdgeId = array_key_first($nextEdges);
        }

        $isNextVertexDuplicate = in_array($nextVertexId, $this->vertexIds, true);

        if (
            (!$this->canRepeatVertices() && $isNextVertexDuplicate) &&
            !($this->isLoop() && $this->vertexIds[0] === $nextVertexId)
        ) {
            throw new Exception("You can't Repeat Vertex!");
        }

        $isNextEdgeDuplicate = in_array($throughEdgeId, $this->edgeIds, true);

        if (!$this->canRepeatEdges() && $isNextEdgeDuplicate) {
            throw new Exception("You can't Repeat Edge!");
        }

        // array_key_first() yields int for numeric-string ids; kept as-is to preserve the strict in_array() semantics above.
        $this->edgeIds[] = $throughEdgeId; // @phpstan-ignore assign.propertyType (null case is rejected right below)
        $this->vertexIds[] = $nextVertexId;
        $this->vertexPath = null;

        if ($throughEdgeId === null) {
            throw new InvalidArgumentException('You must provide a valid Edge ID to complete this step.');
        }

        $this->totalWeight += $this->graph->getEdge((string) $throughEdgeId)->getWeight();
    }
}