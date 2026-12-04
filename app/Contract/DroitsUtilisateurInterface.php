<?php

namespace App\Contract;

interface DroitsUtilisateurInterface {
    /**
     * Retourne la liste des siren des établissements que l'utilisateur peut voir
     *
     * @return array<string>
     */
    public function getTabSiren(): array;
}
