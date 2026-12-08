<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class FileUploader
{
    private const SETTINGS = [
        'audio' => [
            'required' => 'Загрузите аудиофайл',
            'wrongType' => 'Допустимые аудиоформаты: MP3, OGG, WAV, FLAC, M4A, AAC',
            'extensions' => ['mp3', 'ogg', 'wav', 'flac', 'm4a', 'aac'],
            'maxBytes' => 26214400,
        ],
        'covers' => [
            'required' => 'Загрузите обложку',
            'wrongType' => 'Обложка должна быть изображением JPEG, PNG, WEBP или GIF',
            'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            'maxBytes' => 2097152,
        ],
    ];

    public function __construct(
        private readonly SluggerInterface $slugger,
        private readonly string $projectDir,
    ) {
    }

    public function validate(?UploadedFile $file, string $kind, bool $required): array
    {
        $settings = self::SETTINGS[$kind];
        $errors = [];

        if (null === $file) {
            if ($required) {
                $errors[] = $settings['required'];
            }

            return $errors;
        }

        $extension = strtolower((string) pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (!in_array($extension, $settings['extensions'], true)) {
            $errors[] = $settings['wrongType'];
        }
        if ($file->getSize() > $settings['maxBytes']) {
            $errors[] = 'Файл слишком большой';
        }

        return $errors;
    }

    public function upload(UploadedFile $file, string $kind): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = strtolower((string) $this->slugger->slug($name));
        if ('' === $name) {
            $name = $kind;
        }

        $extension = strtolower((string) pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $filename = $name.'-'.uniqid().'.'.$extension;

        $file->move($this->projectDir.'/public/uploads/'.$kind, $filename);

        return $filename;
    }

    public function remove(?string $filename, string $kind): void
    {
        if (empty($filename)) {
            return;
        }

        $path = $this->path($filename, $kind);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    public function path(string $filename, string $kind): string
    {
        return $this->projectDir.'/public/uploads/'.$kind.'/'.basename($filename);
    }

    public function exists(?string $filename, string $kind): bool
    {
        return !empty($filename) && file_exists($this->path($filename, $kind));
    }
}
