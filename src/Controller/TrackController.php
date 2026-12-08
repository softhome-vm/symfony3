<?php

namespace App\Controller;

use App\Entity\Track;
use App\Repository\ArtistRepository;
use App\Repository\GenreRepository;
use App\Repository\PlaylistRepository;
use App\Repository\TrackRepository;
use App\Service\EntityValidator;
use App\Service\FileUploader;
use App\Service\LibraryExporter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TrackController extends AbstractController
{
    public function __construct(
        private readonly TrackRepository $tracks,
        private readonly ArtistRepository $artists,
        private readonly GenreRepository $genres,
        private readonly PlaylistRepository $playlists,
        private readonly EntityManagerInterface $entityManager,
        private readonly EntityValidator $validator,
        private readonly FileUploader $files,
        private readonly LibraryExporter $exporter,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks', name: 'app_track_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderPage($request, null);
    }

    #[Route('/tracks/export', name: 'app_track_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $tracks = $this->findTracks($request);

        if ([] === $tracks) {
            $this->addFlash('warning', 'Нечего экспортировать: список треков пуст');

            return $this->redirectToRoute('app_track_index');
        }

        $path = $this->exporter->tracksToCsv($tracks);

        return $this->file($path, 'tracks.csv');
    }

    #[Route('/tracks/{id}/edit', name: 'app_track_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Track $track, Request $request): Response
    {
        return $this->renderPage($request, $track);
    }

    #[Route('/tracks/create', name: 'app_track_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $track = new Track();

        $errors = $this->save($track, $request, true);

        if ([] !== $errors) {
            return $this->renderPage($request, null, $errors);
        }

        $this->addFlash('success', 'Трек «'.$track->getTitle().'» добавлен в библиотеку');

        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks/{id}/update', name: 'app_track_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Track $track, Request $request): Response
    {
        $errors = $this->save($track, $request, false);

        if ([] !== $errors) {
            return $this->renderPage($request, $track, $errors);
        }

        $this->addFlash('success', 'Трек «'.$track->getTitle().'» обновлён');

        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks/{id}/delete', name: 'app_track_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Track $track, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('track_delete_'.$track->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_track_index');
        }

        $title = $track->getTitle();
        $audio = $track->getAudioFilename();
        $cover = $track->getCoverFilename();

        $this->entityManager->remove($track);
        $this->entityManager->flush();

        $this->files->remove($audio, 'audio');
        $this->files->remove($cover, 'covers');

        $this->addFlash('success', 'Трек «'.$title.'» удалён, файлы очищены с диска');

        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks/{id}/download', name: 'app_track_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(Track $track): Response
    {
        $audio = $track->getAudioFilename();

        if (!$this->files->exists($audio, 'audio')) {
            $this->addFlash('error', 'Аудиофайл трека «'.$track->getTitle().'» не найден на диске');

            return $this->redirectToRoute('app_track_index');
        }

        return $this->file($this->files->path((string) $audio, 'audio'), $this->exporter->entryName($track));
    }

    /** @return string[] */
    private function save(Track $track, Request $request, bool $isNew): array
    {
        $errors = [];

        if (!$this->isCsrfTokenValid('track_save', (string) $request->request->get('_token'))) {
            $errors[] = 'Неверный CSRF-токен, обновите страницу и попробуйте снова';
        }

        $description = trim((string) $request->request->get('description', ''));

        $track->setTitle(trim((string) $request->request->get('title', '')));
        $track->setReleaseYear($this->toInt($request->request->get('release_year')));
        $track->setDurationSeconds($this->parseDuration((string) $request->request->get('duration', '')));
        $track->setDescription('' === $description ? null : $description);
        $track->setArtist($this->artists->find($this->toInt($request->request->get('artist_id')) ?? 0));
        $track->setGenre($this->genres->find($this->toInt($request->request->get('genre_id')) ?? 0));

        foreach ($this->validator->errors($track) as $error) {
            $errors[] = $error;
        }

        $audioFile = $this->uploadedFile($request, 'audio');
        $coverFile = $this->uploadedFile($request, 'cover');
        $removeCover = '1' === (string) $request->request->get('remove_cover');

        foreach ($this->files->validate($audioFile, 'audio', $isNew) as $error) {
            $errors[] = $error;
        }
        foreach ($this->files->validate($coverFile, 'covers', false) as $error) {
            $errors[] = $error;
        }

        if ([] !== $errors) {
            return $errors;
        }

        $oldAudio = $track->getAudioFilename();
        $oldCover = $track->getCoverFilename();
        $newAudio = null;
        $newCover = null;

        if (null !== $audioFile) {
            $newAudio = $this->files->upload($audioFile, 'audio');
            $track->setAudioFilename($newAudio);
        }

        if (null !== $coverFile) {
            $newCover = $this->files->upload($coverFile, 'covers');
            $track->setCoverFilename($newCover);
        } elseif ($removeCover) {
            $track->setCoverFilename(null);
        }

        $this->syncPlaylists($track, $request);

        try {
            $this->entityManager->persist($track);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $this->files->remove($newAudio, 'audio');
            $this->files->remove($newCover, 'covers');

            return ['Не удалось сохранить: такой трек уже существует'];
        }

        if (null !== $newAudio) {
            $this->files->remove($oldAudio, 'audio');
        }
        if ($oldCover !== $track->getCoverFilename()) {
            $this->files->remove($oldCover, 'covers');
        }

        return [];
    }

    private function syncPlaylists(Track $track, Request $request): void
    {
        $selected = [];

        foreach ($request->request->all('playlist_ids') as $value) {
            $id = $this->toInt($value);
            if (null === $id) {
                continue;
            }

            $playlist = $this->playlists->find($id);
            if (null !== $playlist) {
                $selected[] = $playlist;
            }
        }

        foreach ($track->getPlaylists()->toArray() as $playlist) {
            if (!\in_array($playlist, $selected, true)) {
                $track->removePlaylist($playlist);
            }
        }
        foreach ($selected as $playlist) {
            $track->addPlaylist($playlist);
        }
    }

    /** @return Track[] */
    private function findTracks(Request $request): array
    {
        $search = trim((string) $request->query->get('search', ''));
        $genre = $this->genres->find($this->toInt($request->query->get('genre')) ?? 0);

        return $this->tracks->search($search, $genre);
    }

    private function renderPage(Request $request, ?Track $editTrack, array $errors = []): Response
    {
        $old = [] !== $errors ? $request->request->all() : [];
        $status = [] !== $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ([] !== $old) {
            $form = [
                'title' => (string) ($old['title'] ?? ''),
                'release_year' => (string) ($old['release_year'] ?? ''),
                'duration' => (string) ($old['duration'] ?? ''),
                'description' => (string) ($old['description'] ?? ''),
                'artist_id' => (int) ($old['artist_id'] ?? 0),
                'genre_id' => (int) ($old['genre_id'] ?? 0),
                'playlist_ids' => [],
            ];
            foreach ((array) ($old['playlist_ids'] ?? []) as $id) {
                $form['playlist_ids'][] = (int) $id;
            }
        } else {
            $form = [
                'title' => $editTrack?->getTitle() ?? '',
                'release_year' => $editTrack?->getReleaseYear() ?? '',
                'duration' => $editTrack?->getDurationFormatted() ?? '',
                'description' => $editTrack?->getDescription() ?? '',
                'artist_id' => $editTrack?->getArtist()?->getId() ?? 0,
                'genre_id' => $editTrack?->getGenre()?->getId() ?? 0,
                'playlist_ids' => [],
            ];
            if (null !== $editTrack) {
                foreach ($editTrack->getPlaylists() as $playlist) {
                    $form['playlist_ids'][] = $playlist->getId();
                }
            }
        }

        $genreFilter = $this->toInt($request->query->get('genre'));

        return $this->render('track/index.html.twig', [
            'tracks' => $this->findTracks($request),
            'editTrack' => $editTrack,
            'form' => $form,
            'errors' => $errors,
            'search' => trim((string) $request->query->get('search', '')),
            'genreFilter' => $genreFilter,
            'artists' => $this->artists->findAllSorted(),
            'genres' => $this->genres->findAllSorted(),
            'playlists' => $this->playlists->findAllSorted(),
        ], new Response(status: $status));
    }

    private function uploadedFile(Request $request, string $field): ?UploadedFile
    {
        $file = $request->files->get($field);

        return $file instanceof UploadedFile ? $file : null;
    }

    private function toInt(mixed $value): ?int
    {
        $value = trim((string) $value);

        return ctype_digit($value) ? (int) $value : null;
    }

    private function parseDuration(string $value): ?int
    {
        $parts = explode(':', trim($value));

        if (2 !== count($parts)) {
            return null;
        }
        if (!ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
            return null;
        }
        if ((int) $parts[1] > 59) {
            return null;
        }

        return (int) $parts[0] * 60 + (int) $parts[1];
    }
}
