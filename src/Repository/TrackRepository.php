<?php

namespace App\Repository;

use App\Entity\Genre;
use App\Entity\Track;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Track> */
class TrackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Track::class);
    }

    /** @return Track[] */
    public function search(string $query = '', ?Genre $genre = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->addSelect('a', 'g', 'p')
            ->join('t.artist', 'a')
            ->join('t.genre', 'g')
            ->leftJoin('t.playlists', 'p')
            ->orderBy('a.name', 'ASC')
            ->addOrderBy('t.title', 'ASC');

        if ('' !== $query) {
            $qb->andWhere('t.title LIKE :q OR a.name LIKE :q')
                ->setParameter('q', '%'.addcslashes($query, '%_\\').'%');
        }

        if (null !== $genre) {
            $qb->andWhere('t.genre = :genre')->setParameter('genre', $genre);
        }

        return $qb->getQuery()->getResult();
    }
}
