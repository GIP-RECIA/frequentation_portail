<?php

namespace App\Tests\Unit;

use App\DroitsUtilisateur;
use App\EtabFilters;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../include/web-functions.php';

final class GenerateWhereInFiltersTest extends TestCase {
    private function droitsUtilisateurWithSiren(array $siren): DroitsUtilisateur {
        $droitsUtilisateur = $this->createMock(DroitsUtilisateur::class);
        $droitsUtilisateur->method('getTabSiren')->willReturn($siren);

        return $droitsUtilisateur;
    }

    public function testBuildsOnlyTheMoisAndSirenClausesByDefault(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1', 'SIREN2']);

        [$where, $args] = generateWhereInFilters($droitsUtilisateur, 5);

        $this->assertSame('se.id_mois = :id_mois AND e.siren IN (:siren0, :siren1)', $where);
        $this->assertSame(
            ['id_mois' => 5, 'siren0' => 'SIREN1', 'siren1' => 'SIREN2'],
            $args
        );
    }

    public function testAddsDepartementClauseWhenProvided(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where, $args] = generateWhereInFilters($droitsUtilisateur, 5, new EtabFilters(departement: [18, 28]));

        $this->assertSame(
            'se.id_mois = :id_mois AND e.departement IN (:dep0, :dep1) AND e.siren IN (:siren0)',
            $where
        );
        $this->assertSame(
            ['id_mois' => 5, 'dep0' => 18, 'dep1' => 28, 'siren0' => 'SIREN1'],
            $args
        );
    }

    public function testIgnoresEmptyOptionalFilters(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where] = generateWhereInFilters($droitsUtilisateur, 5, new EtabFilters());

        $this->assertSame('se.id_mois = :id_mois AND e.siren IN (:siren0)', $where);
    }

    public function testIgnoresOptionalFiltersWhenNoneGiven(): void {
        $droitsUtilisateur = $this->droitsUtilisateurWithSiren(['SIREN1']);

        [$where] = generateWhereInFilters($droitsUtilisateur, 5);

        $this->assertSame('se.id_mois = :id_mois AND e.siren IN (:siren0)', $where);
    }
}
