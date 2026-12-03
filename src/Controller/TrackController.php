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
            return $this->renderPage($request, null, $errors, $request->request->all(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', sprintf('Трек «%s» добавлен в библиотеку', $track->getTitle()));

        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks/{id}/update', name: 'app_track_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Track $track, Request $request): Response
    {
        $errors = $this->save($track, $request, false);

        if ([] !== $errors) {
            $this->entityManager->refresh($track);

            return $this->renderPage($request, $track, $errors, $request->request->all(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', sprintf('Трек «%s» обновлён', $track->getTitle()));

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

        $this->files->remove($audio, FileUploader::AUDIO);
        $this->files->remove($cover, FileUploader::COVERS);

        $this->addFlash('success', sprintf('Трек «%s» удалён, файлы очищены с диска', $title));

        return $this->redirectToRoute('app_track_index');
    }

    #[Route('/tracks/{id}/download', name: 'app_track_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(Track $track): Response
    {
        $audio = $track->getAudioFilename();

        if (!$this->files->exists($audio, FileUploader::AUDIO)) {
            $this->addFlash('error', sprintf('Аудиофайл трека «%s» не найден на диске', $track->getTitle()));

            return $this->redirectToRoute('app_track_index');
        }

        return $this->file($this->files->path((string) $audio, FileUploader::AUDIO), $this->exporter->entryName($track));
    }

    /** @return string[] */
    private function save(Track $track, Request $request, bool $isNew): array
    {
        if (0 === $request->request->count() && 0 === $request->files->count() && (int) $request->server->get('CONTENT_LENGTH') > 0) {
            return ['Размер отправленных данных превышает лимит сервера (post_max_size). Выберите файл поменьше'];
        }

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

        $errors = array_merge($errors, $this->validator->errors($track));

        $audioFile = $this->uploadedFile($request, 'audio');
        $coverFile = $this->uploadedFile($request, 'cover');
        $removeCover = '1' === (string) $request->request->get('remove_cover');

        $errors = array_merge(
            $errors,
            $this->files->validate($audioFile, FileUploader::AUDIO, $isNew),
            $this->files->validate($coverFile, FileUploader::COVERS, false),
        );

        if ([] !== $errors) {
            return $errors;
        }

        $oldAudio = $track->getAudioFilename();
        $oldCover = $track->getCoverFilename();
        $newAudio = null;
        $newCover = null;

        if (null !== $audioFile) {
            $newAudio = $this->files->upload($audioFile, FileUploader::AUDIO);
            $track->setAudioFilename($newAudio);
        }

        if (null !== $coverFile) {
            $newCover = $this->files->upload($coverFile, FileUploader::COVERS);
            $track->setCoverFilename($newCover);
        } elseif ($removeCover) {
            $track->setCoverFilename(null);
        }

        $this->syncPlaylists($track, $request);

        try {
            $this->entityManager->persist($track);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $this->files->remove($newAudio, FileUploader::AUDIO);
            $this->files->remove($newCover, FileUploader::COVERS);

            return ['Не удалось сохранить: такой трек уже существует'];
        }

        if (null !== $newAudio) {
            $this->files->remove($oldAudio, FileUploader::AUDIO);
        }
        if ($oldCover !== $track->getCoverFilename()) {
            $this->files->remove($oldCover, FileUploader::COVERS);
        }

        return [];
    }

    private function syncPlaylists(Track $track, Request $request): void
    {
        $ids = array_filter(array_map($this->toInt(...), (array) $request->request->all('playlist_ids')));
        $selected = [] === $ids ? [] : $this->playlists->findBy(['id' => array_values($ids)]);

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

    /**
     * @param string[]             $errors
     * @param array<string, mixed> $old
     */
    private function renderPage(
        Request $request,
        ?Track $editTrack,
        array $errors = [],
        array $old = [],
        int $status = Response::HTTP_OK,
    ): Response {
        if ([] !== $old) {
            $form = [
                'title' => (string) ($old['title'] ?? ''),
                'release_year' => (string) ($old['release_year'] ?? ''),
                'duration' => (string) ($old['duration'] ?? ''),
                'description' => (string) ($old['description'] ?? ''),
                'artist_id' => (int) ($old['artist_id'] ?? 0),
                'genre_id' => (int) ($old['genre_id'] ?? 0),
                'playlist_ids' => array_map('intval', (array) ($old['playlist_ids'] ?? [])),
            ];
        } else {
            $form = [
                'title' => $editTrack?->getTitle() ?? '',
                'release_year' => $editTrack?->getReleaseYear() ?? '',
                'duration' => $editTrack?->getDurationFormatted() ?? '',
                'description' => $editTrack?->getDescription() ?? '',
                'artist_id' => $editTrack?->getArtist()?->getId() ?? 0,
                'genre_id' => $editTrack?->getGenre()?->getId() ?? 0,
                'playlist_ids' => $editTrack ? $editTrack->getPlaylists()->map(static fn ($p) => $p->getId())->toArray() : [],
            ];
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

        return '' !== $value && 1 === preg_match('/^-?\d+$/', $value) ? (int) $value : null;
    }

    private function parseDuration(string $value): ?int
    {
        if (1 !== preg_match('/^(\d{1,3}):([0-5]\d)$/', trim($value), $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
