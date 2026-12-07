<?php

namespace App\Enums;

/** @deprecated remplacé par le workflow dpeParcoursPublication */
enum ConfigurationPublicationEnum : string {

    case MCCC = 'publication_mccc';
    case MAQUETTE = 'publication_maquette';
}