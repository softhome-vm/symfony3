<?php

namespace App\Tests\Controller;

use App\Entity\Playlist;
use App\Entity\Track;
use App\Tests\AppWebTestCase;

final class PlaylistControllerTest extends AppWebTestCase
{
    public function testCreateAndValidatePlaylist(): void
    {
        $token = $this->tokenFor('/playlists', '/playlists/create');

        $this->client->request('POST', '/playlists/create', ['_token' => $token, 'name' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.errors', 'Укажите название плейлиста');

        $token = $this->tokenFor('/playlists', '/playlists/create');
        $this->client->request('POST', '/playlists/create', ['_token' => $token, 'name' => 'В дорогу']);
        self::assertResponseRedirects();
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-success', 'Плейлист «В дорогу» создан');
    }

    public function testAddRemoveTracksAndExport(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $track = $this->createTrackViaForm($artist, $genre);
        $playlist = $this->seedPlaylist('Для работы');
        $base = '/playlists/'.$playlist->getId();

        $this->client->request('GET', $base.'/export/zip');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'нет треков');

        $token = $this->tokenFor($base, '/tracks/add');
        $this->client->request('POST', $base.'/tracks/add', ['_token' => $token, 'track_id' => $track->getId()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'добавлен в плейлист');

        $token = $this->tokenFor($base, '/tracks/'.$track->getId().'/remove');
        $this->client->request('POST', $base.'/tracks/add', ['_token' => $token, 'track_id' => $track->getId()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'уже есть в плейлисте');

        $this->client->request('GET', $base.'/export/m3u');
        self::assertResponseIsSuccessful();
        $m3u = (string) file_get_contents($this->client->getResponse()->getFile()->getPathname());
        self::assertStringContainsString('#EXTM3U', $m3u);
        self::assertStringContainsString('#EXTINF:355,Queen - Bohemian Rhapsody', $m3u);

        $this->client->request('GET', $base.'/export/zip');
        self::assertResponseIsSuccessful();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->client->getResponse()->getFile()->getPathname()));
        self::assertNotFalse($zip->locateName('playlist.m3u'));
        self::assertNotFalse($zip->locateName('Queen - Bohemian Rhapsody.wav'));
        $zip->close();

        $token = $this->tokenFor($base, '/tracks/'.$track->getId().'/remove');
        $this->client->request('POST', $base.'/tracks/'.$track->getId().'/remove', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'убран из плейлиста');
    }

    public function testDeletingPlaylistKeepsTracks(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $track = $this->createTrackViaForm($artist, $genre);
        $playlist = $this->seedPlaylist();

        $track = $this->em->find(Track::class, $track->getId());
        $track->addPlaylist($this->em->find(Playlist::class, $playlist->getId()));
        $this->em->flush();
        $this->em->clear();

        $token = $this->tokenFor('/playlists', '/playlists/'.$playlist->getId().'/delete');
        $this->client->request('POST', '/playlists/'.$playlist->getId().'/delete', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-success', 'удалён');
        self::assertNull($this->em->find(Playlist::class, $playlist->getId()));
        self::assertNotNull($this->em->find(Track::class, $track->getId()));
    }

    public function testTrackFormAssignsPlaylists(): void
    {
        [$artist, $genre] = $this->seedArtistAndGenre();
        $playlist = $this->seedPlaylist();
        $token = $this->tokenFor('/tracks', '/tracks/create');

        $this->client->request('POST', '/tracks/create', [
            '_token' => $token,
            'title' => 'Radio Ga Ga',
            'artist_id' => $artist->getId(),
            'genre_id' => $genre->getId(),
            'release_year' => 1984,
            'duration' => '5:48',
            'playlist_ids' => [$playlist->getId()],
        ], ['audio' => $this->wavUpload()]);

        $this->em->clear();
        $track = $this->em->getRepository(Track::class)->findOneBy(['title' => 'Radio Ga Ga']);
        self::assertNotNull($track);
        self::assertCount(1, $track->getPlaylists());
    }
}
