<?php

namespace App\Controller;

use App\Entity\Playlist;
use App\Entity\Track;
use App\Repository\PlaylistRepository;
use App\Repository\TrackRepository;
use App\Service\EntityValidator;
use App\Service\LibraryExporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PlaylistController extends AbstractController
{
    public function __construct(
        private readonly PlaylistRepository $playlists,
        private readonly TrackRepository $tracks,
        private readonly EntityManagerInterface $entityManager,
        private readonly EntityValidator $validator,
        private readonly LibraryExporter $exporter,
    ) {
    }

    #[Route('/playlists', name: 'app_playlist_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderPage($request, null);
    }

    #[Route('/playlists/{id}', name: 'app_playlist_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Playlist $playlist): Response
    {
        $available = [];

        foreach ($this->tracks->search() as $track) {
            if (!$playlist->getTracks()->contains($track)) {
                $available[] = $track;
            }
        }

        return $this->render('playlist/show.html.twig', [
            'playlist' => $playlist,
            'availableTracks' => $available,
        ]);
    }

    #[Route('/playlists/{id}/edit', name: 'app_playlist_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Playlist $playlist, Request $request): Response
    {
        return $this->renderPage($request, $playlist);
    }

    #[Route('/playlists/create', name: 'app_playlist_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $playlist = new Playlist();
        $errors = $this->save($playlist, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, null, $errors);
        }

        $this->addFlash('success', 'Плейлист «'.$playlist->getName().'» создан');

        return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
    }

    #[Route('/playlists/{id}/update', name: 'app_playlist_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Playlist $playlist, Request $request): Response
    {
        $errors = $this->save($playlist, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, $playlist, $errors);
        }

        $this->addFlash('success', 'Плейлист «'.$playlist->getName().'» обновлён');

        return $this->redirectToRoute('app_playlist_index');
    }

    #[Route('/playlists/{id}/delete', name: 'app_playlist_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Playlist $playlist, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('playlist_delete_'.$playlist->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_playlist_index');
        }

        $name = $playlist->getName();
        $count = $playlist->getTracks()->count();

        $this->entityManager->remove($playlist);
        $this->entityManager->flush();

        $this->addFlash('success', 'Плейлист «'.$name.'» удалён (треки в библиотеке сохранены: '.$count.')');

        return $this->redirectToRoute('app_playlist_index');
    }

    #[Route('/playlists/{id}/tracks/add', name: 'app_playlist_track_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addTrack(Playlist $playlist, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('playlist_tracks_'.$playlist->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
        }

        $track = $this->tracks->find((int) $request->request->get('track_id'));

        if (null === $track) {
            $this->addFlash('error', 'Выберите трек, который нужно добавить');
        } elseif ($playlist->getTracks()->contains($track)) {
            $this->addFlash('info', 'Трек «'.$track->getTitle().'» уже есть в плейлисте');
        } else {
            $track->addPlaylist($playlist);
            $this->entityManager->flush();
            $this->addFlash('success', 'Трек «'.$track->getTitle().'» добавлен в плейлист');
        }

        return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
    }

    #[Route('/playlists/{id}/tracks/{track}/remove', name: 'app_playlist_track_remove', requirements: ['id' => '\d+', 'track' => '\d+'], methods: ['POST'])]
    public function removeTrack(Playlist $playlist, Track $track, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('playlist_tracks_'.$playlist->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
        }

        $track->removePlaylist($playlist);
        $this->entityManager->flush();

        $this->addFlash('success', 'Трек «'.$track->getTitle().'» убран из плейлиста');

        return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
    }

    #[Route('/playlists/{id}/export/m3u', name: 'app_playlist_export_m3u', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportM3u(Playlist $playlist): Response
    {
        if ($playlist->getTracks()->isEmpty()) {
            $this->addFlash('warning', 'В плейлисте нет треков — экспортировать нечего');

            return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
        }

        return $this->file($this->exporter->playlistToM3u($playlist), $playlist->getName().'.m3u');
    }

    #[Route('/playlists/{id}/export/zip', name: 'app_playlist_export_zip', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportZip(Playlist $playlist): Response
    {
        if ($playlist->getTracks()->isEmpty()) {
            $this->addFlash('warning', 'В плейлисте нет треков — экспортировать нечего');

            return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
        }

        $result = $this->exporter->playlistToZip($playlist);

        if (0 === $result['added']) {
            $this->addFlash('error', 'Не удалось собрать архив: аудиофайлы треков не найдены на диске');

            return $this->redirectToRoute('app_playlist_show', ['id' => $playlist->getId()]);
        }

        return $this->file($result['path'], $playlist->getName().'.zip');
    }

    /** @return string[] */
    private function save(Playlist $playlist, Request $request): array
    {
        $errors = [];

        if (!$this->isCsrfTokenValid('playlist_save', (string) $request->request->get('_token'))) {
            $errors[] = 'Неверный CSRF-токен, обновите страницу и попробуйте снова';
        }

        $description = trim((string) $request->request->get('description', ''));
        $playlist->setName(trim((string) $request->request->get('name', '')));
        $playlist->setDescription('' === $description ? null : $description);

        foreach ($this->validator->errors($playlist) as $error) {
            $errors[] = $error;
        }

        if ([] !== $errors) {
            return $errors;
        }

        $this->entityManager->persist($playlist);
        $this->entityManager->flush();

        return [];
    }

    private function renderPage(Request $request, ?Playlist $editPlaylist, array $errors = []): Response
    {
        $old = [] !== $errors ? $request->request->all() : [];
        $status = [] !== $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ([] !== $old) {
            $form = [
                'name' => (string) ($old['name'] ?? ''),
                'description' => (string) ($old['description'] ?? ''),
            ];
        } else {
            $form = [
                'name' => $editPlaylist?->getName() ?? '',
                'description' => $editPlaylist?->getDescription() ?? '',
            ];
        }

        return $this->render('playlist/index.html.twig', [
            'playlists' => $this->playlists->findAllSorted(),
            'editPlaylist' => $editPlaylist,
            'form' => $form,
            'errors' => $errors,
        ], new Response(status: $status));
    }
}
