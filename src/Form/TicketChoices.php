<?php

namespace App\Form;

use App\Weezevent\Dto\Ticket;

final class TicketChoices
{
    /**
     * @param list<Ticket> $tickets
     *
     * @return array<string, string> libellé => identifiant, trié
     */
    public static function fromTickets(array $tickets): array
    {
        $choices = [];
        foreach ($tickets as $ticket) {
            $label = mb_convert_case($ticket->name, \MB_CASE_TITLE);
            // Deux catégories peuvent porter le même nom.
            $choices[isset($choices[$label]) ? $label.' ('.$ticket->id.')' : $label] = $ticket->id;
        }
        ksort($choices, \SORT_NATURAL | \SORT_FLAG_CASE);

        return $choices;
    }
}
