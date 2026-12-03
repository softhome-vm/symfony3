<?php

namespace App\Tests\Controller;

use App\Entity\Track;
use App\Tests\AppWebTestCase;

final class TrackControllerTest extends AppWebTestCase
{
    public function testIndexShowsEmptyState(): void
    {
        $this->client->request('GET', '/tracks');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Треков пока нет');
    }

    public function testHomeRedirectsToTracks(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/tracks');
    }

    public function testCreateWithInvalidDataShowsValidationErrors(): void
    {
        $token = $this->tokenFor('/tracks', '/tracks/create');

        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => '',
            'release_year' => 1500,
            'duration' => 'abc',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.errors', 'Укажите название трека');
        self::assertSelectorTextContains('.errors', 'Выберите исполнителя');
        self::assertSelectorTextContains('.errors', 'Выберите жанр');
        self::assertSelectorTextContains('.errors', 'Год выпуска должен быть от 1900 до 2100');
        self::assertSelectorTextContains('.errors', 'Укажите длительность в формате мм:сс');
        self::assertSelectorTextContains('.errors', 'Загрузите аудиофайл');
        self::assertCount(0, $this->em->getRepository(Track::class)->findAll());
    }

    public function testCreateWithInvalidCsrfTokenIsRejected(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();

        $this->client->request('POST', '/tracks/create', [
            '_token' => 'wrong',
            'title' => 'X',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 2000,
            'duration' => '1:00',
        ], ['audio' => $this->wavUpload()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.errors', 'Неверный CSRF-токен');
        self::assertCount(0, $this->em->getRepository(Track::class)->findAll());
    }

    public function testRejectsNonAudioFile(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $token = $this->tokenFor('/tracks', '/tracks/create');

        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => 'Заметки',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 2000,
            'duration' => '1:00',
        ], ['audio' => $this->textUpload()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.errors', 'Допустимые аудиоформаты');
        self::assertCount(0, $this->em->getRepository(Track::class)->findAll());
    }

    public function testCreateUpdateAndDeleteTrackManagesFilesAndFlashMessages(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $token = $this->tokenFor('/tracks', '/tracks/create');

        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => 'Bohemian Rhapsody',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 1975,
            'duration' => '5:55',
            'description' => 'Классика рока',
        ], ['audio' => $this->wavUpload('Свой файл.wav'), 'cover' => $this->pngUpload()]);

        self::assertResponseRedirects('/tracks');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Трек «Bohemian Rhapsody» добавлен');
        self::assertSelectorTextContains('table', 'Bohemian Rhapsody');
        self::assertSelectorTextContains('table', '5:55');

        $this->em->clear();
        $track = $this->em->getRepository(Track::class)->findOneBy(['title' => 'Bohemian Rhapsody']);
        self::assertNotNull($track);
        self::assertSame(355, $track->getDurationSeconds());
        $oldAudio = $this->uploadsDir('audio').'/'.$track->getAudioFilename();
        $cover = $this->uploadsDir('covers').'/'.$track->getCoverFilename();
        self::assertFileExists($oldAudio);
        self::assertFileExists($cover);

        $token = $this->tokenFor('/tracks/'.$track->getId().'/edit', '/update');
        $this->client->request('POST', '/tracks/'.$track->getId().'/update', [
            '_token' => $token,
            'title' => 'Bohemian Rhapsody (Remastered)',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 2011,
            'duration' => '5:56',
            'remove_cover' => '1',
        ], ['audio' => $this->wavUpload('new.wav')]);

        self::assertResponseRedirects('/tracks');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'обновлён');

        $this->em->clear();
        $track = $this->em->find(Track::class, $track->getId());
        self::assertSame('Bohemian Rhapsody (Remastered)', $track->getTitle());
        self::assertNull($track->getCoverFilename());
        self::assertFileDoesNotExist($oldAudio, 'Старый аудиофайл должен быть удалён');
        self::assertFileDoesNotExist($cover, 'Обложка должна быть удалена');
        $newAudio = $this->uploadsDir('audio').'/'.$track->getAudioFilename();
        self::assertFileExists($newAudio);

        $token = $this->tokenFor('/tracks', '/tracks/'.$track->getId().'/delete');
        $this->client->request('POST', '/tracks/'.$track->getId().'/delete', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-success', 'удалён');
        self::assertFileDoesNotExist($newAudio);
        self::assertCount(0, $this->em->getRepository(Track::class)->findAll());
    }

    public function testDuplicateTitleForSameArtistIsRejected(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $this->createTrackViaForm($artist, $genre, 'Bohemian Rhapsody');

        $token = $this->tokenFor('/tracks', '/tracks/create');
        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => 'Bohemian Rhapsody',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 1975,
            'duration' => '5:55',
        ], ['audio' => $this->wavUpload()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.errors', 'У этого исполнителя уже есть трек с таким названием');
        self::assertCount(1, $this->em->getRepository(Track::class)->findAll());
    }

    public function testSearchAndGenreFilter(): void
    {
        [$artist, $rock] = $this->seedArtistAndGenre();
        $this->createTrackViaForm($artist, $rock, 'Bohemian Rhapsody');
        $this->createTrackViaForm($artist, $rock, 'Radio Ga Ga');

        $this->client->request('GET', '/tracks?search=radio');
        self::assertSelectorTextContains('table', 'Radio Ga Ga');
        self::assertSelectorTextNotContains('table', 'Bohemian Rhapsody');

        $this->client->request('GET', '/tracks?search=nothing-like-this');
        self::assertSelectorTextContains('table', 'Ничего не найдено');
    }

    public function testDownloadAndCsvExport(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $track = $this->createTrackViaForm($artist, $genre);

        $this->client->request('GET', '/tracks/'.$track->getId().'/download');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('content-disposition'));

        $this->client->request('GET', '/tracks/export');
        self::assertResponseIsSuccessful();
        $csv = (string) file_get_contents($this->client->getResponse()->getFile()->getPathname());
        self::assertStringContainsString('Bohemian Rhapsody;', str_replace('"', '', $csv));
        self::assertStringContainsString('5:55', $csv);
    }

    public function testExportOfEmptyLibraryShowsWarning(): void
    {
        $this->client->request('GET', '/tracks/export');
        self::assertResponseRedirects('/tracks');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-warning', 'Нечего экспортировать');
    }

    public function testArtistAndGenreWithTracksCannotBeDeleted(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $this->createTrackViaForm($artist, $genre);

        $token = $this->tokenFor('/artists', '/artists/'.$artist->getId().'/delete');
        $this->client->request('POST', '/artists/'.$artist->getId().'/delete', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Нельзя удалить');

        $token = $this->tokenFor('/genres', '/genres/'.$genre->getId().'/delete');
        $this->client->request('POST', '/genres/'.$genre->getId().'/delete', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'используется в треках');
    }
}
