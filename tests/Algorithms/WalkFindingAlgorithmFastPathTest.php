<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;

class WalkFindingAlgorithmFastPathTest extends TestCase
{
    /** @var array<string> */
    private array $edgeIds = [];

    private function makeAlgorithm(): WalkFindingAlgorithm
    {
        $g = new Graph();
        foreach (['A', 'B', 'C', 'D'] as $v) {
            $g->createVertex($v);
        }
        $this->edgeIds = [];
        $pairs = [['A', 'B'], ['A', 'B'], ['B', 'C'], ['B', 'C'], ['C', 'A'], ['B', 'A'], ['C', 'B'], ['A', 'C'], ['C', 'D'], ['D', 'A'], ['A', 'D'], ['D', 'C']];
        foreach ($pairs as [$a, $b]) {
            $this->edgeIds[] = $g->createDirectedEdge($a, $b)->getId();
        }
        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3);
        $algo->calculate();

        return $algo;
    }

    private function randomizeWeights(WalkFindingAlgorithm $algo, int $seed): void
    {
        mt_srand($seed);
        foreach ($algo->getGraph()->getEdges() as $edge) {
            $r = mt_rand(0, 9);
            if ($r === 0) {
                $edge->setWeight(-1 * PHP_INT_MAX);
            } elseif ($r < 5) {
                $edge->setWeight((float) mt_rand(0, 2));
            } else {
                $edge->setWeight(mt_rand(0, 1000) / 100);
            }
        }
    }

    /** @param array<Walk> $walks */
    private function legacySort(array $walks): array
    {
        // Exact ties keep their current order, as PHP 8's stable usort() does.
        // PHP 7.4's usort() is not stable, so the position is an explicit last key.
        $position = [];
        foreach ($walks as $i => $walk) {
            $position[spl_object_id($walk)] = $i;
        }
        usort($walks, function (Walk $w1, Walk $w2) use ($position) {
            if ($w1->getTotalWeight() == $w2->getTotalWeight()) {
                if ($w1->countEdges() == $w2->countEdges()) {
                    return strcmp(implode('-', $w1->getVertices()), implode('-', $w2->getVertices()))
                        ?: $position[spl_object_id($w1)] <=> $position[spl_object_id($w2)];
                }
                return $w1->countEdges() <=> $w2->countEdges();
            }
            return $w1->getTotalWeight() <=> $w2->getTotalWeight();
        });

        return $walks;
    }

    public function testCalculateKeepsDiscoveryOrder()
    {
        $algo = $this->makeAlgorithm();
        $this->assertGreaterThan(10, $algo->countResults());
        $first = $algo->getResults();
        $this->randomizeWeights($algo, 1);
        $algo->calculateTotalWeight();
        $algo->getResults(); // sorted now

        $fresh = $this->makeAlgorithm();
        $this->assertSame(
            array_map(fn (Walk $w) => $w->getVertexPath() . '|' . implode(',', $w->getEdges()), $first),
            array_map(fn (Walk $w) => $w->getVertexPath() . '|' . implode(',', $w->getEdges()), $fresh->getResults())
        );
    }

    public function testOrderMatchesLegacyComparatorRandomized()
    {
        for ($seed = 1; $seed <= 30; $seed++) {
            $algo = $this->makeAlgorithm();
            $this->randomizeWeights($algo, $seed);
            $algo->calculateTotalWeight();
            $fresh = $this->makeAlgorithm();
            $this->randomizeWeights($fresh, $seed);
            foreach ($fresh->getResults() as $w) {
                $w->calculateTotalWeight();
            }
            $legacy = $this->legacySort($fresh->getResults());

            $got = $algo->getResults();
            $this->assertCount(count($legacy), $got);
            foreach ($legacy as $i => $w) {
                $this->assertSame(
                    implode(',', $w->getEdges()),
                    implode(',', $got[$i]->getEdges()),
                    "seed $seed index $i"
                );
            }
            $weights = array_map(fn (Walk $w) => $w->getTotalWeight(), $got);
            $sorted = $weights;
            sort($sorted);
            $this->assertSame($sorted, $weights);
        }
    }

    public function testLongestAndShortestUnderPendingSortMatchLegacySort()
    {
        for ($seed = 1; $seed <= 30; $seed++) {
            $algo = $this->makeAlgorithm();
            $this->randomizeWeights($algo, $seed);
            $algo->calculateTotalWeight();

            $fresh = $this->makeAlgorithm();
            $this->randomizeWeights($fresh, $seed);
            foreach ($fresh->getResults() as $w) {
                $w->calculateTotalWeight();
            }
            $legacy = $this->legacySort($fresh->getResults());

            $longest = $algo->getLongestResult();
            $shortest = $algo->getShortestResult();
            $this->assertSame(implode(',', end($legacy)->getEdges()), implode(',', $longest->getEdges()), "longest seed $seed");
            $this->assertSame(implode(',', $legacy[0]->getEdges()), implode(',', $shortest->getEdges()), "shortest seed $seed");
            // identity: must be one of the algorithm's own walk objects
            $this->assertContains($longest, $algo->getResults(), '', false, true);
        }
    }

    public function testTiesResolveLikeStableSort()
    {
        // two identical parallel edges A->C with equal weight: exact ties
        $g = new Graph();
        $g->createVertex('A');
        $g->createVertex('C');
        $g->createDirectedEdge('A', 'C')->setWeight(1.0);
        $g->createDirectedEdge('A', 'C')->setWeight(1.0);
        $g->createDirectedEdge('A', 'C')->setWeight(1.0);
        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(1)->calculate();
        $discovery = $algo->getResults();
        $this->assertCount(3, $discovery);

        $algo->calculateTotalWeight();
        $this->assertSame($discovery[2], $algo->getLongestResult());
        $this->assertSame($discovery[0], $algo->getShortestResult());
        $this->assertSame($discovery, $algo->getResults());
    }

    public function testNullWhenNoResults()
    {
        $g = new Graph();
        $g->createVertex('A');
        $g->createVertex('B');
        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('A')->setDestination('B')->setMaxSteps(2)->calculate();
        $algo->calculateTotalWeight();
        $this->assertSame([], $algo->getResults());

        $this->assertNull($algo->getLongestResult());
        $this->assertNull($algo->getShortestResult());
    }

    public function testWeightChangesAreSeenAndSurviveSerialization()
    {
        $algo = $this->makeAlgorithm();
        $algo = unserialize(serialize($algo));
        $this->assertSame($algo->getGraph(), $algo->getResults()[0]->getGraph());

        $this->randomizeWeights($algo, 5);
        $algo->calculateTotalWeight();
        foreach ($algo->getResults() as $w) {
            $sum = 0.0;
            foreach ($w->getEdges() as $id) {
                $sum += $algo->getGraph()->getEdge($id)->getWeight();
            }
            $this->assertSame($sum, $w->getTotalWeight());
        }
    }

    public function testRemovedEdgeThrows()
    {
        $algo = $this->makeAlgorithm();
        $edgeId = $algo->getResults()[0]->getEdges()[0];
        $algo->getGraph()->removeEdge($edgeId);
        $this->expectException(OutOfBoundsException::class);
        $this->expectExceptionMessage("Edge [{$edgeId}] does not exist in the graph.");
        $algo->calculateTotalWeight();
    }

    public function testResultsAboveThresholdDoesNotSort()
    {
        $algo = $this->makeAlgorithm();
        $this->randomizeWeights($algo, 3);
        $algo->calculateTotalWeight();

        $above = $algo->getResultsWithTotalWeightAbove(2.5);
        $this->assertSame(array_keys($above), range(0, count($above) - 1));
        foreach ($above as $w) {
            $this->assertGreaterThan(2.5, $w->getTotalWeight());
        }
        $expected = array_filter($algo->getResults(), fn (Walk $w) => $w->getTotalWeight() > 2.5);
        $this->assertCount(count($expected), $above);
        $this->assertSame([], $algo->getResultsWithTotalWeightAbove(INF));
    }

    public function testCountResultsDoesNotSort()
    {
        $algo = $this->makeAlgorithm();
        $before = array_map('spl_object_id', $algo->getResults());
        $this->randomizeWeights($algo, 9);
        $algo->calculateTotalWeight();
        $algo->countResults();
        $viaThreshold = $algo->getResultsWithTotalWeightAbove(-INF);
        $this->assertSame($before, array_map('spl_object_id', $viaThreshold), 'internal order untouched');
        $this->assertNotSame($before, array_map('spl_object_id', $algo->getResults()), 'getResults() sorts');
    }

    public function testVertexPathCacheInvalidation()
    {
        $g = new Graph();
        $g->createVertex('A');
        $g->createVertex('B');
        $g->createDirectedEdge('A', 'B');
        $w = new Walk($g);
        $w->start('A');
        $this->assertSame('A', $w->getVertexPath());
        $w->addStep('B');
        $this->assertSame('A-B', $w->getVertexPath());
    }
}
