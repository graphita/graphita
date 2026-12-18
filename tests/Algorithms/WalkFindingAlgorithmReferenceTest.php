<?php

namespace Graphita\Graphita\Tests\Algorithms;

use Graphita\Graphita\Algorithms\CircuitFindingAlgorithm;
use Graphita\Graphita\Algorithms\CycleFindingAlgorithm;
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;
use Graphita\Graphita\Algorithms\TrailFindingAlgorithm;
use Graphita\Graphita\Algorithms\WalkFindingAlgorithm;
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Walk;
use PHPUnit\Framework\TestCase;

/**
 * Compares calculate() (adjacency cache + trusted walk construction) with a
 * straightforward reference DFS that uses the public Graph lookups and the
 * validating Walk::start()/addStep()/finish() replay.
 */
class WalkFindingAlgorithmReferenceTest extends TestCase
{
    private function referenceResults(WalkFindingAlgorithm $algo): array
    {
        $class = $algo::TRAVERSE_TYPE;
        $rules = [
            'rv' => constant($class . '::REPEAT_VERTICES'),
            're' => constant($class . '::REPEAT_EDGES'),
            'loop' => constant($class . '::IS_LOOP'),
        ];
        $graph = $algo->getGraph();
        $out = [];
        $sources = $algo->getSources();
        $dests = $algo->getDestinations();
        foreach ($sources as $i => $source) {
            $pv = [$source];
            $pe = [];
            $vv = [$source => true];
            $ve = [];
            $this->refDfs($algo, $graph, $class, $rules, $source, $dests[$i], $pv, $pe, $vv, $ve, 0, $out);
        }

        return $out;
    }

    private function refDfs($algo, Graph $graph, string $class, array $rules, string $cur, string $target, array &$pv, array &$pe, array &$vv, array &$ve, int $depth, array &$out): void
    {
        if ($algo->getSteps() !== null && $depth > $algo->getSteps()) {
            return;
        }
        if ($algo->getMaxSteps() !== null && $depth > $algo->getMaxSteps()) {
            return;
        }
        $min = $algo->getSteps() ?? $algo->getMinSteps() ?? 1;
        if ($depth >= $min && $cur === $target) {
            if ($algo->getSteps() === null || $depth === $algo->getSteps()) {
                $walk = new $class($graph);
                $walk->start($pv[0]);
                foreach ($pe as $k => $edgeId) {
                    $walk->addStep($pv[$k + 1], $edgeId);
                }
                $walk->finish();
                $out[] = $walk;
            }
            if ($rules['loop'] && !$rules['rv']) {
                return;
            }
        }
        foreach ($graph->getOutgoingNeighbors($cur) as $n => $_) {
            $n = (string) $n;
            foreach ($graph->getOutgoingEdgesTo($cur, $n) as $e => $__) {
                $e = (string) $e;
                if (!$rules['re'] && isset($ve[$e])) {
                    continue;
                }
                if (!$rules['rv'] && isset($vv[$n]) && !($rules['loop'] && $n === $pv[0])) {
                    continue;
                }
                $pv[] = $n;
                $pe[] = $e;
                $wasE = isset($ve[$e]);
                $ve[$e] = true;
                $wasV = isset($vv[$n]);
                $vv[$n] = true;
                $this->refDfs($algo, $graph, $class, $rules, $n, $target, $pv, $pe, $vv, $ve, $depth + 1, $out);
                array_pop($pv);
                array_pop($pe);
                if (!$wasE) {
                    unset($ve[$e]);
                }
                if (!$wasV) {
                    unset($vv[$n]);
                }
            }
        }
    }

    private function snapshot(array $walks): array
    {
        return array_map(function (Walk $w) {
            return [get_class($w), $w->getVertices(), $w->getEdges(), $w->getTotalWeight(), $w->isStarted(), $w->isFinished(), $w->getAttributes()];
        }, $walks);
    }

