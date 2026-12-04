<?php

namespace App\Contract;

interface CasClientInterface {
    /**
     * Retourne l'identifiant de l'utilisateur courant
     */
    public function getUidUser(): string;
}
