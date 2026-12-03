<?php

namespace App\DataFixtures;

use App\Entity\Artist;
use App\Entity\Genre;
use App\Entity\Playlist;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    private const GENRES = ['Рок', 'Поп', 'Джаз', 'Электроника', 'Хип-хоп', 'Классика'];

    private const ARTISTS = [
        'Queen' => 'Великобритания',
        'Daft Punk' => 'Франция',
        'Miles Davis' => 'США',
        'Кино' => 'Россия',
    ];

    private const PLAYLISTS = [
        'Для работы' => 'Музыка, под которую хорошо сосредоточиться',
        'В дорогу' => 'Любимое для долгих поездок',
    ];

    public function load(ObjectManager $manager): void
    {
        foreach (self::GENRES as $name) {
            $manager->persist((new Genre())->setName($name));
        }

        foreach (self::ARTISTS as $name => $country) {
            $manager->persist((new Artist())->setName($name)->setCountry($country));
        }

        foreach (self::PLAYLISTS as $name => $description) {
            $manager->persist((new Playlist())->setName($name)->setDescription($description));
        }

        $manager->flush();
    }
}
