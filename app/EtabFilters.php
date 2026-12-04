<?php

namespace App;

use App\Exception\InvalidRequestException;

/**
 * Regroupe les 3 filtres de sélection d'établissement (département, type,
 * type2) utilisés en cascade dans les écrans de filtrage
 */
final class EtabFilters {
    /**
     * @param array<int> $departement
     * @param array<int> $etabType
     * @param array<int> $etabType2
     */
    public function __construct(
        public readonly array $departement = [],
        public readonly array $etabType = [],
        public readonly array $etabType2 = [],
    ) {
        self::assertIntValues($departement, 'departement');
        self::assertIntValues($etabType, 'etabType');
        self::assertIntValues($etabType2, 'etabType2');
    }

    public function hasDepartement(): bool {
        return !empty($this->departement);
    }

    public function hasEtabType(): bool {
        return !empty($this->etabType);
    }

    public function hasEtabType2(): bool {
        return !empty($this->etabType2);
    }

    /**
     * @param array<mixed> $values
     */
    private static function assertIntValues(array $values, string $filterName): void {
        foreach ($values as $value) {
            if (!is_int($value)) {
                throw new InvalidRequestException("Le filtre \"{$filterName}\" doit être un tableau d'entiers.");
            }
        }
    }
}
