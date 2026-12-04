<?php

namespace App\Tests\Unit;

use App\Exception\InvalidImportDataException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../include/import-functions.php';

final class ResolveArrMoisTest extends TestCase {
    public function testResolvesFromAAnneeMoisFolder(): void {
        $this->assertSame(['mois' => 7, 'annee' => 2026], resolveArrMois('2026/07'));
    }

    public function testResolvesFromALongerPathEndingInAnneeMois(): void {
        $this->assertSame(['mois' => 7, 'annee' => 2026], resolveArrMois('xml/2026/07'));
    }

    public function testThrowsWhenAnneeIsNotNumeric(): void {
        $this->expectException(InvalidImportDataException::class);
        $this->expectExceptionMessage("l'année");

        resolveArrMois('abc/07');
    }

    public function testThrowsWhenMoisIsNotNumeric(): void {
        $this->expectException(InvalidImportDataException::class);
        $this->expectExceptionMessage('le mois');

        resolveArrMois('2026/abc');
    }
}
