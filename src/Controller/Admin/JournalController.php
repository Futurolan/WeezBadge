<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Journal\Action;
use App\Journal\JournalFilter;
use App\Repository\JournalRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class JournalController extends AppController
{
    #[Route('/admin/journal', name: 'adminJournalPage', methods: ['GET'])]
    public function __invoke(Request $request, JournalRepository $journal): Response
    {
        $filter = JournalFilter::fromRequest($request);
        $count = $journal->countMatching($filter);
        $pages = max(1, (int) ceil($count / JournalRepository::PER_PAGE));
        $page = min($pages, max(1, (int) $request->query->filter('page', 1, \FILTER_VALIDATE_INT, ['flags' => \FILTER_NULL_ON_FAILURE])));

        return $this->render('admin/journal.html.twig', [
            'entries' => $journal->search($filter, $page),
            'filter' => $filter,
            'count' => $count,
            'page' => $page,
            'pages' => $pages,
            'actors' => $journal->actors(),
            'actions' => Action::cases(),
        ]);
    }
}