    /** @return array<string, Graph> */
    private function graphs(): array
    {
        $graphs = [];

        $g = new Graph();
        foreach (['A', 'B', 'C', 'D'] as $v) {
            $g->createVertex($v);
        }
        foreach ([['A', 'B'], ['A', 'B'], ['B', 'C'], ['B', 'C'], ['C', 'A'], ['B', 'A'], ['C', 'D'], ['D', 'A'], ['A', 'D'], ['D', 'C']] as $i => [$a, $b]) {
            $g->createDirectedEdge($a, $b)->setWeight(0.1 * ($i + 1) + 1 / 3);
        }
        $graphs['parallel-directed'] = $g;

        $g = new Graph();
        foreach (['A', 'B', 'C', 'D'] as $v) {
            $g->createVertex($v);
        }
        foreach ([['A', 'B'], ['B', 'C'], ['C', 'A'], ['C', 'D'], ['A', 'D'], ['A', 'B']] as $i => [$a, $b]) {
            $g->createUndirectedEdge($a, $b)->setWeight(0.7 * ($i + 1));
        }
        $g->createDirectedEdge('D', 'B')->setWeight(1.25);
        $graphs['undirected'] = $g;

        $g = new Graph();
        foreach (['A', 'B', 'C'] as $v) {
            $g->createVertex($v);
        }
        $g->createDirectedEdge('A', 'A')->setWeight(0.5);
        $g->createDirectedEdge('A', 'B')->setWeight(1.5);
        $g->createDirectedEdge('B', 'B')->setWeight(2.5);
        $g->createDirectedEdge('B', 'C')->setWeight(0.3);
        $g->createDirectedEdge('C', 'A')->setWeight(0.2);
        $g->createUndirectedEdge('B', 'B')->setWeight(0.9);
        $g->createUndirectedEdge('C', 'C')->setWeight(0.4);
        $graphs['self-loops'] = $g;

        $g = new Graph();
        foreach (['1', '2', '3', '4'] as $v) {
            $g->createVertex($v);
        }
        foreach ([['1', '2'], ['2', '3'], ['3', '1'], ['3', '4'], ['4', '1'], ['2', '4']] as $i => [$a, $b]) {
            $g->createDirectedEdge($a, $b)->setWeight(1 + $i * 0.15);
        }
        $graphs['numeric-ids'] = $g;

        return $graphs;
    }

    public function testCalculateMatchesReference(): void
    {
        $configs = [
            [WalkFindingAlgorithm::class, false, ['maxSteps' => 4]],
            [WalkFindingAlgorithm::class, false, ['steps' => 3]],
            [WalkFindingAlgorithm::class, false, ['minSteps' => 2, 'maxSteps' => 5]],
            [PathFindingAlgorithm::class, false, []],
            [PathFindingAlgorithm::class, false, ['maxSteps' => 3]],
            [TrailFindingAlgorithm::class, false, ['maxSteps' => 5]],
            [CircuitFindingAlgorithm::class, true, ['maxSteps' => 5]],
            [CycleFindingAlgorithm::class, true, []],
            [CycleFindingAlgorithm::class, true, ['minSteps' => 2, 'maxSteps' => 3]],
        ];

        $compared = 0;
        foreach ($this->graphs() as $name => $graph) {
            $ids = array_map('strval', array_keys($graph->getVertices()));
            foreach ($configs as [$class, $loop, $opts]) {
                $pairs = $loop
                    ? [[$ids[0], $ids[0]], [$ids[1], $ids[1]]]
                    : [[$ids[0], $ids[2]], [$ids[1], $ids[0]]];

                foreach ([[$pairs[0]], $pairs] as $set) {
                    $algo = new $class($graph);
                    $algo->setSources(array_column($set, 0))->setDestinations(array_column($set, 1));
                    if (isset($opts['steps'])) {
                        $algo->setSteps($opts['steps']);
                    }
                    if (isset($opts['maxSteps'])) {
                        $algo->setMaxSteps($opts['maxSteps']);
                    }
                    if (isset($opts['minSteps'])) {
                        $algo->setMinSteps($opts['minSteps']);
                    }

                    $reference = $this->referenceResults($algo);
                    $algo->calculate();

                    // compare in discovery order, before any sorting
                    $actual = $algo->getResults();

                    $this->assertSame(
                        $this->snapshot($reference),
                        $this->snapshot($actual),
                        "$name / $class / " . json_encode($opts) . ' / ' . json_encode($set)
                    );
                    $compared += count($actual);
                }
            }
        }

        $this->assertGreaterThan(100, $compared);
    }

    public function testAdjacencyCacheIsNotKeptAfterCalculate(): void
    {
        $graphs = $this->graphs();
        $algo = new WalkFindingAlgorithm($graphs['parallel-directed']);
        $algo->setSource('A')->setDestination('C')->setMaxSteps(3)->calculate();

        $this->assertStringNotContainsString('adjacency', serialize($algo));
    }
}
