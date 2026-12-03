<?php

namespace App\Service;

use App\Entity\Playlist;
use App\Entity\Track;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final class LibraryExporter
{
    public function __construct(
        private readonly FileUploader $files,
        private readonly Filesystem $filesystem,
        #[Autowire('%kernel.project_dir%/var/export')]
        private readonly string $exportDirectory,
    ) {
    }

    /** @param Track[] $tracks */
    public function tracksToCsv(array $tracks): string
    {
        $path = $this->newPath('tracks', 'csv');

        $handle = fopen($path, 'w');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Не удалось создать файл "%s"', $path));
        }

        try {
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Название', 'Исполнитель', 'Жанр', 'Год', 'Длительность', 'Плейлисты'], ';', '"', '');

            foreach ($tracks as $track) {
                $playlists = [];
                foreach ($track->getPlaylists() as $playlist) {
                    $playlists[] = (string) $playlist->getName();
                }

                fputcsv($handle, [
                    $track->getId(),
                    $track->getTitle(),
                    $track->getArtist()?->getName(),
                    $track->getGenre()?->getName(),
                    $track->getReleaseYear(),
                    $track->getDurationFormatted(),
                    implode(', ', $playlists),
                ], ';', '"', '');
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    public function playlistToM3u(Playlist $playlist): string
    {
        $path = $this->newPath('playlist', 'm3u');
        $this->filesystem->dumpFile($path, $this->buildM3u($playlist));

        return $path;
    }

    /** @return array{path: string, added: int, missing: int} */
    public function playlistToZip(Playlist $playlist): array
    {
        $path = $this->newPath('playlist', 'zip');

        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException(sprintf('Не удалось создать архив "%s"', $path));
        }

        $added = 0;
        $missing = 0;
        foreach ($playlist->getTracks() as $track) {
            $audio = $track->getAudioFilename();
            if (!$this->files->exists($audio, FileUploader::AUDIO)) {
                ++$missing;
                continue;
            }

            $zip->addFile($this->files->path((string) $audio, FileUploader::AUDIO), $this->entryName($track));
            ++$added;
        }

        $zip->addFromString('playlist.m3u', $this->buildM3u($playlist));
        $zip->close();

        return ['path' => $path, 'added' => $added, 'missing' => $missing];
    }

    public function entryName(Track $track): string
    {
        $base = sprintf('%s - %s', $track->getArtist()?->getName(), $track->getTitle());
        $base = trim((string) preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $base));
        $extension = pathinfo((string) $track->getAudioFilename(), PATHINFO_EXTENSION) ?: 'mp3';

        return $base.'.'.$extension;
    }

    private function buildM3u(Playlist $playlist): string
    {
        $lines = ['#EXTM3U', '#PLAYLIST:'.$playlist->getName()];

        foreach ($playlist->getTracks() as $track) {
            $lines[] = sprintf(
                '#EXTINF:%d,%s - %s',
                $track->getDurationSeconds(),
                $track->getArtist()?->getName(),
                $track->getTitle(),
            );
            $lines[] = $this->entryName($track);
        }

        return implode("\n", $lines)."\n";
    }

    private function newPath(string $prefix, string $extension): string
    {
        $this->filesystem->mkdir($this->exportDirectory);

        return sprintf('%s/%s-%s-%s.%s', $this->exportDirectory, $prefix, date('Ymd-His'), bin2hex(random_bytes(3)), $extension);
    }
}
