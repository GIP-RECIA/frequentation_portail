<?php

namespace App;

use App\Contract\ConfigInterface;
use App\Contract\DroitsUtilisateurInterface;

/**
 * Met en cache en session le résultat d'un DroitsUtilisateurInterface,
 * pour éviter de retaper le LDAP à chaque page tant que la session est valide
 */
class SessionCachedDroitsUtilisateur implements DroitsUtilisateurInterface {
    /** @var array<string> */
    private array $tabSiren;

    /**
     * @param callable(): DroitsUtilisateurInterface $factory N'est appelée qu'en cas de cache manquant
     */
    public function __construct(callable $factory, ConfigInterface $config) {
        session_start();

        if (array_key_exists('tabSiren', $_SESSION) && $config->get('debug', 'disableCacheSession') !== true) {
            $this->tabSiren = $_SESSION['tabSiren'];
        } else {
            $this->tabSiren = $factory()->getTabSiren();
            $_SESSION['tabSiren'] = $this->tabSiren;
        }
    }

    /**
     * Instancie avec les implémentations réelles (LDAP/config/CAS), mises en cache en session
     */
    public static function createDefault(): self {
        $config = Config::getInstance();

        return new self(
            fn() => new DroitsUtilisateur($config, new LdapClient(), Cas::getInstance()),
            $config
        );
    }

    public function getTabSiren(): array {
        return $this->tabSiren;
    }
}
