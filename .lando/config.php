<?php

// Configuration pour l'environnement Lando (copiée dans include/config.php
// au premier `lando start` si ce fichier n'existe pas encore).

return [
    'db' => [
        'host' => "database",
        'port' => 3306,
        'dbName' => "frequentation_portail",
        'user' => "frequentation",
        'password' => "frequentation",
    ],
    // Inutilisé en env "dev" : le CAS est court-circuité
    'cas' => [
        'host' => "secure.giprecia.net",
        'port' => 443,
        'context' => "cas",
        'certificat' => "",
        'service_base_url' => "",
    ],
    // Annuaire de test ../docker-openldap-test (réseau docker recia-local)
    'ldap' => [
        'protocole' => "ldap",
        'host' => "openldap-test",
        'port' => 389,
        'dn' => "cn=admin,ou=administrateurs,dc=esco-centre,dc=fr",
        'password' => "admin",
    ],
    'twig' => [
        'templatesDir' => 'templates',
        'cacheDir' => 'cache',
    ],
    'importDir' => 'xml',
    // "dev" : pas de CAS, uid pris dans debug.uid, uai fictif à l'import
    'env' => "dev",
    'departments' => [18, 28, 29, 36, 37, 41, 45],
    'debug' => [
        // Utilisateurs utiles de l'annuaire de test :
        //   F1700jyr  directeur  lycée  0290009C
        //   F1700k1t  directeur  collège 0291595B
        //   F1700jz1  enseignant lycée + collège
        //   admin     membre des groupes *:admin:central (mais pas *:admin:Indicateurs:central)
        'uid' => "F1700jz1",
        // Sinon la liste des SIREN autorisés reste en session après un changement d'uid
        'disableCacheSession' => true,
    ],
];
