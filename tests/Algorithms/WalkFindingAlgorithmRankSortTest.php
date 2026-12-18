<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use PHPUnit\Framework\TestCase;

/**
 * The rank-column sort and the max()/min() extremes must match the legacy
 * usort comparator (weight, edge count, strcmp of the vertex path, stable ties).
 */
class WalkFindingAlgorithmRankSortTest extends TestCase
{
    // ids chosen so strcmp order differs from natural order ('V10' < 'V2')
    private const VERTICES = ['S', 'V1', 'V10', 'V2', 'V20', 'a', 'B', 'T'];

    private function makeAlgorithm(): WalkFindingAlgorithm
    {
        $g = new Graph();
        foreach (self::VERTICES as $v) {
            $g->createVertex($v);
        }
        $middle = array_slice(self::VERTICES, 1, 6);
        foreach ($middle as $v) {
            // two parallel edges S->v and v->T give exact ties on every path
            $g->createDirectedEdge('S', $v);
            $g->createDirectedEdge('S', $v);
            $g->createDirectedEdge($v, 'T');
            $g->createDirectedEdge($v, 'T');
        }
        // longer paths with a different edge count
        $g->createDirectedEdge('V1', 'V2');
        $g->createDirectedEdge('V10', 'V20');
        $g->createDirectedEdge('a', 'B');
        $g->createDirectedEdge('S', 'T');

        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('S')->setDestination('T')->setMaxSteps(4);
        $algo->calculate();

        return $algo;
    }

    private function randomizeWeights(Graph $g, int $seed): void
    {
        mt_srand($seed);
        foreach ($g->getEdges() as $edge) {
            $r = mt_rand(0, 9);
            if ($r < 3) {
                $edge->setWeight(-1 * PHP_INT_MAX);
            } elseif ($r < 7) {
                $edge->setWeight((float) mt_rand(0, 1));
            } else {
                $edge->setWeight(mt_rand(0, 3) / 2);
            }
        }
    }

    /** the pre-2.2.0 comparator with stable ties, on every PHP version */
    private function legacySort(array $walks): array
    {
        // Exact ties keep their current order, as PHP 8's stable usort() does.
        // PHP 7.4's usort() is not stable, so the position is an explicit last key.
        $position = [];
        foreach ($walks as $i => $walk) {
            $position[spl_object_id($walk)] = $i;
        }
        usort($walks, function (Walk $a, Walk $b) use ($position) {
            if ($a->getTotalWeight() == $b->getTotalWeight()) {
                if ($a->countEdges() == $b->countEdges()) {
                    return strcmp(implode('-', $a->getVertices()), implode('-', $b->getVertices()))
                        ?: $position[spl_object_id($a)] <=> $position[spl_object_id($b)];
                }

                return $a->countEdges() <=> $b->countEdges();
            }

            return $a->getTotalWeight() <=> $b->getTotalWeight();
        });

        return $walks;
    }

    /** the same walk objects in the same order, not merely equal values */
    private function assertSameOrder(array $expected, array $actual, string $message = ''): void
    {
        $this->assertSame(count($expected), count($actual), $message);
        foreach ($expected as $i => $walk) {
            $this->assertSame($walk, $actual[$i], "$message position $i");
        }
    }

    public function testSortMatchesLegacyComparatorOnRandomTies()
    {
        $algo = $this->makeAlgorithm();
        $this->assertGreaterThan(30, $algo->countResults());

        for ($seed = 1; $seed <= 30; $seed++) {
            $this->randomizeWeights($algo->getGraph(), $seed);
            $algo->calculateTotalWeight();
            // the order before sorting is the previous (already sorted) order: ties must keep it
            $before = $this->allWalks($algo);
            $expected = $this->legacySort($before);

            $this->assertSameOrder($expected, $algo->getResults(), "seed $seed");
        }
    }

    public function testRepeatedSortKeepsOrderStable()
    {
        $algo = $this->makeAlgorithm();
        $this->randomizeWeights($algo->getGraph(), 7);
        $algo->calculateTotalWeight();
        $first = $algo->sortResults()->getResults();
        $second = $algo->sortResults()->getResults();
        $this->assertSameOrder($first, $second);
    }

    public function testRankCacheIsRebuiltAfterCalculateAppendsWalks()
    {
        $algo = $this->makeAlgorithm();
        $this->randomizeWeights($algo->getGraph(), 3);
        $algo->calculateTotalWeight();
        $algo->sortResults(); // builds the rank cache

        // a second calculate() appends walks from another pair
        $algo->setSources(['S', 'V1'])->setDestinations(['T', 'T']);
        $algo->calculate();
        $this->randomizeWeights($algo->getGraph(), 4);
        $algo->calculateTotalWeight();

        $expected = $this->legacySort($this->allWalks($algo));
        $this->assertSameOrder($expected, $algo->getResults());
    }

