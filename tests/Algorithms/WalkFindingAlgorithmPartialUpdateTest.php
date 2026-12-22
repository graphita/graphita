<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Closure;
use Graphita\Graphita\Algorithms\CircuitFindingAlgorithm;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;
use Graphita\Graphita\Algorithms\TrailFindingAlgorithm;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;

/**
 * updateTotalWeightForEdges(): every check compares with a deep copy of the
 * finder (own graph, same walks in the same order) that runs the full
 * calculateTotalWeight() on the same weights.
 */
class WalkFindingAlgorithmPartialUpdateTest extends TestCase
{
    /** Two quote currencies trading with each other and with every coin; S-T is the hub market. */
    private function marketFinder(int $coins = 12): CycleFindingAlgorithm
    {
        $graph = new Graph();
        $graph->createVertex('S');
        $graph->createVertex('T');
        $markets = [['S', 'T']];
        for ($i = 0; $i < $coins; $i++) {
            $graph->createVertex("C$i");
            $markets[] = ['S', "C$i"];
            $markets[] = ['T', "C$i"];
        }
        foreach ($markets as [$base, $quote]) {
            $graph->createDirectedEdge($base, $quote);
            $graph->createDirectedEdge($quote, $base);
        }

        $finder = new CycleFindingAlgorithm($graph);
        $finder->setSources(['S', 'T'])->setDestinations(['S', 'T'])->setMaxSteps(3)->calculate();

        return $finder;
    }

    /** Small dense graph with parallel and undirected edges, for every walk type. */
    private function denseFinder(string $class): WalkFindingAlgorithm
    {
        $graph = new Graph();
        foreach (['A', 'B', 'C', 'D'] as $id) {
            $graph->createVertex($id);
        }
        foreach ([['A', 'B'], ['A', 'B'], ['B', 'C'], ['C', 'A'], ['B', 'A'], ['A', 'C'], ['C', 'D'], ['D', 'A']] as [$from, $to]) {
            $graph->createDirectedEdge($from, $to);
        }
        $graph->createUndirectedEdge('B', 'D');

        $isLoop = constant($class::TRAVERSE_TYPE . '::IS_LOOP');
        /** @var WalkFindingAlgorithm $finder */
        $finder = new $class($graph);
        $finder->setSource('A')->setDestination($isLoop ? 'A' : 'C')->setMaxSteps(5)->calculate();

        return $finder;
    }

    private function deepCopy(WalkFindingAlgorithm $finder): WalkFindingAlgorithm
    {
        return unserialize(serialize($finder));
    }

    private function randomWeight(): float
    {
        switch (mt_rand(0, 11)) {
            case 0:
                return (float) -PHP_INT_MAX; // how the application disables an edge
            case 1:
                return INF;
            case 2:
            case 3:
                return (float) mt_rand(0, 2); // provokes ties
            default:
                return mt_rand(-100000, 100000) / 997;
        }
    }

    /**
     * Change $count random edges in both graphs.
     *
     * @return array<string> the changed edge ids
     */
    private function changeWeights(int $count, WalkFindingAlgorithm $partial, WalkFindingAlgorithm $full): array
    {
        $ids = array_keys($partial->getGraph()->getEdges());
        shuffle($ids);
        $ids = array_slice($ids, 0, $count);
        foreach ($ids as $id) {
            $weight = $this->randomWeight();
            $partial->getGraph()->getEdge($id)->setWeight($weight);
            $full->getGraph()->getEdge($id)->setWeight($weight);
        }

        return $ids;
    }

    /** Edges plus the raw bytes of the total: exact float comparison, also for NAN and -0.0. */
    private function fingerprint(?Walk $walk): string
    {
        $this->assertNotNull($walk);

        return implode(',', $walk->getEdges()) . '=' . bin2hex(pack('E', $walk->getTotalWeight()));
    }

    private function fingerprints(array $walks): array
    {
        return array_map(fn (Walk $walk) => $this->fingerprint($walk), $walks);
    }

    /** @param bool $sort false leaves the sort pending, so later rounds build on the unsorted state */
    private function assertSameState(WalkFindingAlgorithm $full, WalkFindingAlgorithm $partial, bool $sort, string $message): void
    {
        $this->assertSame($this->fingerprint($full->getLongestResult()), $this->fingerprint($partial->getLongestResult()), "longest, $message");
        $this->assertSame($this->fingerprint($full->getShortestResult()), $this->fingerprint($partial->getShortestResult()), "shortest, $message");
        foreach ([-INF, 0.0, 50.0] as $threshold) {
            $this->assertSame(
                $this->fingerprints($full->getResultsWithTotalWeightAbove($threshold)),
                $this->fingerprints($partial->getResultsWithTotalWeightAbove($threshold)),
                "above $threshold, $message"
            );
        }
        if ($sort) {
            $this->assertSame($this->fingerprints($full->getResults()), $this->fingerprints($partial->getResults()), "results, $message");
        }
    }

