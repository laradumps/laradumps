<?php

namespace Laravel\Pennant;

if (! class_exists(Feature::class)) {
    class Feature
    {
        public static function store(?string $store = null): object
        {
            return new \stdClass();
        }
    }
}

namespace Laravel\Pennant\Contracts;

if (! interface_exists(Driver::class)) {
    interface Driver
    {
        /** @api */
        public function define(string $feature, callable $resolver): void;

        /**
         * @api
         *
         * @return list<string>
         */
        public function defined(): array;

        /**
         * @api
         *
         * @param  array<string, list<mixed>>  $features
         * @return array<string, mixed>
         */
        public function getAll(array $features): array;

        /** @api */
        public function get(string $feature, mixed $scope): mixed;

        /** @api */
        public function set(string $feature, mixed $scope, mixed $value): void;

        /** @api */
        public function setForAllScopes(string $feature, mixed $value): void;

        /** @api */
        public function delete(string $feature, mixed $scope): void;

        /**
         * @api
         *
         * @param  list<string>|null  $features
         */
        public function purge(?array $features): void;
    }
}

if (! interface_exists(CanListStoredFeatures::class)) {
    interface CanListStoredFeatures
    {
        /**
         * @api
         *
         * @return list<string>
         */
        public function stored(): array;
    }
}
