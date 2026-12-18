<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Graphita\Graphita\Algorithms\CircuitFindingAlgorithm;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;
use Graphita\Graphita\Algorithms\TrailFindingAlgorithm;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Path;
use Graphita\Graphita\Walks\Walk;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class PackedExtraWalk extends Walk
{
    private string $secret = 'initial';
    protected array $note = [];

    public function tag(string $secret, array $note): self
    {
        $this->secret = $secret;
        $this->note = $note;

        return $this;
    }

    public function extras(): array
    {
        return [$this->secret, $this->note];
    }
}

class PackedExtraWalkAlgorithm extends WalkFindingAlgorithm
{
    const TRAVERSE_TYPE = PackedExtraWalk::class;
}

class PackedSubclassAlgorithm extends WalkFindingAlgorithm
{
    public string $label = 'none';
    protected array $options = [];
    private int $counter = 0;
    public int $woken = 0;

    public function configure(string $label, array $options, int $counter): self
    {
        $this->label = $label;
        $this->options = $options;
        $this->counter = $counter;

        return $this;
    }

    public function extras(): array
    {
        return [$this->label, $this->options, $this->counter];
    }

    public function __wakeup()
    {
        $this->woken++;
    }
}

class WalkFindingAlgorithmPackedSerializationTest extends TestCase
{
    private function graph(array $ids = ['A', 'B', 'C']): Graph
    {
        [$a, $b, $c] = $ids;
        $g = new Graph();
        foreach ($ids as $v) {
            $g->createVertex($v, ['n' => $v]);
        }
        $g->createDirectedEdge($a, $b, ['p' => 1])->setWeight(1.5);
        $g->createDirectedEdge($a, $b)->setWeight(2.5); // parallel
        $g->createDirectedEdge($b, $c)->setWeight(0.25);
        $g->createDirectedEdge($c, $a)->setWeight(4.0);
        $g->createUndirectedEdge($b, $c)->setWeight(0.75);

        return $g;
    }

    private function snapshot(WalkFindingAlgorithm $algo): array
    {
        return array_map(fn(Walk $w) => [
            get_class($w), $w->getVertices(), $w->getEdges(), $w->getTotalWeight(), $w->getAttributes(),
            $w->isStarted(), $w->isFinished(),
        ], $algo->getResults());
    }

    public function finders(): array
    {
        return [
            'walk' => [WalkFindingAlgorithm::class, 4, false],
            'path' => [PathFindingAlgorithm::class, null, false],
            'trail' => [TrailFindingAlgorithm::class, 5, false],
            'circuit' => [CircuitFindingAlgorithm::class, 5, true],
            'cycle' => [CycleFindingAlgorithm::class, null, true],
        ];
    }

    /** @dataProvider finders */
    public function testRoundTripWithNumericLookingIds(string $class, ?int $max, bool $loop): void
    {
        foreach ([['A', 'B', 'C'], ['1', '2', '3'], ['007', '1.5', '-4']] as $ids) {
            $algo = new $class($this->graph($ids));
            $algo->setSource($ids[0])->setDestination($loop ? $ids[0] : $ids[2]);
            if ($max !== null) {
                $algo->setMaxSteps($max);
            }
            $algo->calculate();
            $this->assertGreaterThan(0, $algo->countResults());
            foreach ($algo->getResults() as $i => $walk) {
                $walk->setAttribute('i', $i);
            }

            $copy = unserialize(serialize($algo));

            $this->assertSame($this->snapshot($algo), $this->snapshot($copy));
            foreach ($copy->getResults() as $walk) {
                $this->assertSame($copy->getGraph(), $walk->getGraph());
                foreach ($walk->getVertices() as $id) {
                    $this->assertIsString($id);
                }
                foreach ($walk->getEdges() as $id) {
                    $this->assertIsString($id);
                    $this->assertSame($copy->getGraph()->getEdge($id), $copy->getGraph()->getEdges()[$id]);
                }
            }
            $this->assertSame($algo->getLongestResult()->getVertexPath(), $copy->getLongestResult()->getVertexPath());
            $this->assertSame($algo->getShortestResult()->getVertexPath(), $copy->getShortestResult()->getVertexPath());
        }
    }

