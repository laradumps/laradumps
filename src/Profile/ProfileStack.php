<?php

namespace LaraDumps\LaraDumps\Profile;

class ProfileStack
{
    private array $stack = [];

    public function push(string $entryId): void
    {
        $this->stack[] = $entryId;
    }

    /** @api */
    public function pop(): ?string
    {
        return array_pop($this->stack);
    }

    public function current(): ?string
    {
        if ($this->stack === []) {
            return null;
        }

        return $this->stack[count($this->stack) - 1];
    }

    public function clear(): void
    {
        $this->stack = [];
    }

    /** @api */
    public function depth(): int
    {
        return count($this->stack);
    }

    /** @api */
    public function isEmpty(): bool
    {
        return $this->stack === [];
    }
}
