<?php

namespace App\Tests\Unit;

use App\DB;
use App\EtabFilters;
use PHPUnit\Framework\TestCase;

final class DBTest extends TestCase {
    public function testGenerateInClauseWithASingleElement(): void {
        $this->assertSame('e.siren IN (?)', DB::generateInClause('e.siren', ['SIREN1']));
    }

    public function testGenerateInClauseWithMultipleElements(): void {
        $this->assertSame('e.siren IN (?,?,?)', DB::generateInClause('e.siren', ['SIREN1', 'SIREN2', 'SIREN3']));
    }

    public function testGenerateInClauseAndArgsUsesTheDefaultPrefix(): void {
        [$clause, $args] = DB::generateInClauseAndArgs('e.siren', ['SIREN1', 'SIREN2']);

        $this->assertSame('e.siren IN (:p0, :p1)', $clause);
        $this->assertSame(['p0' => 'SIREN1', 'p1' => 'SIREN2'], $args);
    }

    public function testGenerateInClauseAndArgsUsesACustomPrefix(): void {
        [$clause, $args] = DB::generateInClauseAndArgs('e.departement', [18, 28], 'dep');

        $this->assertSame('e.departement IN (:dep0, :dep1)', $clause);
        $this->assertSame(['dep0' => 18, 'dep1' => 28], $args);
    }

    public function testGenerateInClauseAndArgsWithASingleElement(): void {
        [$clause, $args] = DB::generateInClauseAndArgs('e.siren', ['SIREN1'], 'siren');

        $this->assertSame('e.siren IN (:siren0)', $clause);
        $this->assertSame(['siren0' => 'SIREN1'], $args);
    }

    public function testGenerateEtabFiltersClausesReturnsEmptyArraysWhenNoFilters(): void {
        [$where, $args] = DB::generateEtabFiltersClauses(null, 'e');

        $this->assertSame([], $where);
        $this->assertSame([], $args);
    }

    public function testGenerateEtabFiltersClausesReturnsEmptyArraysForAnEmptyEtabFilters(): void {
        [$where, $args] = DB::generateEtabFiltersClauses(new EtabFilters(), 'e');

        $this->assertSame([], $where);
        $this->assertSame([], $args);
    }

    public function testGenerateEtabFiltersClausesWithOnlyDepartement(): void {
        [$where, $args] = DB::generateEtabFiltersClauses(new EtabFilters(departement: [18]), 'e');

        $this->assertSame(['e.departement IN (:dep0)'], $where);
        $this->assertSame(['dep0' => 18], $args);
    }

    public function testGenerateEtabFiltersClausesWithAllThreeFilters(): void {
        $etabFilters = new EtabFilters(departement: [18], etabType: [1], etabType2: [2]);

        [$where, $args] = DB::generateEtabFiltersClauses($etabFilters, 'e');

        $this->assertSame(
            ['e.departement IN (:dep0)', 'e.id_type IN (:et10)', 'e.id_type2 IN (:et20)'],
            $where
        );
        $this->assertSame(['dep0' => 18, 'et10' => 1, 'et20' => 2], $args);
    }

    public function testGenerateEtabFiltersClausesUsesTheGivenColumnPrefix(): void {
        [$where] = DB::generateEtabFiltersClauses(new EtabFilters(departement: [18]), '%alias%');

        $this->assertSame(['%alias%.departement IN (:dep0)'], $where);
    }
}
