<?php

namespace App\Journal;

/** Les actions gardées dans le journal. La valeur est enregistrée en base : ne pas la renommer. */
enum Action: string
{
    case Login = 'login';
    case LoginRefused = 'login_refused';
    case Logout = 'logout';
    case BadgeCreated = 'badge_created';
    case BadgesImported = 'badges_imported';
    case BadgeUpdated = 'badge_updated';
    case BadgeResent = 'badge_resent';
    case BadgeDownloaded = 'badge_downloaded';
    case BadgeDeleted = 'badge_deleted';
    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserRights = 'user_rights';
    case UserUnlinked = 'user_unlinked';
    case UserDeleted = 'user_deleted';
    case DefaultCategory = 'default_category';
    case TokenRenewed = 'token_renewed';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Connexion',
            self::LoginRefused => 'Connexion refusée',
            self::Logout => 'Déconnexion',
            self::BadgeCreated => 'Badge créé',
            self::BadgesImported => 'Badges importés',
            self::BadgeUpdated => 'Badge modifié',
            self::BadgeResent => 'Badge renvoyé par e-mail',
            self::BadgeDownloaded => 'Badge téléchargé',
            self::BadgeDeleted => 'Badge supprimé',
            self::UserCreated => 'Utilisateur ajouté',
            self::UserUpdated => 'Utilisateur modifié',
            self::UserRights => "Droits d'accès modifiés",
            self::UserUnlinked => 'Lien Google réinitialisé',
            self::UserDeleted => 'Utilisateur supprimé',
            self::DefaultCategory => 'Catégorie par défaut choisie',
            self::TokenRenewed => 'Jeton Weezevent renouvelé',
        };
    }
}
