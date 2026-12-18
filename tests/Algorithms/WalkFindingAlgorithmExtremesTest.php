<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;

class WalkFindingAlgorithmExtremesTest extends TestCase
{
    private function makeAlgorithm(): WalkFindingAlgorithm
    {
        $g = new Graph();
        foreach (['A', 'B', 'C', 'D'] as $v) {
            $g->createVertex($v);
        }
        $pairs = [['A', 'B'], ['A', 'B'], ['B', 'C'], ['B', 'C'], ['C', 'A'], ['B', 'A'], ['C', 'B'], ['A', 'C'], ['C', 'D'], ['D', 'A'], ['A', 'D'], ['D', 'C']];
        foreach ($pairs as [$a, $b]) {
            $g->createDirectedEdge($a, $b)->setWeight(1.0);
        }
        $algo = new WalkFindingAlgorithm($g);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(4);
        $algo->calculate();

        return $algo;
    }

    /** change a random subset (or all, when $share >= 1) of the weights */
    private function mutate(Graph $g, float $share): void
    {
        foreach ($g->getEdges() as $edge) {
            if ($share < 1.0 && mt_rand() / mt_getrandmax() >= $share) {
                continue;
            }
            $r = mt_rand(0, 9);
            if ($r === 0) {
                $edge->setWeight(-1 * PHP_INT_MAX);
            } elseif ($r < 5) {
                $edge->setWeight((float) mt_rand(0, 2));
            } else {
                $edge->setWeight(mt_rand(0, 1000) / 100 + 0.1);
            }
        }
    }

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

    private function keys(array $walks): array
    {
        return array_map(fn (Walk $w) => implode(',', $w->getEdges()) . '=' . var_export($w->getTotalWeight(), true), $walks);
    }

    public function testRepeatedRecomputeMatchesFreshAlgorithm()
    {
        $algo = $this->makeAlgorithm();
        mt_srand(2024);
        for ($it = 0; $it < 150; $it++) {
            $share = [1.0, 0.3, 0.1, 0.0][$it % 4];
            mt_srand(1000 + $it);
            $this->mutate($algo->getGraph(), $share);

            $algo->calculateTotalWeight();
            // reference: fresh algorithm (no state) with the same weights -> full recompute
            $ref = $this->makeAlgorithm();
            foreach ($algo->getGraph()->getEdges() as $id => $edge) {
                $ref->getGraph()->getEdge($id)->setWeight($edge->getWeight());
            }
            $ref->calculateTotalWeight();

            foreach (['getLongestResult', 'getShortestResult'] as $m) {
                $this->assertSame($ref->$m()->getTotalWeight(), $algo->$m()->getTotalWeight(), "$m it $it");
                $this->assertSame($ref->$m()->getVertexPath(), $algo->$m()->getVertexPath(), "$m path it $it");
            }
            $a = $this->keys($ref->getResults());
            $b = $this->keys($algo->getResults());
            sort($a);
            sort($b);
            $this->assertSame($a, $b, "results it $it");
        }
    }

    public function testCachedExtremesEqualLegacySortUnderTies()
    {
        $algo = $this->makeAlgorithm();
        for ($seed = 1; $seed <= 40; $seed++) {
            mt_srand($seed);
            $this->mutate($algo->getGraph(), $seed % 2 ? 1.0 : 0.3);
            $algo->calculateTotalWeight();
            $longest = $algo->getLongestResult();
            $shortest = $algo->getShortestResult();
            $sorted = $this->legacySort($algo->getResults());
            $this->assertSame(end($sorted), $longest, "longest seed $seed");
            $this->assertSame($sorted[0], $shortest, "shortest seed $seed");
        }
    }

    public function testRemovedEdgeThrowsAfterRepeatedCalls()
    {
        $algo = $this->makeAlgorithm();
        $algo->calculateTotalWeight();
        $algo->calculateTotalWeight();
        $used = $algo->getResults()[0]->getEdges()[0];
        $algo->getGraph()->removeEdge($used);

        $this->expectException(OutOfBoundsException::class);
        $algo->calculateTotalWeight();
    }

    public function testRemovedEdgeThrowsOnEveryCall()
    {
        $algo = $this->makeAlgorithm();
        $algo->calculateTotalWeight();
        $algo->getGraph()->removeEdge($algo->getResults()[0]->getEdges()[0]);
        for ($i = 0; $i < 2; $i++) {
            try {
                $algo->calculateTotalWeight();
                $this->fail('expected exception');
            } catch (OutOfBoundsException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function testNewEdgeInGraphStillCorrect()
    {
        $algo = $this->makeAlgorithm();
        $algo->calculateTotalWeight();
        $algo->getGraph()->createDirectedEdge('B', 'D')->setWeight(5.0);
        mt_srand(5);
        $this->mutate($algo->getGraph(), 0.3);
        $algo->calculateTotalWeight();
        foreach ($algo->getResults() as $w) {
            $sum = 0.0;
            foreach ($w->getEdges() as $id) {
                $sum += $algo->getGraph()->getEdge($id)->getWeight();
            }
            $this->assertSame($sum, $w->getTotalWeight());
        }
    }

    public function testSerializationExcludesCachesAndRebuilds()
    {
        $algo = $this->makeAlgorithm();
        mt_srand(9);
        $this->mutate($algo->getGraph(), 1.0);
        $algo->calculateTotalWeight();
        $algo->calculateTotalWeight();
        $warm = serialize($algo);
        $this->assertStringNotContainsString('extremesValid', $warm);
        $this->assertStringNotContainsString('cachedLongest', $warm);
        $plain = $this->makeAlgorithm(); // same state, never had caches
        foreach ($algo->getGraph()->getEdges() as $id => $edge) {
            $plain->getGraph()->getEdge($id)->setWeight($edge->getWeight());
        }
        foreach ($plain->getResults() as $w) {
            $w->calculateTotalWeight();
        }
        $this->assertSame(strlen(serialize($plain)), strlen($warm));

        /** @var WalkFindingAlgorithm $copy */
        $copy = unserialize($warm);
        mt_srand(11);
        $this->mutate($copy->getGraph(), 0.3);
        mt_srand(11);
        $this->mutate($algo->getGraph(), 0.3);
        $copy->calculateTotalWeight();
        $algo->calculateTotalWeight();
        $this->assertSame($this->keys([$algo->getLongestResult()]), $this->keys([$copy->getLongestResult()]));
        $this->assertSame($this->keys([$algo->getShortestResult()]), $this->keys([$copy->getShortestResult()]));
        $this->assertSame($this->keys($algo->getResults()), $this->keys($copy->getResults()));
        // and a second round
        mt_srand(12);
        $this->mutate($copy->getGraph(), 0.3);
        mt_srand(12);
        $this->mutate($algo->getGraph(), 0.3);
        $copy->calculateTotalWeight();
        $algo->calculateTotalWeight();
        $this->assertSame($this->keys($algo->getResults()), $this->keys($copy->getResults()));
    }
}