    private function assertRandomRoundsMatch(WalkFindingAlgorithm $partial, WalkFindingAlgorithm $full, int $rounds, string $message): void
    {
        $edgeCount = $partial->getGraph()->countEdges();
        for ($round = 0; $round < $rounds; $round++) {
            $count = [1, 2, 4, intdiv($edgeCount, 2), $edgeCount][$round % 5];
            $partial->updateTotalWeightForEdges($this->changeWeights($count, $partial, $full));
            $full->calculateTotalWeight();
            $this->assertSameState($full, $partial, $round % 3 === 0, "$message, round $round");
        }
        $this->assertSame($this->fingerprints($full->getResults()), $this->fingerprints($partial->getResults()), $message);
    }

    public function finderClasses(): array
    {
        return [
            'walk (repeats edges)' => [WalkFindingAlgorithm::class],
            'trail' => [TrailFindingAlgorithm::class],
            'path' => [PathFindingAlgorithm::class],
            'circuit' => [CircuitFindingAlgorithm::class],
            'cycle' => [CycleFindingAlgorithm::class],
        ];
    }

    /** @dataProvider finderClasses */
    public function testRandomRoundsMatchFullRecalculation(string $class)
    {
        mt_srand(42);
        $partial = $this->denseFinder($class);

        $this->assertRandomRoundsMatch($partial, $this->deepCopy($partial), 100, $class);
    }

    public function testRandomRoundsOnMarketGraphMatchFullRecalculation()
    {
        mt_srand(43);
        $partial = $this->marketFinder();

        $this->assertRandomRoundsMatch($partial, $this->deepCopy($partial), 200, 'market');
    }

    public function testMatchesAfterCalculateAppendsWalks()
    {
        mt_srand(44);
        $partial = $this->marketFinder();
        $full = $this->deepCopy($partial);
        $this->assertRandomRoundsMatch($partial, $full, 5, 'before');

        $partial->calculate();
        $full->calculate();

        $this->assertSame(2 * $this->marketFinder()->countResults(), $partial->countResults());
        $this->assertRandomRoundsMatch($partial, $full, 30, 'after');
    }

    public function testMatchesAfterUnserialize()
    {
        mt_srand(45);
        $original = $this->marketFinder();
        $full = $this->deepCopy($original);
        $this->assertRandomRoundsMatch($original, $full, 4, 'before');
        // leave a sort pending, so that state is restored too
        $original->updateTotalWeightForEdges($this->changeWeights(2, $original, $full));
        $full->calculateTotalWeight();

        $this->assertRandomRoundsMatch($this->deepCopy($original), $full, 30, 'restored');
    }

    public function testLegacyBlobCanBeUpdated()
    {
        $blob = file_get_contents(__DIR__ . '/../fixtures/v2.1.2-cycle-finder.ser');
        /** @var WalkFindingAlgorithm $partial */
        $partial = unserialize($blob);
        /** @var WalkFindingAlgorithm $full */
        $full = unserialize($blob);

        mt_srand(46);
        $this->assertRandomRoundsMatch($partial, $full, 20, 'legacy blob');
    }

    public function testIndexIsNotSerialized()
    {
        $partial = $this->marketFinder();
        $full = $this->deepCopy($partial);
        $partial->updateTotalWeightForEdges(['Edge_1', 'Edge_3']);
        $full->calculateTotalWeight();

        $this->assertSame(serialize($full), serialize($partial));
    }

    public function testCountsEveryAffectedWalkOnce()
    {
        $finder = $this->marketFinder(12);
        // cycles through S-T or T-S: both 2-cycles, and 4 triangles per coin
        $this->assertSame(2 + 4 * 12, $finder->updateTotalWeightForEdges(['Edge_1', 'Edge_2']));
        // S-C0 and C0-S: one 2-cycle, and the 4 triangles S-T-C0
        $this->assertSame(5, $finder->updateTotalWeightForEdges(['Edge_3', 'Edge_4']));
        $this->assertSame($finder->countResults(), $finder->updateTotalWeightForEdges(array_keys($finder->getGraph()->getEdges())));
    }

