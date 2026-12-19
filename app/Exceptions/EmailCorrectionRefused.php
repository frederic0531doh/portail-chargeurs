<?php

namespace App\Exceptions;

/** Correction de l'e-mail refusée : erreur codée dans l'API, flash `error` sur le web (bootstrap/app.php). */
class EmailCorrectionRefused extends PortailException {}
