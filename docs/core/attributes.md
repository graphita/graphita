# Attributes

[[toc]]

## Introduction

Attributes let you attach your own data to the things Graphita manages. A city can carry its population, a road its name, a graph the date it was built, and a route you found its own label. Attributes are plain PHP arrays with string (or integer) keys and any values you like.

Four kinds of objects support them: `Graph`, `Vertex`, edges (`DirectedEdge` and `UndirectedEdge`), and `Walk` (including `Trail`, `Path`, `Circuit`, and `Cycle`). They all share the same methods, so what you learn here applies everywhere.

## Setting Attributes at Creation

Every creation method accepts an attributes array:

```php
use Graphita\Graphita\Graph;

$graph = new Graph(['name' => 'Road map']);

$graph->createVertex('Lisbon', ['population' => 545000]);
$graph->createVertex('Madrid', ['population' => 3300000]);

$road = $graph->createUndirectedEdge('Lisbon', 'Madrid', ['name' => 'A5']);

echo $graph->getAttribute('name');                      // Road map
echo $graph->getVertex('Lisbon')->getAttribute('population'); // 545000
echo $road->getAttribute('name');                       // A5
```

## Reading Attributes

`getAttribute()` returns the value for a key. If you pass a second argument it is used as the default:

```php
echo $road->getAttribute('surface', 'asphalt'); // asphalt
```

The default is returned when the key is missing **and also when the stored value is `null`**. If you need to tell those two cases apart, look at the full array with `getAttributes()`:

```php
$road->setAttribute('toll', null);

var_dump($road->getAttribute('toll', 'unknown')); // string(7) "unknown"
var_dump(array_key_exists('toll', $road->getAttributes())); // bool(true)
```

There is no `hasAttribute()` method. Use `array_key_exists()` on `getAttributes()` when you need to know whether a key is present.

## Writing Attributes

Set one attribute with `setAttribute()`, or several at once with `setAttributes()`. Both return the object, so you can chain calls:

```php
$road->setAttribute('lanes', 2)
    ->setAttributes(['limit' => 120, 'toll' => 4.5]);

echo $road->getAttribute('limit'); // 120
```

### How `setAttributes()` Merges

`setAttributes()` **merges** into the existing attributes rather than replacing them. Keys you pass overwrite existing values, and keys you leave out are kept:

```php
$road->setAttributes(['limit' => 100]);

echo $road->getAttribute('limit'); // 100
echo $road->getAttribute('lanes'); // 2
```

To replace everything, call `emptyAttributes()` first.

## Removing Attributes

Remove one key with `removeAttribute()`, or clear them all with `emptyAttributes()`:

```php
$road->removeAttribute('toll');
echo count($road->getAttributes()); // 3

$road->emptyAttributes();
echo count($road->getAttributes()); // 0
```

## Attributes on Walks

The walks that algorithms return are objects like any other, and they accept attributes too. A common use is to cache a computed value next to the route it belongs to:

```php
use Graphita\Graphita\Algorithms\PathFindingAlgorithm;

$finder = new PathFindingAlgorithm($graph);
$finder->setSource('Lisbon')->setDestination('Madrid')->calculate();

$route = $finder->getShortestResult();
$route->setAttribute('label', 'scenic');

echo $route->getAttribute('label'); // scenic
```

Walk attributes survive [serialization](/digging-deeper/serialization).

## Available Methods

- [`getAttributes()`](#getattributes)
- [`getAttribute()`](#getattribute)
- [`setAttribute()`](#setattribute)
- [`setAttributes()`](#setattributes)
- [`removeAttribute()`](#removeattribute)
- [`emptyAttributes()`](#emptyattributes)

### `getAttributes()` {#getattributes}

Returns every attribute as an array.

```php
public function getAttributes(): array
```

### `getAttribute()` {#getattribute}

Returns one attribute, or `$default` when the key is missing or its value is `null`.

```php
public function getAttribute($key, $default = null)
```

### `setAttribute()` {#setattribute}

Sets one attribute and returns the object.

```php
public function setAttribute($key, $value): self
```

### `setAttributes()` {#setattributes}

Merges an array into the attributes. Passed values win over existing ones. Existing keys that you do not pass are kept.

```php
public function setAttributes(array $attributes): self
```

### `removeAttribute()` {#removeattribute}

Removes one attribute. Removing a key that does not exist is not an error.

```php
public function removeAttribute($key): self
```

### `emptyAttributes()` {#emptyattributes}

Removes all attributes.

```php
public function emptyAttributes(): self
```
