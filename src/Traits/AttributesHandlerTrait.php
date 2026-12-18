<?php

namespace Graphita\Graphita\Traits;

trait AttributesHandlerTrait
{
    /**
     * @var array<string|int, mixed>
     */
    private array $attributes = array();

    /**
     * @return array<string|int, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @param string|int $key
     * @param mixed $default
     * @return mixed|null
     */
    public function getAttribute($key, $default = null)
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * @param string|int $key
     * @param mixed $value
     * @return self
     */
    public function setAttribute($key, $value): self
    {
        $this->attributes[$key] = $value;
        return $this;
    }

    /**
     * @param array<string|int, mixed> $attributes
     * @return self
     */
    public function setAttributes(array $attributes): self
    {
        $this->attributes = $attributes + $this->attributes;
        return $this;
    }

    /**
     * @param string|int $key
     * @return self
     */
    public function removeAttribute($key): self
    {
        unset($this->attributes[$key]);
        return $this;
    }

    /**
     * @return self
     */
    public function emptyAttributes(): self
    {
        unset($this->attributes);
        $this->attributes = array();
        return $this;
    }
}