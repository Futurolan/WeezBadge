<?php

namespace App\Repository;

use App\Entity\JournalEntry;
use App\Journal\JournalFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<JournalEntry> */
final class JournalRepository extends ServiceEntityRepository
{
    public const int PER_PAGE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JournalEntry::class);
    }

    /** @return list<JournalEntry> de la plus récente à la plus ancienne */
    public function search(JournalFilter $filter, int $page): array
    {
        return $this->filtered($filter)
            ->orderBy('entry.id', 'DESC')
            ->setFirstResult(($page - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE)
            ->getQuery()
            ->getResult();
    }

    public function countMatching(JournalFilter $filter): int
    {
        return (int) $this->filtered($filter)->select('COUNT(entry.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return array<string, string> le nom de chaque personne présente dans le journal, par adresse */
    public function actors(): array
    {
        $rows = $this->createQueryBuilder('entry')
            ->select('entry.actorEmail AS email', 'MAX(entry.actorName) AS name')
            ->where('entry.actorEmail IS NOT NULL')
            ->groupBy('entry.actorEmail')
            ->orderBy('name')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'name', 'email');
    }

    public function deleteBefore(\DateTimeImmutable $limit): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE FROM '.JournalEntry::class.' entry WHERE entry.date < :limit')
            ->setParameter('limit', $limit)
            ->execute();
    }

    private function filtered(JournalFilter $filter): QueryBuilder
    {
        $query = $this->createQueryBuilder('entry');
        if ('' !== $filter->actor) {
            $query->andWhere('entry.actorEmail = :actor')->setParameter('actor', $filter->actor);
        }
        if (null !== $filter->action) {
            $query->andWhere('entry.action = :action')->setParameter('action', $filter->action);
        }
        if ('' !== $filter->text) {
            $query
                ->andWhere('entry.target LIKE :text OR entry.category LIKE :text OR entry.details LIKE :text OR entry.actorName LIKE :text OR entry.actorEmail LIKE :text')
                ->setParameter('text', '%'.addcslashes($filter->text, '%_\\').'%');
        }
        if (null !== $filter->from) {
            $query->andWhere('entry.date >= :from')->setParameter('from', $filter->from);
        }
        if (null !== $filter->to) {
            $query->andWhere('entry.date < :to')->setParameter('to', $filter->to->modify('+1 day'));
        }

        return $query;
    }
}
