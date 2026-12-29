<?php

namespace App\Weezevent;

/**
 * Le message est affiché aux utilisateurs : il ne contient jamais d'adresse
 * d'appel, car celle-ci porte la clé API et le jeton.
 */
class WeezeventException extends \RuntimeException
{
}
