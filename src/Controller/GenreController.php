<?php

namespace App\Controller;

use App\Entity\Genre;
use App\Repository\GenreRepository;
use App\Service\EntityValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GenreController extends AbstractController
{
    public function __construct(
        private readonly GenreRepository $genres,
        private readonly EntityManagerInterface $entityManager,
        private readonly EntityValidator $validator,
    ) {
    }

    #[Route('/genres', name: 'app_genre_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderPage($request, null);
    }

    #[Route('/genres/{id}/edit', name: 'app_genre_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Genre $genre, Request $request): Response
    {
        return $this->renderPage($request, $genre);
    }

    #[Route('/genres/create', name: 'app_genre_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $genre = new Genre();
        $errors = $this->save($genre, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, null, $errors);
        }

        $this->addFlash('success', 'Жанр «'.$genre->getName().'» добавлен');

        return $this->redirectToRoute('app_genre_index');
    }

    #[Route('/genres/{id}/update', name: 'app_genre_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Genre $genre, Request $request): Response
    {
        $errors = $this->save($genre, $request);

        if ([] !== $errors) {
            return $this->renderPage($request, $genre, $errors);
        }

        $this->addFlash('success', 'Жанр «'.$genre->getName().'» обновлён');

        return $this->redirectToRoute('app_genre_index');
    }

    #[Route('/genres/{id}/delete', name: 'app_genre_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Genre $genre, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('genre_delete_'.$genre->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен, обновите страницу и попробуйте снова');

            return $this->redirectToRoute('app_genre_index');
        }

        $tracksCount = $genre->getTracks()->count();
        if ($tracksCount > 0) {
            $this->addFlash('warning', 'Жанр «'.$genre->getName().'» используется в треках ('.$tracksCount.') — удаление отменено');

            return $this->redirectToRoute('app_genre_index');
        }

        $name = $genre->getName();
        $this->entityManager->remove($genre);
        $this->entityManager->flush();

        $this->addFlash('success', 'Жанр «'.$name.'» удалён');

        return $this->redirectToRoute('app_genre_index');
    }

    /** @return string[] */
    private function save(Genre $genre, Request $request): array
    {
        $errors = [];

        if (!$this->isCsrfTokenValid('genre_save', (string) $request->request->get('_token'))) {
            $errors[] = 'Неверный CSRF-токен, обновите страницу и попробуйте снова';
        }

        $genre->setName(trim((string) $request->request->get('name', '')));

        foreach ($this->validator->errors($genre) as $error) {
            $errors[] = $error;
        }

        if ([] !== $errors) {
            return $errors;
        }

        $this->entityManager->persist($genre);
        $this->entityManager->flush();

        return [];
    }

    private function renderPage(Request $request, ?Genre $editGenre, array $errors = []): Response
    {
        $old = [] !== $errors ? $request->request->all() : [];
        $status = [] !== $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ([] !== $old) {
            $form = ['name' => (string) ($old['name'] ?? '')];
        } else {
            $form = ['name' => $editGenre?->getName() ?? ''];
        }

        return $this->render('genre/index.html.twig', [
            'genres' => $this->genres->findAllSorted(),
            'editGenre' => $editGenre,
            'form' => $form,
            'errors' => $errors,
        ], new Response(status: $status));
    }
}
