<?php

namespace Graphita\Graphita\Support;

use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use ReflectionClass;
use ReflectionMethod;
use UnexpectedValueException;

/**
 * Reads and writes the walk list of a WalkFindingAlgorithm in its serialized form.
 *
 * Packed format (2.2.0+): the walks are stored as parallel columns instead of one
 * object per walk (about 5x smaller and much faster to restore). The columns are
 * positional, by walk index:
 *
 *   count  number of walks
 *   class  class of the first walk, the default for all walks
 *   sep    [idSeparator, listSeparator], or null when packing is disabled
 *   v, e   vertex ids / edge ids of every walk. The ids of one walk are joined by
 *          the id separator, the walks by the list separator. The separators are
 *          two control characters that occur in no vertex/edge id, so the lists
 *          split back exactly.
 *   w      total weights as little-endian doubles (pack 'e*'), bit-exact
 *   a, f, c  sparse (only walks that need them): attributes, flags (see FLAG_*),
 *          class when it differs from the first walk's
 *   o      sparse: walks that cannot be packed losslessly, kept as normal objects
 *          (their slots in v, e and w are empty placeholders)
 *
 * A walk is packed only when all its state lives in Walk's own properties and its
 * class has no serialization hooks of its own. Everything else falls back to an
 * object entry in "o". When no two separators are available (or an id is empty)
 * no walk is packed at all.
 *
 * Legacy formats (2.1.x and 2.2.0-dev) serialize the algorithm as a plain property
 * array with mangled keys. Their walks are already restored objects, one string
 * per id occurrence; legacyState() shares one string per id (memory only).
 *
 * Only the walk list is handled here. The algorithm's own state and its derived
 * caches stay with WalkFindingAlgorithm, and extra state added by subclasses is
 * handled by SerializationSupport.
 *
 * @internal
 */
final class WalkResultsCodec
{
    /** Bits of the packed per-walk flag column (set = the walk lacks that state). */
    private const FLAG_NOT_STARTED = 1;

    private const FLAG_NOT_FINISHED = 2;

    /**
     * @var array<string, bool>
     */
    private static array $packableClasses = [];

    /**
     * @var array<string, Walk>
     */
    private static array $prototypes = [];

    private function __construct()
    {
    }

    /**
     * @param array<Walk> $results
     * @return array<string, mixed> the walk columns described on the class
     */
    public static function pack(array $results, Graph $graph): array
    {
        $separators = self::idSeparators($graph);
        $baseKeys = SerializationSupport::declaredKeys(Walk::class);
        $defaultClass = null;
        $vertexLists = [];
        $edgeLists = [];
        $weights = [];
        $attributes = [];
        $flags = [];
        $classes = [];
        $objects = [];

        $walkCount = 0;
        foreach ($results as $walk) {
            $class = get_class($walk);
            $defaultClass ??= $class;

            // a walk is packable only if all its state lives in Walk's own properties
            $packable = $separators !== null
                && self::isPackableClass($class)
                && array_diff_key((array) $walk, $baseKeys) === [];

            if ($packable) {
                [$vertexList, $edgeList, $weights[], $walkAttributes, $started, $finished] = $walk->exportPacked($separators[0]);
                $vertexLists[] = $vertexList;
                $edgeLists[] = $edgeList;
                if ($walkAttributes !== []) {
                    $attributes[$walkCount] = $walkAttributes;
                }
                if (!$started || !$finished) {
                    $flags[$walkCount] = ($started ? 0 : self::FLAG_NOT_STARTED) | ($finished ? 0 : self::FLAG_NOT_FINISHED);
                }
                if ($class !== $defaultClass) {
                    $classes[$walkCount] = $class;
                }
            } else {
                $vertexLists[] = '';
                $edgeLists[] = '';
                $weights[] = 0.0;
                $objects[$walkCount] = $walk;
            }
            $walkCount++;
        }

        $columns = [
            'class' => $defaultClass,
            'sep' => $separators,
            'count' => $walkCount,
            'v' => $separators === null ? '' : implode($separators[1], $vertexLists),
            'e' => $separators === null ? '' : implode($separators[1], $edgeLists),
            'w' => $walkCount === 0 ? '' : pack('e*', ...$weights),
        ];
        foreach (['a' => $attributes, 'f' => $flags, 'c' => $classes, 'o' => $objects] as $key => $sparse) {
            if ($sparse !== []) {
                $columns[$key] = $sparse;
            }
        }

        return $columns;
    }

