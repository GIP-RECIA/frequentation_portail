<?php

namespace App;

use phpCAS;
use App\Config;
use App\Contract\CasClientInterface;
use App\Contract\ConfigInterface;
use App\Exception\CasException;

/**
 * Permet de gérer le cas
 */
class Cas implements CasClientInterface {
    private ConfigInterface $config;
    private static ?Cas $instance = null; // L'attribut qui stockera l'instance unique

    /**
     * La méthode statique qui permet d'instancier ou de récupérer l'instance unique
     *
     * @return Cas L'instance Cas
     **/
    public static function getInstance(): Cas {
        self::$instance ??= new Cas();

        return self::$instance;
    }

    /**
     * Le constructeur avec sa logique est privé pour empêcher l'instanciation en dehors de la classe
     **/
    private function __construct() {
        $this->config = Config::getInstance();
    }

    /**
     * Initialisation de la connexion au CAS et force l'authentification
     */
    public function init(): void {
        if ($this->config->get('env') !== "dev") {
            $configCas = $this->config->get('cas');
            $cas_host = $configCas["host"];
            $cas_port = $configCas["port"];
            $cas_context = $configCas["context"];
            $cas_server_ca_cert_path = $configCas["certificat"];
            $cas_service_base_url = $configCas["service_base_url"] ?? null;

            if (empty($cas_service_base_url)) {
                throw new CasException("La clé de configuration 'cas.service_base_url' est manquante ou vide : obligatoire depuis apereo/phpcas 1.6.");
            }

            $cas_reals_hosts = [$cas_host];
            //si uniquement tranmission attribut
            phpCAS::setDebug(false);
            //phpCAS::setVerbose(true);

            phpCAS::client(CAS_VERSION_2_0, $cas_host, $cas_port, $cas_context, $cas_service_base_url);
            //phpCAS::client(SAML_VERSION_1_1, $cas_host, $cas_port, $cas_context, $cas_service_base_url);
            
            phpCAS::setCasServerCACert($cas_server_ca_cert_path);
            phpCAS::handleLogoutRequests(true, $cas_reals_hosts);
            phpCAS::forceAuthentication();
        }
    }

    /**
     * Lance la déconnexion du CAS
     */
    public function logout(): void {
        phpCAS::logout();
    }

    /**
     * Récupère un attribut CAS dans la session
     *
     * @param string $attributeName Le nom de l'attribut a récupérer
     *
     * @return string La valeur récupérée
     */
    public function getAttribute(string $attributeName): ?string {
        if ($this->config->get('env') === "dev") {
            return null;
        }

        return $_SESSION['phpCAS']['attributes'][$attributeName];
    }

    /**
     * Retourne l'identifiant de l'utilisateur courant
     *
     * @return string L'uid de l'utilisateur
     */
    public function getUidUser(): string {
        if ($this->config->get('env') !== "dev") {
            return strtolower(phpCAS::getUser());
        }

        $debugUid = $this->config->get('debug', 'uid');

        if ($debugUid !== null) {
            return strtolower($debugUid);
        }

        throw new CasException("Impossible de récupérer l'uid de l'utilisateur");
    }
}
