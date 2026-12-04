<?php

namespace App\Contract;

interface LdapClientInterface {
    /**
     * Ouvre la connexion au serveur LDAP
     */
    public function connect(string $protocol, string $host, int $port): bool;

    /**
     * S'authentifie auprès du serveur LDAP
     */
    public function bind(string $dn, string $password): bool;

    /**
     * Recherche des entrées dans l'annuaire et retourne leurs attributs
     *
     * @param array<string> $attributes
     *
     * @return array|false Le même format de retour que ldap_get_entries()
     */
    public function search(string $baseDn, string $filter, array $attributes): array|false;

    /**
     * Ferme la connexion LDAP
     */
    public function close(): void;
}
