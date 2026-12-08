<?php

namespace App\Service;

use App\Entity\Playlist;
use App\Entity\Track;

class LibraryExporter
{
    public function __construct(private readonly string $projectDir)
    {
    }

    public function tracksToCsv(array $tracks): string
    {
        $path = $this->newPath('tracks', 'csv');
        $file = fopen($path, 'w');

        fwrite($file, "ID;Название;Исполнитель;Жанр;Год;Длительность;Плейлисты\n");

        foreach ($tracks as $track) {
            $artist = $track->getArtist();
            $artistName = '';
            if (null !== $artist) {
                $artistName = $artist->getName();
            }

            $genre = $track->getGenre();
            $genreName = '';
            if (null !== $genre) {
                $genreName = $genre->getName();
            }

            $playlistNames = '';
            foreach ($track->getPlaylists() as $playlist) {
                if ('' !== $playlistNames) {
                    $playlistNames .= ', ';
                }
                $playlistNames .= $playlist->getName();
            }

            $values = [
                $track->getId(),
                $track->getTitle(),
                $artistName,
                $genreName,
                $track->getReleaseYear(),
                $track->getDurationFormatted(),
                $playlistNames,
            ];

            fwrite($file, implode(';', $values)."\n");
        }

        fclose($file);

        return $path;
    }

    public function playlistToM3u(Playlist $playlist): string
    {
        $path = $this->newPath('playlist', 'm3u');
        file_put_contents($path, $this->m3uText($playlist));

        return $path;
    }

    public function playlistToZip(Playlist $playlist): array
    {
        $path = $this->newPath('playlist', 'zip');

        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);

        $added = 0;
        $missing = 0;

        foreach ($playlist->getTracks() as $track) {
            $audio = $track->getAudioFilename();
            $audioPath = $this->projectDir.'/public/uploads/audio/'.$audio;

            if (null !== $audio && file_exists($audioPath)) {
                $zip->addFile($audioPath, $this->entryName($track));
                $added = $added + 1;
            } else {
                $missing = $missing + 1;
            }
        }

        $zip->addFromString('playlist.m3u', $this->m3uText($playlist));
        $zip->close();

        $result = [];
        $result['path'] = $path;
        $result['added'] = $added;
        $result['missing'] = $missing;

        return $result;
    }

    public function entryName(Track $track): string
    {
        $artist = $track->getArtist();
        $artistName = '';
        if (null !== $artist) {
            $artistName = $artist->getName();
        }

        $name = $artistName.' - '.$track->getTitle();

        $forbidden = ['/', '\\', ':', '*', '?', '"', '<', '>', '|'];
        foreach ($forbidden as $character) {
            $name = str_replace($character, '_', $name);
        }

        $extension = pathinfo((string) $track->getAudioFilename(), PATHINFO_EXTENSION);
        if ('' === $extension) {
            $extension = 'mp3';
        }

        return $name.'.'.$extension;
    }

    private function m3uText(Playlist $playlist): string
    {
        $lines = [];

        foreach ($playlist->getTracks() as $track) {
            $lines[] = $this->entryName($track);
        }

        return implode("\n", $lines)."\n";
    }

    private function newPath(string $prefix, string $extension): string
    {
        return $this->projectDir.'/var/export/'.$prefix.'-'.date('Ymd-His').'-'.uniqid().'.'.$extension;
    }
}