    public function testLiveWeightsAndLazyCachesAfterUnserialize(): void
    {
        $algo = new WalkFindingAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3)->calculate();
        $algo->calculateTotalWeight(); // builds extremes caches

        $blob = serialize($algo);
        foreach (['cachedLongest', 'cachedShortest', 'extremesValid'] as $cache) {
            $this->assertStringNotContainsString($cache, $blob);
        }

        $copy = unserialize($blob);
        $edges = $copy->getGraph()->getEdges();
        foreach ($edges as $edge) {
            $edge->setWeight(3.0);
        }
        $copy->calculateTotalWeight();
        foreach ($copy->getResults() as $walk) {
            $this->assertSame(3.0 * $walk->countEdges(), $walk->getTotalWeight());
        }

        // recompute again after a single change
        $first = $edges[array_key_first($edges)];
        $first->setWeight(9.0);
        $copy->calculateTotalWeight();
        foreach ($copy->getResults() as $walk) {
            $expected = 0.0;
            foreach ($walk->getEdges() as $id) {
                $expected += $copy->getGraph()->getEdge($id)->getWeight();
            }
            $this->assertSame($expected, $walk->getTotalWeight());
        }
        $results = $copy->getResults();
        $this->assertSame($results[0], $copy->getShortestResult());
        $this->assertSame($results[count($results) - 1], $copy->getLongestResult());
    }

    public function testSortStateRoundTrips(): void
    {
        $algo = new WalkFindingAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3)->calculate();

        // unsorted, never sorted
        $copy = unserialize(serialize($algo));
        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));

        // sort pending (weights recomputed, sort deferred)
        foreach ($algo->getGraph()->getEdges() as $i => $edge) {
            $edge->setWeight((float) (7 - (int) $i % 5));
        }
        $algo->calculateTotalWeight();
        $pending = unserialize(serialize($algo));
        $this->assertSame($algo->getLongestResult()->getVertexPath(), $pending->getLongestResult()->getVertexPath());
        $this->assertSame($algo->getShortestResult()->getVertexPath(), $pending->getShortestResult()->getVertexPath());
        $this->assertSame($this->snapshot($algo), $this->snapshot($pending));

        // sorted
        $algo->sortResults();
        $sorted = unserialize(serialize($algo));
        $this->assertSame($this->snapshot($algo), $this->snapshot($sorted));
        $this->assertSame(
            $this->readProperty($algo, 'resultsSorted'),
            $this->readProperty($sorted, 'resultsSorted')
        );
    }

    public function testEmptyResultsRoundTrip(): void
    {
        $algo = new WalkFindingAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMinSteps(1)->setMaxSteps(1)->calculate();
        $this->assertSame(0, $algo->countResults());
        $copy = unserialize(serialize($algo));
        $this->assertSame(0, $copy->countResults());
        $this->assertSame(['A'], $copy->getSources());
        $this->assertSame(['C'], $copy->getDestinations());
        $this->assertSame(1, $copy->getMaxSteps());
    }

    public function testMixedWalkClassesAndStateFlags(): void
    {
        $g = $this->graph();
        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(2)->calculate();

        $path = new Path($g, ['k' => 'v']);
        $path->start('A');
        $path->finish('B', 'Edge_1');

        $unstarted = new Walk($g, ['u' => 1]);

        $unfinished = new Walk($g);
        $unfinished->start('A');
        $unfinished->addStep('B', 'Edge_2');

        $extra = (new PackedExtraWalk($g, ['e' => true]))->tag('s3cret', ['x' => 1]);
        $extra->start('B');
        $extra->addStep('C', 'Edge_3');

        $results = array_merge($algo->getResults(), [$path, $unstarted, $unfinished, $extra]);
        $this->writeProperty($algo, 'results', $results);

        $copy = unserialize(serialize($algo));
        $copied = $copy->getResults();
        $this->assertCount(count($results), $copied);

        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));
        $n = count($results);
        $this->assertInstanceOf(Path::class, $copied[$n - 4]);
        $this->assertFalse($copied[$n - 3]->isStarted());
        $this->assertFalse($copied[$n - 3]->isFinished());
        $this->assertTrue($copied[$n - 2]->isStarted());
        $this->assertFalse($copied[$n - 2]->isFinished());
        $this->assertInstanceOf(PackedExtraWalk::class, $copied[$n - 1]);
        $this->assertSame(['s3cret', ['x' => 1]], $copied[$n - 1]->extras());
        foreach ($copied as $walk) {
            $this->assertSame($copy->getGraph(), $walk->getGraph());
        }
    }

    public function testWalkSubclassWithExtraPropertiesInsideAlgorithm(): void
    {
        $algo = new PackedExtraWalkAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3)->calculate();
        foreach ($algo->getResults() as $i => $walk) {
            $walk->tag("secret-$i", ['i' => $i]);
        }

        $copy = unserialize(serialize($algo));

        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));
        foreach ($copy->getResults() as $i => $walk) {
            $this->assertInstanceOf(PackedExtraWalk::class, $walk);
            $this->assertSame(["secret-$i", ['i' => $i]], $walk->extras());
            $this->assertSame($copy->getGraph(), $walk->getGraph());
        }
    }

    public function testAlgorithmSubclassWithExtraPropertiesAndWakeup(): void
    {
        $algo = (new PackedSubclassAlgorithm($this->graph()))->configure('lbl', ['o' => [1, 2]], 41);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3)->calculate();

        $copy = unserialize(serialize($algo));

        $this->assertInstanceOf(PackedSubclassAlgorithm::class, $copy);
        $this->assertSame(['lbl', ['o' => [1, 2]], 41], $copy->extras());
        $this->assertSame(1, $copy->woken);
        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));
        foreach ($copy->getResults() as $walk) {
            $this->assertSame($copy->getGraph(), $walk->getGraph());
        }
    }

    public function testAlgorithmSubclassFromLegacyPropertyArray(): void
    {
        $g = $this->graph();
        $base = WalkFindingAlgorithm::class;
        $walk = new Walk($g, ['k' => 'v']);
        $walk->start('A');
        $walk->finish('B', 'Edge_1');

        $legacy = [
            "\0{$base}\0graph" => $g,
            "\0{$base}\0sources" => ['A'],
            "\0{$base}\0destinations" => ['B'],
            "\0{$base}\0steps" => null,
            "\0{$base}\0minSteps" => 1,
            "\0{$base}\0maxSteps" => 3,
            "\0{$base}\0results" => [$walk],
            "\0{$base}\0resultsSorted" => true,
            "\0{$base}\0sortPending" => false,
            'label' => 'old',
            "\0*\0options" => ['x'],
            "\0" . PackedSubclassAlgorithm::class . "\0counter" => 7,
        ];

        $algo = (new ReflectionClass(PackedSubclassAlgorithm::class))->newInstanceWithoutConstructor();
        $algo->__unserialize($legacy);

        $this->assertSame(['old', ['x'], 7], $algo->extras());
        $this->assertSame(['A'], $algo->getSources());
        $this->assertSame(3, $algo->getMaxSteps());
        $this->assertSame(1, $algo->countResults());
        $this->assertSame($g, $algo->getResults()[0]->getGraph());

        // and it re-serializes in the packed format and reads back
        $again = unserialize(serialize($algo));
        $this->assertSame(['old', ['x'], 7], $again->extras());
        $this->assertSame($this->snapshot($algo), $this->snapshot($again));
    }

    public function testIdsContainingSeparatorCharactersStillRoundTrip(): void
    {
        $ids = ["a\x1fb", "c\x1ed", "e\x1df"];
        $algo = new WalkFindingAlgorithm($this->graph($ids));
        $algo->setSource($ids[0])->setDestination($ids[2])->setMaxSteps(3)->calculate();
        $this->assertGreaterThan(0, $algo->countResults());

        $copy = unserialize(serialize($algo));
        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));

        // every candidate separator used by some id: falls back to object entries
        $ids = ["a\x1fb\x1eb\x1dc\x1c\x1b", 'x', 'y'];
        $algo = new WalkFindingAlgorithm($this->graph($ids));
        $algo->setSource($ids[0])->setDestination($ids[2])->setMaxSteps(3)->calculate();
        $copy = unserialize(serialize($algo));
        $this->assertSame($this->snapshot($algo), $this->snapshot($copy));
        foreach ($copy->getResults() as $walk) {
            $this->assertSame($copy->getGraph(), $walk->getGraph());
        }
    }

    public function testWalkOutsideAlgorithmKeepsOwnSerialization(): void
    {
        $g = $this->graph();
        $walk = new Walk($g, ['k' => 'v']);
        $walk->start('A');
        $walk->addStep('B', 'Edge_1');

        $blob = serialize($walk);
        $this->assertStringContainsString('s:1:"g";', $blob);
        $copy = unserialize($blob);
        $this->assertSame(['A', 'B'], $copy->getVertices());
        $this->assertSame(1.5, $copy->getTotalWeight());
    }

    public function testPreChangeV220DevFixture(): void
    {
        $dir = __DIR__ . '/../fixtures';
        $raw = file_get_contents($dir . '/v2.2.0-dev-cycle-finder.ser');
        // the dev format keeps mangled algorithm properties and compact Walk objects
        $this->assertStringContainsString('Algorithms\\WalkFindingAlgorithm' . "\0" . 'results', $raw);
        $this->assertStringContainsString('"Graphita\\Graphita\\Walks\\Cycle":7:{s:1:"g"', $raw);

        $expected = json_decode(file_get_contents($dir . '/v2.2.0-dev-cycle-finder.json'), true);
        $algo = unserialize($raw);

        $this->assertInstanceOf(CycleFindingAlgorithm::class, $algo);
        $results = $algo->getResults();
        $this->assertCount(count($expected['results']), $results);
        foreach ($expected['results'] as $i => $exp) {
            $this->assertInstanceOf(\Graphita\Graphita\Walks\Cycle::class, $results[$i]);
            $this->assertSame($exp['vertices'], $results[$i]->getVertices());
            $this->assertSame($exp['edges'], $results[$i]->getEdges());
            $this->assertSame($exp['weight'], $results[$i]->getTotalWeight());
            $this->assertSame($exp['attributes'], $results[$i]->getAttributes());
            $this->assertSame($algo->getGraph(), $results[$i]->getGraph());
        }
        $longest = $algo->getLongestResult();
        $this->assertSame($expected['longest']['vertices'], $longest->getVertices());
        $this->assertSame($expected['longest']['weight'], $longest->getTotalWeight());

        $graph = $algo->getGraph();
        foreach ($expected['edgeWeights'] as $id => $weight) {
            $this->assertSame($weight, $graph->getEdge((string) $id)->getWeight());
        }

        foreach ($graph->getEdges() as $edge) {
            $edge->setWeight(1.0);
        }
        $algo->calculateTotalWeight();
        foreach ($algo->getResults() as $walk) {
            $this->assertSame((float) $walk->countEdges(), $walk->getTotalWeight());
        }

        $again = unserialize(serialize($algo));
        $this->assertSame($this->snapshot($algo), $this->snapshot($again));
    }

    private function readProperty(object $object, string $name)
    {
        $p = new \ReflectionProperty(WalkFindingAlgorithm::class, $name);
        $p->setAccessible(true);

        return $p->getValue($object);
    }

    private function writeProperty(object $object, string $name, $value): void
    {
        $p = new \ReflectionProperty(WalkFindingAlgorithm::class, $name);
        $p->setAccessible(true);
        $p->setValue($object, $value);
    }
}
