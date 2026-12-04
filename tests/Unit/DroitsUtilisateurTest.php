<?php

namespace App\Tests\Unit;

use App\Contract\CasClientInterface;
use App\Contract\ConfigInterface;
use App\Contract\LdapClientInterface;
use App\DroitsUtilisateur;
use App\Exception\LdapException;
use App\Exception\NoEtabToDisplayException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DroitsUtilisateurTest extends TestCase {
    private const array LDAP_CONF = [
        'protocole' => 'ldap',
        'host' => 'test-host',
        'port' => 389,
        'dn' => 'cn=admin,ou=administrateurs,dc=esco-centre,dc=fr',
        'password' => 'secret',
    ];

    protected function tearDown(): void {
        // Chaque test appelle session_start() via le constructeur. On efface
        // tabSiren AVANT de fermer la session, sinon la valeur reste persistée
        // sur disque et pollue le prochain session_start() du test suivant.
        unset($_SESSION['tabSiren']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    private function configReturning(array $ldap, array $departments = [18, 28, 37]): ConfigInterface&MockObject {
        $config = $this->createMock(ConfigInterface::class);
        $config->method('get')->willReturnCallback(
            fn(string $key1, ?string $key2 = null) => match ($key1) {
                'ldap' => $ldap,
                'departments' => $departments,
                default => null,
            }
        );

        return $config;
    }

    /**
     * Mock LdapClientInterface déjà connecté et authentifié avec succès,
     * prêt à ce que le test configure `search()`.
     */
    private function ldapConnectedAndBound(): LdapClientInterface&MockObject {
        $ldap = $this->createMock(LdapClientInterface::class);
        $ldap->method('connect')->willReturn(true);
        $ldap->method('bind')->willReturn(true);

        return $ldap;
    }

    public function testThrowsLdapExceptionWhenConnectFails(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->createMock(LdapClientInterface::class);
        $ldap->method('connect')->willReturn(false);
        $ldap->expects($this->never())->method('bind');
        $ldap->expects($this->never())->method('search');
        $cas = $this->createMock(CasClientInterface::class);
        $cas->expects($this->never())->method('getUidUser');

        $this->expectException(LdapException::class);
        $this->expectExceptionMessage('Unable to connect to ldap.');

        new DroitsUtilisateur($config, $ldap, $cas);
    }

    public function testThrowsLdapExceptionWhenBindFails(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->createMock(LdapClientInterface::class);
        $ldap->method('connect')->willReturn(true);
        $ldap->method('bind')->willReturn(false);
        $ldap->expects($this->never())->method('search');
        $cas = $this->createMock(CasClientInterface::class);
        $cas->expects($this->never())->method('getUidUser');

        $this->expectException(LdapException::class);
        $this->expectExceptionMessage('Unable to bind to ldap.');

        new DroitsUtilisateur($config, $ldap, $cas);
    }

    public function testThrowsLdapExceptionWhenUserNotFound(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->ldapConnectedAndBound();
        $ldap->method('search')->willReturn(false);
        $cas = $this->createMock(CasClientInterface::class);
        $cas->method('getUidUser')->willReturn('f1700jz1');

        $this->expectException(LdapException::class);
        $this->expectExceptionMessage('introuvable dans le ldap');

        new DroitsUtilisateur($config, $ldap, $cas);
    }

    public function testThrowsNoEtabToDisplayExceptionWhenUserHasNoGroupsAndNoUai(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->ldapConnectedAndBound();
        $ldap->expects($this->once())->method('search')->willReturn([
            'count' => 1,
            0 => ['ismemberof' => ['count' => 0]],
        ]);
        $cas = $this->createMock(CasClientInterface::class);
        $cas->method('getUidUser')->willReturn('f1700jz1');

        $this->expectException(NoEtabToDisplayException::class);

        new DroitsUtilisateur($config, $ldap, $cas);
    }

    public function testResolvesSirenFromUsersOwnUai(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->ldapConnectedAndBound();
        $ldap->method('search')->willReturnCallback(
            fn(string $baseDn, string $filter, array $attributes) => in_array('escouai', $attributes, true)
                ? [
                    'count' => 1,
                    0 => [
                        'ismemberof' => ['count' => 0],
                        'escouai' => ['count' => 1, 0 => '0290009C'],
                    ],
                ]
                : [
                    'count' => 1,
                    0 => ['entstructuresiren' => ['count' => 1, 0 => 'SIREN0290009C']],
                ]
        );
        $cas = $this->createMock(CasClientInterface::class);
        $cas->method('getUidUser')->willReturn('f1700jyr');

        $droitsUtilisateur = new DroitsUtilisateur($config, $ldap, $cas);

        $this->assertSame(['SIREN0290009C'], $droitsUtilisateur->getTabSiren());
    }

    public function testResolvesAllLyceesForLyceeAdminGroup(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->ldapConnectedAndBound();
        $ldap->method('search')->willReturnCallback(
            fn(string $baseDn, string $filter, array $attributes) => in_array('ismemberof', $attributes, true)
                ? [
                    'count' => 1,
                    0 => ['ismemberof' => ['count' => 1, 0 => 'esco:admin:Indicateurs:central']],
                ]
                : [
                    'count' => 2,
                    0 => ['entstructuresiren' => ['count' => 1, 0 => 'SIREN_LYCEE_A']],
                    1 => ['entstructuresiren' => ['count' => 1, 0 => 'SIREN_LYCEE_B']],
                ]
        );
        $cas = $this->createMock(CasClientInterface::class);
        $cas->method('getUidUser')->willReturn('admin-lycee');

        $droitsUtilisateur = new DroitsUtilisateur($config, $ldap, $cas);

        $this->assertSame(['SIREN_LYCEE_A', 'SIREN_LYCEE_B'], $droitsUtilisateur->getTabSiren());
    }

    public function testThrowsLdapExceptionWhenStructSearchFails(): void {
        $config = $this->configReturning(self::LDAP_CONF);
        $ldap = $this->ldapConnectedAndBound();
        $ldap->method('search')->willReturnCallback(
            fn(string $baseDn, string $filter, array $attributes) => in_array('escouai', $attributes, true)
                ? [
                    'count' => 1,
                    0 => [
                        'ismemberof' => ['count' => 0],
                        'escouai' => ['count' => 1, 0 => '0290009C'],
                    ],
                ]
                : false
        );
        $cas = $this->createMock(CasClientInterface::class);
        $cas->method('getUidUser')->willReturn('f1700jyr');

        $this->expectException(LdapException::class);
        $this->expectExceptionMessage('Impossible de trouver le ou les établissements');

        new DroitsUtilisateur($config, $ldap, $cas);
    }
}
