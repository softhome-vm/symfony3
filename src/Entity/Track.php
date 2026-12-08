<?php

namespace App\Entity;

use App\Repository\TrackRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TrackRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(
    fields: ['title', 'artist'],
    message: 'У этого исполнителя уже есть трек с таким названием',
    errorPath: 'title',
)]
class Track
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(message: 'Укажите название трека')]
    #[Assert\Length(max: 200, maxMessage: 'Название трека должно быть не длиннее {{ limit }} символов')]
    private ?string $title = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull(message: 'Укажите год выпуска (числом)')]
    #[Assert\Range(
        min: 1900,
        max: 2100,
        notInRangeMessage: 'Год выпуска должен быть от {{ min }} до {{ max }}',
    )]
    private ?int $releaseYear = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Укажите длительность в формате мм:сс, например 3:45')]
    #[Assert\Range(
        min: 1,
        max: 7200,
        notInRangeMessage: 'Длительность трека должна быть от 0:01 до 120:00',
    )]
    private ?int $durationSeconds = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000, maxMessage: 'Описание должно быть не длиннее {{ limit }} символов')]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    private ?string $audioFilename = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $coverFilename = null;

    #[ORM\ManyToOne(inversedBy: 'tracks')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Выберите исполнителя')]
    private ?Artist $artist = null;

    #[ORM\ManyToOne(inversedBy: 'tracks')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Выберите жанр')]
    private ?Genre $genre = null;

    /** @var Collection<int, Playlist> */
    #[ORM\ManyToMany(targetEntity: Playlist::class, inversedBy: 'tracks')]
    #[ORM\JoinTable(name: 'track_playlist')]
    #[ORM\JoinColumn(name: 'track_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'playlist_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $playlists;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->playlists = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getReleaseYear(): ?int
    {
        return $this->releaseYear;
    }

    public function setReleaseYear(?int $releaseYear): static
    {
        $this->releaseYear = $releaseYear;

        return $this;
    }

    public function getDurationSeconds(): ?int
    {
        return $this->durationSeconds;
    }

    public function setDurationSeconds(?int $durationSeconds): static
    {
        $this->durationSeconds = $durationSeconds;

        return $this;
    }

    public function getDurationFormatted(): string
    {
        if (null === $this->durationSeconds) {
            return '';
        }

        $minutes = intdiv($this->durationSeconds, 60);
        $seconds = $this->durationSeconds % 60;

        return $minutes.':'.($seconds < 10 ? '0'.$seconds : (string) $seconds);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getAudioFilename(): ?string
    {
        return $this->audioFilename;
    }

    public function setAudioFilename(?string $audioFilename): static
    {
        $this->audioFilename = $audioFilename;

        return $this;
    }

    public function getCoverFilename(): ?string
    {
        return $this->coverFilename;
    }

    public function setCoverFilename(?string $coverFilename): static
    {
        $this->coverFilename = $coverFilename;

        return $this;
    }

    public function getArtist(): ?Artist
    {
        return $this->artist;
    }

    public function setArtist(?Artist $artist): static
    {
        $this->artist = $artist;

        return $this;
    }

    public function getGenre(): ?Genre
    {
        return $this->genre;
    }

    public function setGenre(?Genre $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    /** @return Collection<int, Playlist> */
    public function getPlaylists(): Collection
    {
        return $this->playlists;
    }

    public function addPlaylist(Playlist $playlist): static
    {
        if (!$this->playlists->contains($playlist)) {
            $this->playlists->add($playlist);
        }

        return $this;
    }

    public function removePlaylist(Playlist $playlist): static
    {
        $this->playlists->removeElement($playlist);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
