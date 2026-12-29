<?php

namespace App\Service;

use App\Weezevent\Dto\Participant;

/** Regroupe les participants d'un tournoi par équipe, c'est-à-dire par acheteur. */
final class Teams
{
    private const string TEAM_NAME_QUESTION = "Dénomination de l'équipe";

    /**
     * @param list<Participant> $participants
     *
     * @return list<array{id: string, name: string, members: list<Participant>}>
     */
    public static function group(array $participants): array
    {
        $teams = [];
        foreach ($participants as $participant) {
            $id = $participant->buyer->id ?? '';
            $teams[$id] ??= ['id' => $id, 'name' => self::name($participant), 'members' => []];
            $teams[$id]['members'][] = $participant;
        }

        return array_values($teams);
    }

    private static function name(Participant $participant): string
    {
        if (null === $participant->buyer) {
            return 'Sans équipe';
        }
        foreach ($participant->buyer->answers as $answer) {
            if (self::TEAM_NAME_QUESTION === $answer->label && '' !== $answer->value) {
                return $answer->value;
            }
        }

        return 'Équipe '.$participant->buyer->id;
    }
}
