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
    public function index(Request $request): Response
    {
        return $this->renderPage($request, null);
    }

    #[Route('/artists/{id}/edit', name: 'app_artist_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Artist $artist, Request $request): Response
    {
        return $this->renderPage($request, $artist);
    }

    #[Route('/artists/create', name: 'app_artist_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $artist = new Artist();
        $errors = $this->save($artist, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, null, $errors);
        }

        $this->addFlash('success', 'Исполнитель «'.$artist->getName().'» добавлен');

        return $this->redirectToRoute('app_artist_index');
    }

    #[Route('/artists/{id}/update', name: 'app_artist_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Artist $artist, Request $request): Response
    {
        $errors = $this->save($artist, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, $artist, $errors);
        }

        $this->addFlash('success', 'Исполнитель «'.$artist->getName().'» обновлён');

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
            $this->addFlash('error', 'Нельзя удалить «'.$artist->getName().'»: у исполнителя есть треки ('.$tracksCount.'). Сначала удалите или переназначьте их');

            return $this->redirectToRoute('app_artist_index');
        }

        $name = $artist->getName();
        $this->entityManager->remove($artist);
        $this->entityManager->flush();

        $this->addFlash('success', 'Исполнитель «'.$name.'» удалён');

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

        foreach ($this->validator->errors($artist) as $error) {
            $errors[] = $error;
        }

        if ([] !== $errors) {
            return $errors;
        }

        $this->entityManager->persist($artist);
        $this->entityManager->flush();

        return [];
    }

    private function renderPage(Request $request, ?Artist $editArtist, array $errors = []): Response
    {
        $old = [] !== $errors ? $request->request->all() : [];
        $status = [] !== $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ([] !== $old) {
            $form = [
                'name' => (string) ($old['name'] ?? ''),
                'country' => (string) ($old['country'] ?? ''),
            ];
        } else {
            $form = [
                'name' => $editArtist?->getName() ?? '',
                'country' => $editArtist?->getCountry() ?? '',
            ];
        }

        return $this->render('artist/index.html.twig', [
            'artists' => $this->artists->findAllSorted(),
            'editArtist' => $editArtist,
            'form' => $form,
            'errors' => $errors,
        ], new Response(status: $status));
    }
}
