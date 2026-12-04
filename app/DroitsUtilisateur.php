<?php

namespace App;

use App\Contract\CasClientInterface;
use App\Contract\ConfigInterface;
use App\Contract\DroitsUtilisateurInterface;
use App\Contract\LdapClientInterface;
use App\Exception\LdapException;
use App\Exception\NoEtabToDisplayException;

class DroitsUtilisateur implements DroitsUtilisateurInterface {
    private const array ATTR_A_RECUP_USER = ["ismemberof", "escouai"];
    private const array ATTR_A_RECUP_STRUCT = ["entstructuresiren"];

    /** @var string Pour être admin lycée, il faut faire partie de ce groupe */
    private const string GRP_ADMIN_LYCEE = 'esco:admin:Indicateurs:central';
    /** @var string Pour être admin des collèges d'un département, il faut faire partie de ce groupe */
    private const string GRP_ADMIN_COLLEGE = 'clg%DEP%:admin:Indicateurs:central';
    /** @var string Pour être admin cfa agricole, il faut faire partie de ce groupe */
    private const string GRP_ADMIN_CFA_AGRI = 'agri:admin:Indicateurs:central';
    /** @var string Pour être admin cfa, il faut faire partie de ce groupe */
    private const string GRP_ADMIN_CFA = 'cfa:admin:Indicateurs:central';
    /** @var string Pour être admin ef2s, il faut faire partie de ce groupe */
    private const string GRP_ADMIN_EF2S = 'ef2s:admin:Indicateurs:central';

    /** @var string Le champ de l'uai */
    private const string UAI = 'escouai';

    private ConfigInterface $config;
    private LdapClientInterface $ldap;
    private CasClientInterface $cas;

    /** @var array */
    private $tabSiren = [];

    /**
     * Constructeur
     *
     * @param ConfigInterface     $config La configuration
     * @param LdapClientInterface $ldap   Le client LDAP
     * @param CasClientInterface  $cas    Le client CAS, pour récupérer l'uid de l'utilisateur
     **/
    public function __construct(ConfigInterface $config, LdapClientInterface $ldap, CasClientInterface $cas) {
        $this->config = $config;
        $this->ldap = $ldap;
        $this->cas = $cas;

        $ldapConf = $this->config->get('ldap');

        if (!$this->ldap->connect($ldapConf['protocole'], $ldapConf['host'], $ldapConf['port'])) {
            throw new LdapException("Unable to connect to ldap.");
        }

        if (!$this->ldap->bind($ldapConf['dn'], $ldapConf['password'])) {
            throw new LdapException("Unable to bind to ldap.");
        }

        $this->generateListeSiren();
    }

    /**
     * Destructeur
     */
    public function __destruct() {
        if (isset($this->ldap)) {
            $this->ldap->close();
        }
    }

    public function getTabSiren(): array {
        return $this->tabSiren;
    }

    /**
     * Génère la liste des siren des établissement que l'utilisateur peut voir
     */
    private function generateListeSiren(): void {
        $uid = $this->cas->getUidUser();
        $dn = 'ou=people,dc=esco-centre,dc=fr';
        $userInfos = $this->ldap->search($dn, "(uid={$uid})", self::ATTR_A_RECUP_USER);

        if ($userInfos === false) {
            throw new LdapException("Utilisateur \"{$uid}\" introuvable dans le ldap");
        }

        $filters = array_merge(
            $this->buildAdminGroupFilters($userInfos[0]['ismemberof']),
            $this->buildOwnUaiFilters($userInfos[0])
        );

        // * Si utilisateur lambda : ses uai
        // * Si admin de groupe (lycée, collège d'un département, ...), tous les établissement du groupe
        // * sinon erreur
        $dn_base = explode(",", $dn, 2);
        $structuresDn = "ou=structures,{$dn_base[1]}";
        $filter = '';

        if (!empty($filters)) {
            $filter = "(&(objectclass=ENTEtablissement)(|".implode('', $filters)."))";
            $this->tabSiren = $this->resolveSirenFromFilter($structuresDn, $filter);
        }

        if (empty($this->tabSiren)) {
            throw new NoEtabToDisplayException("L'utilisateur {$uid} ne peut voir aucun établissement : {$filter}");
        }
    }

