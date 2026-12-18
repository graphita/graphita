# Building Walks Manually

[[toc]]

## Introduction

Most of the time an [algorithm](/algorithms/walk-finding) hands you finished walks. Sometimes you already know the route you care about, for example one a user picked, one you loaded from a database, or one you want to price before offering it. In that case you can build a walk yourself and let Graphita validate it as you go.

The same three methods work on `Walk`, `Trail`, `Path`, `Circuit`, and `Cycle`: `start()` places the walk on its first vertex, `addStep()` moves it along an edge, and `finish()` seals it. Each walk type enforces its own rules, so a `Path` will refuse to revisit a vertex while a plain `Walk` will not.

## A Complete Example

```php
use Graphita\Graphita\Graph;
use Graphita\Graphita\Walks\Path;

$graph = new Graph();
foreach (['Home', 'Station', 'Office'] as $id) {
    $graph->createVertex($id);
}

$graph->createDirectedEdge('Home', 'Station')->setWeight(8);   // Edge_1
$graph->createDirectedEdge('Station', 'Office')->setWeight(25); // Edge_2

$commute = new Path($graph);
$commute->start('Home');
$commute->addStep('Station');
$commute->addStep('Office');
$commute->finish();

echo $commute->getVertexPath() . ' in ' . $commute->getTotalWeight() . " minutes\n";
// Home-Station-Office in 33 minutes

var_dump($commute->isStarted(), $commute->isFinished());
// bool(true)
// bool(true)
```

You did not have to name the edges, because only one edge connects each pair. When several do, you must say which one to use.

## Starting a Walk

`start()` places the walk on its first vertex. It may be called only once, and the vertex must exist in the graph:

```php
$walk = new Path($graph);
$walk->start('Home');

try {
    $walk->start('Home');
} catch (Exception $e) {
    echo $e->getMessage(); // Walk started before !
}
```

## Adding Steps

`addStep($nextVertexId, $throughEdgeId = null)` moves the walk to the next vertex. The step must follow an edge that you are allowed to traverse from the current vertex: a directed edge pointing forward, or an undirected edge. The edge's weight is added to the total.

When more than one edge connects the two vertices, pass the one you want:

```php
$graph->createDirectedEdge('Home', 'Station')->setWeight(5); // Edge_3, a faster bus

$walk = new Path($graph);
$walk->start('Home');

try {
    $walk->addStep('Station');
} catch (Exception $e) {
    echo $e->getMessage() . "\n";
    // There are multiple Edges between Prev Vertex and Next Vertex. You must specify throughEdgeId!
}

$walk->addStep('Station', 'Edge_3');
echo $walk->getTotalWeight(); // 5
```

## Finishing a Walk

`finish()` seals the walk and runs the final checks. Once a walk is finished, `addStep()` throws.

You may pass a destination vertex (and optionally an edge) to `finish()` as a shortcut for a final `addStep()`:

```php
$walk->finish('Office');

echo $walk->getVertexPath(); // Home-Station-Office
```

`finish()` also enforces what makes each type what it is:

- A **loop** (`Circuit`, `Cycle`) must end on its first vertex and must use at least one edge.
- Every other type must end on a *different* vertex than it started on.

```php
use Graphita\Graphita\Walks\Cycle;

$cycle = new Cycle($graph);
$cycle->start('Home');
$cycle->addStep('Station', 'Edge_1');

try {
    $cycle->finish();
} catch (Exception $e) {
    echo $e->getMessage(); // Source Vertex and Destination Vertex must be Equal for a loop!
}
```

::: warning
`finish($destinationVertexId)` ignores a destination that PHP considers falsy, which includes the vertex ID `"0"`. If your IDs can be `"0"`, call `addStep()` yourself and then `finish()` with no arguments.
:::

## Exceptions

Building a walk is strict by design. Every way a step can be invalid throws an exception, and the message tells you why. Walks, trails, paths, circuits, and cycles use the same messages.

| Method | Exception | Message |
|---|---|---|
| `start()` | `Exception` | `Walk started before !` |
| `addStep()` | `LogicException` | `Vertices must be in the same Graph!` |
| `addStep()` | `LogicException` | `Edges must be in the same Graph!` |
| `addStep()` | `Exception` | `Walk is finished before!` |
| `addStep()` | `Exception` | `Prev Vertex has no Edges to new Vertex!` |
| `addStep()` | `Exception` | `The provided throughEdgeId is not a valid outgoing edge between these vertices!` |
| `addStep()` | `Exception` | `There are multiple Edges between Prev Vertex and Next Vertex. You must specify throughEdgeId!` |
| `addStep()` | `Exception` | `You can't Repeat Vertex!` |
| `addStep()` | `Exception` | `You can't Repeat Edge!` |
| `finish()` | `Exception` | `A loop must traverse at least one edge!` |
| `finish()` | `Exception` | `Source Vertex and Destination Vertex must be Equal for a loop!` |
| `finish()` | `Exception` | `Source Vertex and Destination Vertex shouldn't be Equal for this path type!` |
| `getFirstStep()`, `getLastStep()` | `Exception` | `Walk is not Started !` |

Note that `LogicException` extends `Exception`, so `catch (Exception $e)` handles every case. See [Error Handling](/digging-deeper/error-handling) for the full picture.

::: info
`addStep()` called on a walk that has not started simply starts it. That is how `start()` works internally, so `$walk->addStep('Home')` and `$walk->start('Home')` are equivalent for a fresh walk.
:::

## Available Methods

### `start()` {#start}

Places the walk on its first vertex.

```php
public function start(string $sourceVertexId): void
```

### `addStep()` {#addstep}

Moves the walk to the next vertex, optionally through a specific edge. Returns `true` when the call started the walk, and nothing otherwise.

```php
public function addStep(string $nextVertexId, ?string $throughEdgeId = null)
```

### `finish()` {#finish}

Seals the walk, optionally taking a last step first.

```php
public function finish(?string $destinationVertexId = null, ?string $throughEdgeId = null): void
```

Calling `finish()` on a walk that is already finished is harmless. Calling it on a walk that never started just marks it finished.