    /**
     * Counterpart of pack(): rebuilds the walks from the columns.
     *
     * @param array<string, mixed> $data serialized data holding the walk columns
     * @return array<Walk>
     */
    public static function unpack(array $data, Graph $graph): array
    {
        $walkCount = $data['count'];
        if ($walkCount === 0) {
            return [];
        }

        $canonical = self::canonicalIds($graph);
        $defaultClass = $data['class'];
        $objects = $data['o'] ?? [];
        $attributes = $data['a'] ?? [];
        $flags = $data['f'] ?? [];
        $classes = $data['c'] ?? [];

        // only read when the blob is packed; an unpacked blob keeps every walk in $objects
        $separator = '';
        $vertexLists = $edgeLists = $weights = [];
        if ($data['sep'] !== null) {
            [$separator, $listSeparator] = $data['sep'];
            $vertexLists = explode($listSeparator, $data['v']);
            $edgeLists = explode($listSeparator, $data['e']);
            /** @var array<int, float> $unpackedWeights */
            $unpackedWeights = unpack('e*', $data['w']);
            $weights = array_values($unpackedWeights);
        }

        $results = [];
        for ($i = 0; $i < $walkCount; $i++) {
            if (isset($objects[$i])) {
                $results[] = $objects[$i];
                continue;
            }

            $vertexIds = $vertexLists[$i] === '' ? [] : explode($separator, $vertexLists[$i]);
            foreach ($vertexIds as $position => $id) {
                $vertexIds[$position] = $canonical[$id] ?? $id;
            }
            $edgeIds = $edgeLists[$i] === '' ? [] : explode($separator, $edgeLists[$i]);
            foreach ($edgeIds as $position => $id) {
                $edgeIds[$position] = $canonical[$id] ?? $id;
            }

            $walkFlags = $flags[$i] ?? 0;
            $walk = clone self::walkPrototype($classes[$i] ?? $defaultClass);
            $walk->restorePacked(
                $graph,
                $vertexIds,
                $edgeIds,
                $weights[$i],
                $attributes[$i] ?? [],
                ($walkFlags & self::FLAG_NOT_STARTED) === 0,
                ($walkFlags & self::FLAG_NOT_FINISHED) === 0
            );
            $results[] = $walk;
        }

        return $results;
    }

    /**
     * Reads the property array of a legacy (2.1.x / 2.2.0-dev) blob. The walks are
     * returned with their ids interned; the caller assigns every value itself.
     *
     * @param array<string, mixed> $data mangled property array of an older version
     * @param string $prefix private-property prefix of the algorithm class ("\0Class\0")
     * @return array{graph: Graph, sources: array<string>, destinations: array<string>, steps: ?int, minSteps: int, maxSteps: ?int, results: array<Walk>, resultsSorted: bool, sortPending: bool, extra: array<string, mixed>}
     *         "extra" holds the entries that belong to subclasses
     */
    public static function legacyState(array $data, string $prefix): array
    {
        $graph = $data[$prefix . 'graph'];
        $results = $data[$prefix . 'results'] ?? [];

        if ($results !== []) {
            // old blobs hold a separate string per id occurrence: share one per id (memory only)
            $canonical = self::canonicalIds($graph);
            foreach ($results as $walk) {
                if ($walk instanceof Walk) {
                    $walk->internIds($canonical);
                }
            }
        }

        return [
            'graph' => $graph,
            'sources' => $data[$prefix . 'sources'] ?? [],
            'destinations' => $data[$prefix . 'destinations'] ?? [],
            'steps' => $data[$prefix . 'steps'] ?? null,
            'minSteps' => $data[$prefix . 'minSteps'] ?? 1,
            'maxSteps' => $data[$prefix . 'maxSteps'] ?? null,
            'results' => $results,
            'resultsSorted' => $data[$prefix . 'resultsSorted'] ?? false,
            'sortPending' => $data[$prefix . 'sortPending'] ?? false,
            'extra' => SerializationSupport::foreignEntries($data, $prefix),
        ];
    }

    /**
     * One shared string per vertex/edge id (id => id), so restored walks do not
     * each hold their own copy of every id.
     *
     * @return array<string|int, string>
     */
    private static function canonicalIds(Graph $graph): array
    {
        $canonical = [];
        foreach ($graph->getVertices() as $key => $_) {
            $canonical[$key] = (string) $key;
        }
        foreach ($graph->getEdges() as $key => $_) {
            $canonical[$key] = (string) $key;
        }

        return $canonical;
    }

    /**
     * Two distinct control characters that occur in no vertex/edge id: the first
     * joins the ids of one walk, the second joins walks. Null when two are not
     * available or an id is empty; walks are then serialized as plain objects.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function idSeparators(Graph $graph): ?array
    {
        $available = array_fill_keys(["\x1f", "\x1e", "\x1d", "\x1c", "\x1b"], true);
        foreach ([$graph->getVertices(), $graph->getEdges()] as $items) {
            foreach ($items as $key => $_) {
                $key = (string) $key;
                if ($key === '') {
                    return null;
                }
                foreach ($available as $candidate => $isFree) {
                    if ($isFree && strpos($key, (string) $candidate) !== false) {
                        $available[$candidate] = false;
                    }
                }
            }
        }

        $free = array_keys(array_filter($available));

        return count($free) >= 2 ? [(string) $free[0], (string) $free[1]] : null;
    }

    /**
     * Can walks of this class be stored as packed records? Only when the class
     * has no serialization hooks of its own (those would be bypassed).
     * Extra properties are checked per walk, see pack().
     *
     * @param class-string $class
     */
    private static function isPackableClass(string $class): bool
    {
        if (isset(self::$packableClasses[$class])) {
            return self::$packableClasses[$class];
        }

        $packable = $class === Walk::class || is_subclass_of($class, Walk::class);
        if ($packable) {
            foreach (['__serialize', '__unserialize', '__sleep', '__wakeup', '__clone'] as $hook) {
                if (method_exists($class, $hook) && (new ReflectionMethod($class, $hook))->class !== Walk::class) {
                    $packable = false;
                    break;
                }
            }
        }

        return self::$packableClasses[$class] = $packable;
    }

    /**
     * An uninitialized walk of $class to clone from (its constructor never runs).
     * The class name comes from the serialized data, so it is validated.
     */
    private static function walkPrototype(string $class): Walk
    {
        if (isset(self::$prototypes[$class])) {
            return self::$prototypes[$class];
        }

        if (!class_exists($class) || ($class !== Walk::class && !is_subclass_of($class, Walk::class))) {
            throw new UnexpectedValueException('Invalid walk class in serialized data.');
        }

        return self::$prototypes[$class] = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
