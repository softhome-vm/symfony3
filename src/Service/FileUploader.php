<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class FileUploader
{
    public const COVERS = 'covers';
    public const AUDIO = 'audio';

    private const COVER_MAX_SIZE = '2M';
    private const AUDIO_MAX_SIZE = '25M';

    private const COVER_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    private const AUDIO_MIME_TYPES = [
        'audio/mpeg', 'audio/mp3', 'audio/ogg', 'application/ogg', 'audio/wav', 'audio/x-wav',
        'audio/vnd.wave', 'audio/flac', 'audio/x-flac', 'audio/mp4', 'audio/x-m4a', 'audio/aac',
    ];

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly SluggerInterface $slugger,
        private readonly Filesystem $filesystem,
        #[Autowire('%kernel.project_dir%/public/uploads')]
        private readonly string $uploadsDirectory,
    ) {
    }

    /** @return string[] */
    public function validate(?UploadedFile $file, string $kind, bool $required): array
    {
        if (null === $file) {
            return $required ? [self::COVERS === $kind ? 'Загрузите обложку' : 'Загрузите аудиофайл'] : [];
        }

        $constraint = self::COVERS === $kind
            ? new Assert\Image(
                maxSize: self::COVER_MAX_SIZE,
                mimeTypes: self::COVER_MIME_TYPES,
                maxSizeMessage: 'Обложка слишком большая (максимум {{ limit }} {{ suffix }})',
                mimeTypesMessage: 'Обложка должна быть изображением JPEG, PNG, WEBP или GIF',
                uploadIniSizeErrorMessage: 'Обложка превышает лимит сервера ({{ limit }} {{ suffix }})',
                uploadErrorMessage: 'Не удалось загрузить обложку',
            )
            : new Assert\File(
                maxSize: self::AUDIO_MAX_SIZE,
                mimeTypes: self::AUDIO_MIME_TYPES,
                maxSizeMessage: 'Аудиофайл слишком большой (максимум {{ limit }} {{ suffix }})',
                mimeTypesMessage: 'Допустимые аудиоформаты: MP3, OGG, WAV, FLAC, M4A, AAC',
                uploadIniSizeErrorMessage: 'Аудиофайл превышает лимит сервера ({{ limit }} {{ suffix }})',
                uploadErrorMessage: 'Не удалось загрузить аудиофайл',
            );

        $errors = [];
        foreach ($this->validator->validate($file, $constraint) as $violation) {
            $errors[] = (string) $violation->getMessage();
        }

        return $errors;
    }

    public function upload(UploadedFile $file, string $kind): string
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = strtolower((string) $this->slugger->slug($originalName));
        $extension = $file->guessExtension() ?? (self::COVERS === $kind ? 'jpg' : 'mp3');
        $filename = sprintf('%s-%s.%s', '' !== $safeName ? $safeName : $kind, uniqid(), $extension);

        $directory = $this->directory($kind);
        $this->filesystem->mkdir($directory);
        $file->move($directory, $filename);

        return $filename;
    }

    public function remove(?string $filename, string $kind): void
    {
        if (null === $filename || '' === $filename) {
            return;
        }

        $path = $this->path($filename, $kind);
        if ($this->filesystem->exists($path)) {
            $this->filesystem->remove($path);
        }
    }

    public function path(string $filename, string $kind): string
    {
        return $this->directory($kind).'/'.basename($filename);
    }

    public function exists(?string $filename, string $kind): bool
    {
        return null !== $filename && '' !== $filename && $this->filesystem->exists($this->path($filename, $kind));
    }

    private function directory(string $kind): string
    {
        return $this->uploadsDirectory.'/'.$kind;
    }
}
