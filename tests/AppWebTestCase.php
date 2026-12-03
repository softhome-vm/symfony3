<?php

namespace App\Tests;

use App\Entity\Artist;
use App\Entity\Genre;
use App\Entity\Playlist;
use App\Entity\Track;
use App\Service\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

abstract class AppWebTestCase extends WebTestCase
{
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    protected function tearDown(): void
    {
        $files = static::getContainer()->get(FileUploader::class);
        foreach ($this->em->getRepository(Track::class)->findAll() as $track) {
            $files->remove($track->getAudioFilename(), FileUploader::AUDIO);
            $files->remove($track->getCoverFilename(), FileUploader::COVERS);
        }

        parent::tearDown();
    }

    protected function tokenFor(string $pageUrl, string $actionSuffix): string
    {
        $crawler = $this->client->request('GET', $pageUrl);

        return $crawler->filter(sprintf('form[action$="%s"] input[name="_token"]', $actionSuffix))->attr('value');
    }

    /** @return array{Artist, Genre} */
    protected function seedArtistAndGenre(string $artist = 'Queen', string $genre = 'Рок'): array
    {
        $artistEntity = (new Artist())->setName($artist)->setCountry('Великобритания');
        $genreEntity = (new Genre())->setName($genre);
        $this->em->persist($artistEntity);
        $this->em->persist($genreEntity);
        $this->em->flush();

        return [$artistEntity, $genreEntity];
    }

    protected function seedPlaylist(string $name = 'Для работы'): Playlist
    {
        $playlist = (new Playlist())->setName($name);
        $this->em->persist($playlist);
        $this->em->flush();

        return $playlist;
    }

    protected function createTrackViaForm(Artist $artist, Genre $genre, string $title = 'Bohemian Rhapsody'): Track
    {
        $token = $this->tokenFor('/tracks', '/tracks/create');

        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => $title,
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 1975,
            'duration' => '5:55',
            'description' => 'Классика рока',
        ], [
            'audio' => $this->wavUpload(),
        ]);

        $this->em->clear();
        $track = $this->em->getRepository(Track::class)->findOneBy(['title' => $title]);
        self::assertNotNull($track, 'Трек должен быть создан');

        return $track;
    }

    protected function wavUpload(string $name = 'song.wav'): UploadedFile
    {
        $samples = str_repeat("\x00\x00", 800);
        $data = 'RIFF'.pack('V', 36 + \strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', \strlen($samples)).$samples;

        return $this->tempUpload($data, $name, 'audio/x-wav', '.wav');
    }

    protected function pngUpload(string $name = 'cover.png'): UploadedFile
    {
        return $this->tempUpload((string) base64_decode(self::PNG_BASE64), $name, 'image/png', '.png');
    }

    protected function textUpload(): UploadedFile
    {
        return $this->tempUpload("это не аудио\n", 'notes.txt', 'text/plain', '.txt');
    }

    protected function uploadsDir(string $kind): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/public/uploads/'.$kind;
    }

    private function tempUpload(string $content, string $name, string $mime, string $suffix): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl').$suffix;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }
}
