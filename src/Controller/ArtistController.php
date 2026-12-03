<?php

namespace App\Controller;

use App\Entity\Artist;
use App\Repository\ArtistRepository;
use App\Service\EntityValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ArtistController extends AbstractController
{
    public function __construct(
        private readonly ArtistRepository $artists,
        private readonly EntityManagerInterface $entityManager,
        private readonly EntityValidator $validator,
    ) {
    }

    #[Route('/artists', name: 'app_artist_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->renderPage(null);
    }

    #[Route('/artists/{id}/edit', name: 'app_artist_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Artist $artist): Response
    {
        return $this->renderPage($artist);
    }

    #[Route('/artists/create', name: 'app_artist_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $artist = new Artist();
        $errors = $this->save($artist, $request);

        if ([] !== $errors) {
            return $this->renderPage(null, $errors, $request->request->all(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', sprintf('Исполнитель «%s» добавлен', $artist->getName()));

        return $this->redirectToRoute('app_artist_index');
    }

    #[Route('/artists/{id}/update', name: 'app_artist_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Artist $artist, Request $request): Response
    {
        $errors = $this->save($artist, $request);

        if ([] !== $errors) {
            $this->entityManager->refresh($artist);

            return $this->renderPage($artist, $errors, $request->request->all(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', sprintf('Исполнитель «%s» обновлён', $artist->getName()));

        return $this->redirectToRoute('app_artist_index');
    }

    #[Route('/artists/{id}/delete', name: 'app_artist_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Artist $artist, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('artist_delete_'.$artist->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_artist_index');
        }

        $tracksCount = $artist->getTracks()->count();
        if ($tracksCount > 0) {
            $this->addFlash('error', sprintf('Нельзя удалить «%s»: у исполнителя есть треки (%d). Сначала удалите или переназначьте их', $artist->getName(), $tracksCount));

            return $this->redirectToRoute('app_artist_index');
        }

        $name = $artist->getName();
        $this->entityManager->remove($artist);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('Исполнитель «%s» удалён', $name));

        return $this->redirectToRoute('app_artist_index');
    }

    /** @return string[] */
    private function save(Artist $artist, Request $request): array
    {
        $errors = [];

        if (!$this->isCsrfTokenValid('artist_save', (string) $request->request->get('_token'))) {
            $errors[] = 'Неверный CSRF-токен, обновите страницу и попробуйте снова';
        }

        $country = trim((string) $request->request->get('country', ''));
        $artist->setName(trim((string) $request->request->get('name', '')));
        $artist->setCountry('' === $country ? null : $country);

        $errors = array_merge($errors, $this->validator->errors($artist));

        if ([] !== $errors) {
            return $errors;
        }

        $this->entityManager->persist($artist);
        $this->entityManager->flush();

        return [];
    }

    /**
     * @param string[]             $errors
     * @param array<string, mixed> $old
     */
    private function renderPage(?Artist $editArtist, array $errors = [], array $old = [], int $status = Response::HTTP_OK): Response
    {
        $form = [] !== $old
            ? ['name' => (string) ($old['name'] ?? ''), 'country' => (string) ($old['country'] ?? '')]
            : ['name' => $editArtist?->getName() ?? '', 'country' => $editArtist?->getCountry() ?? ''];

        return $this->render('artist/index.html.twig', [
            'artists' => $this->artists->findAllSorted(),
            'editArtist' => $editArtist,
            'form' => $form,
            'errors' => $errors,
        ], new Response(status: $status));
    }
}
