<?php

namespace App;

use App\Contract\LdapClientInterface;

/**
 * Enveloppe les fonctions ext-ldap derrière LdapClientInterface
 */
class LdapClient implements LdapClientInterface {
    /** @var \LDAP\Connection|false */
    private $connection = false;

    public function connect(string $protocol, string $host, int $port): bool {
        $this->connection = ldap_connect("{$protocol}://{$host}:{$port}");

        if ($this->connection === false) {
            return false;
        }

        ldap_set_option($this->connection, LDAP_OPT_PROTOCOL_VERSION, 3);

        return true;
    }

    public function bind(string $dn, string $password): bool {
        return ldap_bind($this->connection, $dn, $password);
    }

    public function search(string $baseDn, string $filter, array $attributes): array|false {
        $sr = ldap_search($this->connection, $baseDn, $filter, $attributes);

        if ($sr === false) {
            return false;
        }

        return ldap_get_entries($this->connection, $sr);
    }

    public function close(): void {
        if ($this->connection !== false) {
            ldap_close($this->connection);
        }
    }
}