    /**
     * Fragments de filtre LDAP pour les groupes admin (lycée/cfa/ef2s/collège d'un
     * département) dont l'utilisateur fait partie
     *
     * @param array $groupesMembership La clé 'ismemberof' retournée par ldap_get_entries
     *
     * @return array<string>
     */
    private function buildAdminGroupFilters(array $groupesMembership): array {
        $groupsAdminCollege = [];

        // Construction du tableau de la liste des groupes admin de collège a tester
        foreach ($this->config->get('departments') as $department) {
            $groupsAdminCollege[$department] = str_replace("%DEP%", $department, self::GRP_ADMIN_COLLEGE);
        }

        $filters = [];
        $nbGroupes = $groupesMembership['count'];

        // VERIFICATION SI ADMIN CENTRAL
        // parcours tous les groupes pour chercher si l'utilisateur possède des groupes admin pour l'application
        for ($i = 0; $i < $nbGroupes; $i++) {
            $groupe = $groupesMembership[$i];

            // Enregistre si l'utilisateur est admin dans un des cas
            switch ($groupe) {
                case self::GRP_ADMIN_LYCEE:
                    $filters[] = "(entstructuretypestruct=LYCEE *)";
                    $filters[] = "(entstructuretypestruct=ETABLISSEMENT REGIONAL D'ENSEIGNT ADAPTE)";
                    break;
                case self::GRP_ADMIN_CFA_AGRI:
                    $filters[] = "(entstructuretypestruct=CFA AGRICOLE)";
                    break;
                case self::GRP_ADMIN_CFA:
                    $filters[] = "(entstructuretypestruct=CFA)";
                    break;
                case self::GRP_ADMIN_EF2S:
                    $filters[] = "(entstructuretypestruct=EF2S)";
                    $filters[] = "(entstructuretypestruct=UNIV)";
                    break;
                default:
                    // Groupe non lié à un rôle admin, rien à faire
                    break;
            }

            // Enregistre si l'utilisateur est admin pour les collèges d'un département
            foreach ($groupsAdminCollege as $department => $grpAdminCollegeDep) {
                if ($groupe === $grpAdminCollegeDep) {
                    $filters[] = "(&(entstructuretypestruct=COLLEGE)(entstructureuai=0{$department}*))";
                }
            }
        }

        return $filters;
    }

    /**
     * Fragments de filtre LDAP pour les uai propres de l'utilisateur (cas d'un
     * utilisateur lambda, lié directement à un ou plusieurs établissements)
     *
     * @param array $userInfo L'entrée ldap_get_entries de l'utilisateur ($userInfos[0])
     *
     * @return array<string>
     */
    private function buildOwnUaiFilters(array $userInfo): array {
        if (!isset($userInfo[self::UAI])) {
            return [];
        }

        $countUai = $userInfo[self::UAI]['count'];

        if ($countUai === 0) {
            throw new LdapException("Impossible de récupérer les uai liés à l'utilisateur");
        }

        $filters = [];

        for ($i = 0; $i < $countUai; $i++) {
            $filters[] = "(entstructureuai=".$userInfo[self::UAI][$i].")";
        }

        return $filters;
    }

    /**
     * Joue le filtre combiné et retourne la liste des siren trouvés
     *
     * @return array<string>
     */
    private function resolveSirenFromFilter(string $dn, string $filter): array {
        $etabs = $this->ldap->search($dn, $filter, self::ATTR_A_RECUP_STRUCT);

        if ($etabs === false) {
            throw new LdapException("Impossible de trouver le ou les établissements dans le ldap avec le filtre {$filter}");
        }

        $tabSiren = [];

        foreach ($etabs as $key => $etab) {
            if ($key !== "count" && $etab['entstructuresiren']['count'] > 0) {
                $siren = $etab['entstructuresiren'][0];

                if (!in_array($siren, $tabSiren, true)) {
                    $tabSiren[] = $siren;
                }
            }
        }

        return $tabSiren;
    }
}
