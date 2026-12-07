<?php

namespace App\Tests\Unit;

use App\DroitsUtilisateur;
use App\EtabFilters;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../include/web-functions.php';

final class BuildStatsWhereClausesTest extends TestCase {
    private function droitsUtilisateurWithSiren(array $siren): DroitsUtilisateur {
        $droitsUtilisateur = $this->createMock(DroitsUtilisateur::class);
        $droitsUtilisateur->method('getTabSiren')->willReturn($siren);

        return $droitsUtilisateur;
    }

    public function testEtabViewUsesAliasEForWhere1AndAliasEtabForWhere2(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where1, $where2, $args] = buildStatsWhereClauses($droitsUtilisateur, -1, 5, new EtabFilters(), false);

        $this->assertSame(' WHERE id_mois = :id_mois AND e.siren IN (:siren0)', $where1);
        $this->assertSame(' WHERE id_mois = :id_mois AND etab.siren IN (:siren0)', $where2);
        $this->assertSame(['id_mois' => 5, 'siren0' => 'SIREN1'], $args);
    }

    public function testServiceViewUsesAliasEtabForBothWhereClauses(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where1, $where2] = buildStatsWhereClauses($droitsUtilisateur, -1, 5, new EtabFilters(), true);

        $this->assertSame($where2, $where1);
        $this->assertSame(' WHERE id_mois = :id_mois AND etab.siren IN (:siren0)', $where1);
    }

    public function testAddsEtabIdClauseWhenNotMinusOne(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where1, , $args] = buildStatsWhereClauses($droitsUtilisateur, 7, 5, new EtabFilters(), false);

        $this->assertSame(
            ' WHERE id_mois = :id_mois AND id_etablissement = :id_etablissement AND e.siren IN (:siren0)',
            $where1
        );
        $this->assertSame(['id_mois' => 5, 'id_etablissement' => 7, 'siren0' => 'SIREN1'], $args);
    }

    public function testIgnoresEtabIdClauseWhenMinusOne(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where1, , $args] = buildStatsWhereClauses($droitsUtilisateur, -1, 5, new EtabFilters(), false);

        $this->assertStringNotContainsString('id_etablissement', $where1);
        $this->assertArrayNotHasKey('id_etablissement', $args);
    }

    public function testEtabFiltersAreAliasedPerQueryInBothWhereClauses(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);
        $etabFilters = new EtabFilters(departement: [18], etabType: [1], etabType2: [2]);

        [$where1, $where2, $args] = buildStatsWhereClauses($droitsUtilisateur, -1, 5, $etabFilters, false);

        $this->assertSame(
            ' WHERE id_mois = :id_mois AND e.departement IN (:dep0) AND e.id_type IN (:et10)'
            . ' AND e.id_type2 IN (:et20) AND e.siren IN (:siren0)',
            $where1
        );
        $this->assertSame(
            ' WHERE id_mois = :id_mois AND etab.departement IN (:dep0) AND etab.id_type IN (:et10)'
            . ' AND etab.id_type2 IN (:et20) AND etab.siren IN (:siren0)',
            $where2
        );
        $this->assertSame(
            ['id_mois' => 5, 'dep0' => 18, 'et10' => 1, 'et20' => 2, 'siren0' => 'SIREN1'],
            $args
        );
    }

    public function testHandlesMultipleSirens(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1', 'SIREN2']);

        [$where1, , $args] = buildStatsWhereClauses($droitsUtilisateur, -1, 5, new EtabFilters(), false);

        $this->assertSame(' WHERE id_mois = :id_mois AND e.siren IN (:siren0, :siren1)', $where1);
        $this->assertSame(['id_mois' => 5, 'siren0' => 'SIREN1', 'siren1' => 'SIREN2'], $args);
    }
}