    public function testRankCacheIsRebuiltAfterUnserialize()
    {
        $algo = $this->makeAlgorithm();
        $this->randomizeWeights($algo->getGraph(), 5);
        $algo->calculateTotalWeight();
        $algo->sortResults();

        $blob = serialize($algo);
        $this->assertStringNotContainsString('pathRanks', $blob);

        /** @var WalkFindingAlgorithm $copy */
        $copy = unserialize($blob);
        $this->randomizeWeights($copy->getGraph(), 6);
        $copy->calculateTotalWeight();

        $expected = $this->legacySort($this->allWalks($copy));
        $this->assertSameOrder($expected, $copy->getResults());
    }

    public function testExtremesEqualLegacySortUnderTies()
    {
        $algo = $this->makeAlgorithm();
        for ($seed = 1; $seed <= 40; $seed++) {
            $this->randomizeWeights($algo->getGraph(), $seed);
            $algo->calculateTotalWeight();
            $longest = $algo->getLongestResult();
            $shortest = $algo->getShortestResult();

            $sorted = $this->legacySort($this->allWalks($algo));
            $this->assertSame(end($sorted), $longest, "longest seed $seed");
            $this->assertSame($sorted[0], $shortest, "shortest seed $seed");
        }
    }

    public function testInfiniteWeightsAreHandledByTheFastPath()
    {
        $algo = $this->makeAlgorithm();
        $edges = array_keys($algo->getGraph()->getEdges());
        $algo->getGraph()->getEdge($edges[0])->setWeight(INF);
        $algo->getGraph()->getEdge($edges[5])->setWeight(-INF);
        $algo->calculateTotalWeight();

        $sorted = $this->legacySort($this->allWalks($algo));
        $this->assertSame(end($sorted), $algo->getLongestResult());
        $this->assertSame($sorted[0], $algo->getShortestResult());
        $this->assertSame(INF, $algo->getLongestResult()->getTotalWeight());
        $this->assertSame(-INF, $algo->getShortestResult()->getTotalWeight());
    }

    public function testNanAndOppositeInfinitiesFallBackToFullScan()
    {
        foreach ([NAN, 'inf-mix'] as $case) {
            $algo = $this->makeAlgorithm();
            $this->randomizeWeights($algo->getGraph(), 9);
            $ids = array_keys($algo->getGraph()->getEdges());
            if ($case === 'inf-mix') {
                // INF + -INF on one walk makes its total NaN
                $walk = $algo->getResults()[0];
                $walkEdges = $walk->getEdges();
                $algo->getGraph()->getEdge($walkEdges[0])->setWeight(INF);
                $algo->getGraph()->getEdge($walkEdges[1])->setWeight(-INF);
            } else {
                $algo->getGraph()->getEdge($ids[2])->setWeight(NAN);
            }
            $algo->calculateTotalWeight();

            $walks = $this->allWalks($algo);
            // the pre-optimisation full scan, written out
            $longest = $shortest = null;
            $lw = $sw = 0.0;
            $cmp = function (Walk $a, Walk $b) {
                if ($a->getTotalWeight() == $b->getTotalWeight()) {
                    if ($a->countEdges() == $b->countEdges()) {
                        return strcmp($a->getVertexPath(), $b->getVertexPath());
                    }

                    return $a->countEdges() <=> $b->countEdges();
                }

                return $a->getTotalWeight() <=> $b->getTotalWeight();
            };
            foreach ($this->allWalks($algo) as $walk) {
                $w = $walk->getTotalWeight();
                if ($longest === null) {
                    $longest = $shortest = $walk;
                    $lw = $sw = $w;
                    continue;
                }
                if ($w > $lw || (!($w < $lw) && $cmp($walk, $longest) >= 0)) {
                    $longest = $walk;
                    $lw = $w;
                }
                if ($w < $sw || (!($w > $sw) && $cmp($walk, $shortest) < 0)) {
                    $shortest = $walk;
                    $sw = $w;
                }
            }

            $this->assertNotEmpty($walks);
            $this->assertSame($longest, $algo->getLongestResult(), $case);
            $this->assertSame($shortest, $algo->getShortestResult(), $case);
        }
    }

    /** current internal order, without triggering the deferred sort */
    private function allWalks(WalkFindingAlgorithm $algo): array
    {
        // reflection: the public getters either sort or skip NaN/-INF totals
        $walks = [];
        $prop = new \ReflectionProperty(WalkFindingAlgorithm::class, 'results');
        $prop->setAccessible(true);
        foreach ($prop->getValue($algo) as $walk) {
            $walks[] = $walk;
        }

        return $walks;
    }

    public function testApplyEdgeWeightsReturnsTheStoredTotal()
    {
        $algo = $this->makeAlgorithm();
        $weights = [];
        foreach ($algo->getGraph()->getEdges() as $id => $edge) {
            $edge->setWeight((crc32((string) $id) % 7) / 10 + 0.3);
            $weights[$id] = $edge->getWeight();
        }

        foreach ($algo->getResults() as $walk) {
            $returned = $walk->applyEdgeWeights($weights);
            $this->assertIsFloat($returned);
            $this->assertSame($walk->getTotalWeight(), $returned);
        }
    }
}
