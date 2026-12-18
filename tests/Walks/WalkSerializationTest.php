<?php

namespace Graphita\Graphita\Tests\Walks;

use Graphita\Graphita\Algorithms\CircuitFindingAlgorithm;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;
use Graphita\Graphita\Algorithms\TrailFindingAlgorithm;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class ExtraPropsWalk extends Walk
{
    private string $secret = 'initial';
    protected array $note = [];
    public ?string $label = null;

    public function setExtras(string $secret, array $note, ?string $label): void
    {
        $this->secret = $secret;
        $this->note = $note;
        $this->label = $label;
    }

    public function extras(): array
    {
        return [$this->secret, $this->note, $this->label];
    }
}

class WakeupWalk extends Walk
{
    public int $woken = 0;

    public function __wakeup()
    {
        $this->woken++;
    }
}

class WalkSerializationTest extends TestCase
{
    private function graph(): Graph
    {
        $g = new Graph();
        foreach (['A', 'B', 'C'] as $v) {
            $g->createVertex($v, ['n' => $v]);
        }
        $g->createDirectedEdge('A', 'B', ['p' => 1])->setWeight(1.5);
        $g->createDirectedEdge('A', 'B')->setWeight(2.5);
        $g->createDirectedEdge('B', 'C')->setWeight(0.25);
        $g->createDirectedEdge('C', 'A')->setWeight(4.0);
        $g->createUndirectedEdge('B', 'C')->setWeight(0.75);

        return $g;
    }

    public function finders(): array
    {
        return [
            'walk' => [WalkFindingAlgorithm::class, 'A', 'C', null, 4],
            'path' => [PathFindingAlgorithm::class, 'A', 'C', null, null],
            'trail' => [TrailFindingAlgorithm::class, 'A', 'C', null, 5],
            'circuit' => [CircuitFindingAlgorithm::class, 'A', 'A', null, 5],
            'cycle' => [CycleFindingAlgorithm::class, 'A', 'A', null, null],
        ];
    }

    /** @dataProvider finders */
    public function testRoundTripForAllWalkTypes(string $class, string $src, string $dst, $steps, $max): void
    {
        $algo = new $class($this->graph());
        $algo->setSource($src)->setDestination($dst);
        if ($max !== null) {
            $algo->setMaxSteps($max);
        }
        $algo->calculate();
        $this->assertGreaterThan(0, $algo->countResults());
        foreach ($algo->getResults() as $i => $walk) {
            $walk->setAttribute('i', $i);
        }

        $copy = unserialize(serialize($algo));

        $this->assertSame(count($algo->getResults()), count($copy->getResults()));
        foreach ($algo->getResults() as $i => $walk) {
            $other = $copy->getResults()[$i];
            $this->assertSame(get_class($walk), get_class($other));
            $this->assertSame($walk->getVertices(), $other->getVertices());
            $this->assertSame($walk->getEdges(), $other->getEdges());
            $this->assertSame($walk->getTotalWeight(), $other->getTotalWeight());
            $this->assertSame($walk->getAttributes(), $other->getAttributes());
            $this->assertSame($walk->isStarted(), $other->isStarted());
            $this->assertSame($walk->isFinished(), $other->isFinished());
            $this->assertSame($walk->getVertexPath(), $other->getVertexPath());
            $this->assertSame($copy->getGraph(), $other->getGraph());
        }
        $this->assertSame($algo->getLongestResult()->getVertexPath(), $copy->getLongestResult()->getVertexPath());
    }

    public function testSharedGraphAndLiveWeights(): void
    {
        $algo = new WalkFindingAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMaxSteps(2)->calculate();
        $copy = unserialize(serialize($algo));

        foreach ($copy->getResults() as $walk) {
            $this->assertSame($copy->getGraph(), $walk->getGraph());
        }

        foreach ($copy->getGraph()->getEdges() as $edge) {
            $edge->setWeight(10.0);
        }
        $copy->calculateTotalWeight();
        foreach ($copy->getResults() as $walk) {
            $this->assertSame(10.0 * $walk->countEdges(), $walk->getTotalWeight());
        }
    }

    public function testCompactFormatDoesNotStoreVertexPath(): void
    {
        $algo = new WalkFindingAlgorithm($this->graph());
        $algo->setSource('A')->setDestination('C')->setMaxSteps(2)->calculate();
        $walk = $algo->getResults()[0];
        $walk->getVertexPath();

        $data = $walk->__serialize();
        $this->assertSame(['g', 'v', 'e', 's', 'f', 'w', 'a'], array_keys($data));
        $this->assertStringNotContainsString('vertexPath', serialize($walk));
    }

