<?php

namespace App\Tests\Unit;

use App\EtabFilters;
use App\Exception\InvalidRequestException;
use PHPUnit\Framework\TestCase;

final class EtabFiltersTest extends TestCase {
    public function testDefaultsToEmptyFilters(): void {
        $filters = new EtabFilters();

        $this->assertFalse($filters->hasDepartement());
        $this->assertFalse($filters->hasEtabType());
        $this->assertFalse($filters->hasEtabType2());
    }

    public function testHasHelpersReflectNonEmptyArrays(): void {
        $filters = new EtabFilters(departement: [18], etabType: [1], etabType2: [2]);

        $this->assertTrue($filters->hasDepartement());
        $this->assertTrue($filters->hasEtabType());
        $this->assertTrue($filters->hasEtabType2());
    }

    public function testRejectsNonIntegerDepartement(): void {
        $this->expectException(InvalidRequestException::class);

        new EtabFilters(departement: ['18']);
    }

    public function testRejectsNonIntegerEtabType(): void {
        $this->expectException(InvalidRequestException::class);

        new EtabFilters(etabType: ['not-an-int']);
    }

    public function testRejectsNonIntegerEtabType2(): void {
        $this->expectException(InvalidRequestException::class);

        new EtabFilters(etabType2: [1.5]);
    }
}
