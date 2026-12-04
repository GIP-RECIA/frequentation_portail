<?php

namespace App\Tests\Unit;

use App\Contract\ConfigInterface;
use App\Contract\DroitsUtilisateurInterface;
use App\SessionCachedDroitsUtilisateur;
use PHPUnit\Framework\TestCase;

final class SessionCachedDroitsUtilisateurTest extends TestCase {
    protected function tearDown(): void {
        // Chaque test appelle session_start() via le constructeur. On efface
        // tabSiren AVANT de fermer la session, sinon la valeur reste persistée
        // sur disque et pollue le prochain session_start() du test suivant.
        unset($_SESSION['tabSiren']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Pose une valeur en session comme le ferait une vraie requête précédente :
     * en passant par session_start()/session_write_close(), pas en manipulant
     * $_SESSION directement avant tout session_start() (sinon la valeur est
     * perdue dès que le constructeur appelle session_start() à son tour).
     */
    private function seedSessionTabSiren(array $tabSiren): void {
        session_start();
        $_SESSION['tabSiren'] = $tabSiren;
        session_write_close();
    }

    private function configWithDisableCacheSession(bool $disable): ConfigInterface {
        $config = $this->createMock(ConfigInterface::class);
        $config->method('get')->willReturnCallback(
            fn(string $key1, ?string $key2 = null) => $key1 === 'debug' && $key2 === 'disableCacheSession'
                ? $disable
                : null
        );

        return $config;
    }

    public function testCallsTheFactoryAndCachesTheResultOnCacheMiss(): void {
        unset($_SESSION['tabSiren']);
        $config = $this->configWithDisableCacheSession(false);
        $inner = $this->createMock(DroitsUtilisateurInterface::class);
        $inner->expects($this->once())->method('getTabSiren')->willReturn(['SIREN1']);

        $droitsUtilisateur = new SessionCachedDroitsUtilisateur(fn() => $inner, $config);

        $this->assertSame(['SIREN1'], $droitsUtilisateur->getTabSiren());
        $this->assertSame(['SIREN1'], $_SESSION['tabSiren']);
    }

    public function testReusesTheSessionCacheWithoutCallingTheFactory(): void {
        $this->seedSessionTabSiren(['SIREN_FROM_CACHE']);
        $config = $this->configWithDisableCacheSession(false);
        $factoryCalled = false;
        $factory = function () use (&$factoryCalled) {
            $factoryCalled = true;

            return $this->createMock(DroitsUtilisateurInterface::class);
        };

        $droitsUtilisateur = new SessionCachedDroitsUtilisateur($factory, $config);

        $this->assertSame(['SIREN_FROM_CACHE'], $droitsUtilisateur->getTabSiren());
        $this->assertFalse($factoryCalled);
    }

    public function testDisableCacheSessionForcesTheFactoryEvenWithACacheHit(): void {
        $this->seedSessionTabSiren(['SIREN_FROM_CACHE']);
        $config = $this->configWithDisableCacheSession(true);
        $inner = $this->createMock(DroitsUtilisateurInterface::class);
        $inner->expects($this->once())->method('getTabSiren')->willReturn(['SIREN_FRESH']);

        $droitsUtilisateur = new SessionCachedDroitsUtilisateur(fn() => $inner, $config);

        $this->assertSame(['SIREN_FRESH'], $droitsUtilisateur->getTabSiren());
    }
}