    public function testSubclassExtraPropertiesRoundTrip(): void
    {
        $g = $this->graph();
        $walk = new ExtraPropsWalk($g, ['k' => 'v']);
        $walk->start('A');
        $walk->addStep('B', 'Edge_1');
        $walk->setExtras('s3cret', ['x' => 1], 'lbl');

        $copy = unserialize(serialize($walk));

        $this->assertSame(['s3cret', ['x' => 1], 'lbl'], $copy->extras());
        $this->assertSame(['A', 'B'], $copy->getVertices());
        $this->assertSame(['k' => 'v'], $copy->getAttributes());
        $this->assertSame(1.5, $copy->getTotalWeight());
    }

    public function testSubclassExtraPropertiesFromLegacyBlob(): void
    {
        $g = $this->graph();
        $w = Walk::class;
        $legacy = [
            "\0{$w}\0graph" => $g,
            "\0{$w}\0vertexIds" => ['A', 'B'],
            "\0{$w}\0edgeIds" => ['Edge_1'],
            "\0{$w}\0started" => true,
            "\0{$w}\0finished" => true,
            "\0{$w}\0totalWeight" => 1.5,
            "\0{$w}\0attributes" => ['k' => 'v'],
            "\0" . ExtraPropsWalk::class . "\0secret" => 'old-secret',
            "\0*\0note" => ['n'],
            'label' => 'old-label',
        ];

        $walk = (new ReflectionClass(ExtraPropsWalk::class))->newInstanceWithoutConstructor();
        $walk->__unserialize($legacy);

        $this->assertSame(['old-secret', ['n'], 'old-label'], $walk->extras());
        $this->assertSame(['A', 'B'], $walk->getVertices());
        $this->assertSame(['Edge_1'], $walk->getEdges());
        $this->assertSame($g, $walk->getGraph());
        $this->assertSame(['k' => 'v'], $walk->getAttributes());
        $this->assertTrue($walk->isFinished());

        // and the re-serialized compact form still carries them
        $again = unserialize(serialize($walk));
        $this->assertSame(['old-secret', ['n'], 'old-label'], $again->extras());
    }

    public function testSubclassWakeupStillCalled(): void
    {
        $walk = new WakeupWalk($this->graph());
        $copy = unserialize(serialize($walk));
        $this->assertSame(1, $copy->woken);
    }

    public function testLegacyFixtureV212(): void
    {
        $dir = __DIR__ . '/../fixtures';
        $expected = json_decode(file_get_contents($dir . '/v2.1.2-cycle-finder.json'), true);
        $algo = unserialize(file_get_contents($dir . '/v2.1.2-cycle-finder.ser'));

        $this->assertInstanceOf(CycleFindingAlgorithm::class, $algo);
        $results = $algo->getResults();
        $this->assertCount(count($expected['results']), $results);

        foreach ($expected['results'] as $i => $exp) {
            $walk = $results[$i];
            $this->assertSame($exp['vertices'], $walk->getVertices());
            $this->assertSame($exp['edges'], $walk->getEdges());
            $this->assertSame($exp['weight'], $walk->getTotalWeight());
            $this->assertSame($exp['attributes'], $walk->getAttributes());
            $this->assertSame($algo->getGraph(), $walk->getGraph());
        }

        $longest = $algo->getLongestResult();
        $this->assertSame($expected['longest']['vertices'], $longest->getVertices());
        $this->assertSame($expected['longest']['edges'], $longest->getEdges());
        $this->assertSame($expected['longest']['weight'], $longest->getTotalWeight());

        $graph = $algo->getGraph();
        foreach ($expected['edgeWeights'] as $id => $weight) {
            $this->assertSame($weight, $graph->getEdge((string) $id)->getWeight());
            $this->assertSame($expected['edgeAttributes'][$id], $graph->getEdge((string) $id)->getAttributes());
        }
        foreach ($expected['vertexAttributes'] as $id => $attrs) {
            $this->assertSame($attrs, $graph->getVertex((string) $id)->getAttributes());
        }

        // live weights are seen through the shared graph
        foreach ($graph->getEdges() as $edge) {
            $edge->setWeight(1.0);
        }
        $algo->calculateTotalWeight();
        foreach ($algo->getResults() as $walk) {
            $this->assertSame((float) $walk->countEdges(), $walk->getTotalWeight());
        }

        // re-serialize (new format) and read it back
        $again = unserialize(serialize($algo));
        $this->assertSame(
            array_map(fn($w) => [$w->getVertices(), $w->getEdges(), $w->getTotalWeight(), $w->getAttributes()], $algo->getResults()),
            array_map(fn($w) => [$w->getVertices(), $w->getEdges(), $w->getTotalWeight(), $w->getAttributes()], $again->getResults())
        );
        foreach ($again->getResults() as $walk) {
            $this->assertSame($again->getGraph(), $walk->getGraph());
        }
    }
}
