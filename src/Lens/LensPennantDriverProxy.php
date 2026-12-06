<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Laravel\Pennant\Contracts\{CanListStoredFeatures, Driver};

final class LensPennantDriverProxy implements CanListStoredFeatures, Driver
{
    /** @api */
    public bool $__ldLensProxy = true;

    public function __construct(private readonly Driver $inner) {}

    /** @api */
    public function define(string $feature, callable $resolver): void
    {
        $this->inner->define($feature, $resolver);
    }

    /** @api */
    public function defined(): array
    {
        return $this->inner->defined();
    }

    /** @api */
    public function stored(): array
    {
        return $this->inner instanceof CanListStoredFeatures ? $this->inner->stored() : [];
    }

    /** @api */
    public function getAll(array $features): array
    {
        $overrides = Lens::flagOverrides();
        $toFetch = [];
        $result = [];

        foreach ($features as $feature => $scopes) {
            $sim = $this->matchOverride($feature, $overrides);
            if ($sim !== null) {
                $result[$feature] = array_map(static fn (): bool => $sim, $scopes);
                Lens::recordFlag($feature, $sim, simulated: true);
            } else {
                $toFetch[$feature] = $scopes;
            }
        }

        return $toFetch !== [] ? $this->fetchMissing($toFetch, $result) : $result;
    }

    /** @api */
    public function get(string $feature, mixed $scope): mixed
    {
        $sim = $this->matchOverride($feature, Lens::flagOverrides());
        if ($sim !== null) {
            Lens::recordFlag($feature, $sim, simulated: true);

            return $sim;
        }

        $value = $this->inner->get($feature, $scope);
        Lens::recordFlag($feature, $value, simulated: false);

        return $value;
    }

    /** @api */
    public function set(string $feature, mixed $scope, mixed $value): void
    {
        $this->inner->set($feature, $scope, $value);
    }

    /** @api */
    public function setForAllScopes(string $feature, mixed $value): void
    {
        $this->inner->setForAllScopes($feature, $value);
    }

    /** @api */
    public function delete(string $feature, mixed $scope): void
    {
        $this->inner->delete($feature, $scope);
    }

    /** @api */
    public function purge(?array $features): void
    {
        $this->inner->purge($features);
    }

    /**
     * @param  array<string, list<mixed>>  $toFetch
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function fetchMissing(array $toFetch, array $result): array
    {
        foreach ($this->inner->getAll($toFetch) as $feature => $values) {
            $result[$feature] = $values;
            if (is_array($values) && $values !== []) {
                Lens::recordFlag($feature, reset($values), simulated: false);
            }
        }

        return $result;
    }

    /** @param array<string, bool> $overrides */
    private function matchOverride(string $feature, array $overrides): ?bool
    {
        if (array_key_exists($feature, $overrides)) {
            return $overrides[$feature];
        }

        if (str_contains($feature, '\\')) {
            $short = substr($feature, (int) strrpos($feature, '\\') + 1);
            if (array_key_exists($short, $overrides)) {
                return $overrides[$short];
            }
        }

        return null;
    }
}
