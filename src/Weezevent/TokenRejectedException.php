<?php

namespace App\Weezevent;

/** Le jeton est absent, invalide ou expiré (365 jours). */
final class TokenRejectedException extends WeezeventException
{
}