    public function testDuplicateIdsCountOnce()
    {
        $finder = $this->marketFinder();

        $this->assertSame(
            $finder->updateTotalWeightForEdges(['Edge_3']),
            $finder->updateTotalWeightForEdges(['Edge_3', 'Edge_3', 'Edge_3'])
        );
    }

    /** A large batch must not silently refresh walks the caller did not ask for. */
    public function testWalksWithoutAGivenEdgeAreLeftAlone()
    {
        $finder = $this->marketFinder();
        foreach ($finder->getGraph()->getEdges() as $edge) {
            $edge->setWeight(7.0);
        }
        $finder->updateTotalWeightForEdges(['Edge_1', 'Edge_2']);

        foreach ($finder->getResults() as $walk) {
            $isAffected = array_intersect(['Edge_1', 'Edge_2'], $walk->getEdges()) !== [];
            $this->assertSame($walk->countEdges() * ($isAffected ? 7.0 : 1.0), $walk->getTotalWeight());
        }
    }

    public function testEmptyArrayKeepsDiscoveryOrder()
    {
        $finder = $this->marketFinder();
        $finder->getGraph()->getEdge('Edge_1')->setWeight(-5.0);
        $before = $this->fingerprints($finder->getResults());

        $this->assertSame(0, $finder->updateTotalWeightForEdges([]));
        $this->assertSame($before, $this->fingerprints($finder->getResults()));
    }

    public function testEmptyArrayKeepsSortStateAndCachedExtremes()
    {
        $readState = Closure::bind(function (WalkFindingAlgorithm $finder): array {
            return [$finder->resultsSorted, $finder->sortPending, $finder->extremesValid, $finder->cachedLongest, $finder->cachedShortest];
        }, null, WalkFindingAlgorithm::class);
        $finder = $this->marketFinder();

        $finder->calculateTotalWeight();
        $pending = $readState($finder);
        $this->assertTrue($pending[2]);
        $finder->updateTotalWeightForEdges([]);
        $this->assertSame($pending, $readState($finder));

        $finder->sortResults();
        $sorted = $readState($finder);
        $finder->updateTotalWeightForEdges([]);
        $this->assertSame($sorted, $readState($finder));
    }

    public function testEdgeInNoWalkIsIgnored()
    {
        $partial = $this->marketFinder();
        $graph = $partial->getGraph();
        $graph->createVertex('Lonely');
        $unused = $graph->createDirectedEdge('S', 'Lonely')->setWeight(99.0)->getId();
        $full = $this->deepCopy($partial);

        $this->assertSame(0, $partial->updateTotalWeightForEdges([$unused]));
        // never sorted before: a full recalculation makes getResults() sorted, so this must too
        $full->calculateTotalWeight();
        $this->assertSameState($full, $partial, true, 'only an unused edge');

        $this->assertSame(5, $partial->updateTotalWeightForEdges([$unused, 'Edge_3', 'Edge_4']));
    }

    public function testUnknownIdThrowsBeforeAnyWalkChanges()
    {
        $finder = $this->marketFinder();
        $finder->calculateTotalWeight();
        $before = serialize($finder->getResults());
        $longest = $finder->getLongestResult();
        $finder->getGraph()->getEdge('Edge_1')->setWeight(1000.0);

        try {
            $finder->updateTotalWeightForEdges(['Edge_1', 'Edge_404']);
            $this->fail('expected exception');
        } catch (OutOfBoundsException $e) {
            $this->assertSame('Edge [Edge_404] does not exist in the graph.', $e->getMessage());
        }

        $finder->getGraph()->getEdge('Edge_1')->setWeight(1.0);
        $this->assertSame($before, serialize($finder->getResults()));
        $this->assertSame($longest, $finder->getLongestResult());
    }

    public function testUnknownIdThrowsWithoutResults()
    {
        $finder = new CycleFindingAlgorithm(new Graph());

        $this->expectException(OutOfBoundsException::class);
        $finder->updateTotalWeightForEdges(['Edge_1']);
    }

    /** One affected walk (weights looked up) and many (weights read once) must both refuse. */
    public function testAffectedWalkWithRemovedEdgeThrows()
    {
        foreach ([['Edge_3'], ['Edge_1', 'Edge_2']] as $changed) {
            $finder = $this->marketFinder();
            $finder->getGraph()->removeEdge('Edge_6'); // C0 -> T, part of S-C0-T-S and T-S-C0-T
            try {
                $finder->updateTotalWeightForEdges($changed);
                $this->fail('expected exception');
            } catch (OutOfBoundsException $e) {
                $this->assertSame('Edge [Edge_6] does not exist in the graph.', $e->getMessage());
            }
        }
    }
}
