<?php

namespace App\Entity;

use App\Repository\VehicleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VehicleRepository::class)]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'vehicles')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $owner = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $brand = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $model = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $color = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^[0-9A-Za-z]{1,8}\s*[-–]?\s*[A-Za-z0-9]{1,4}\s*[-–]?\s*[0-9A-Za-z]{1,4}$/', message: 'vehicle.plate.invalid')]
    private ?string $plate = null;

    /** Nombre de places passagers que le véhicule peut offrir. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 8)]
    private ?int $seats = 4;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $photoFront = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $photoRear = null;

    /** Photo recto de la carte grise. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $registrationCardRecto = null;

    /** Photo verso de la carte grise. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $registrationCardVerso = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): static
    {
        $this->brand = null === $brand ? null : trim($brand);

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): static
    {
        $this->model = null === $model ? null : trim($model);

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): static
    {
        $this->color = null === $color ? null : trim($color);

        return $this;
    }

    public function getPlate(): ?string
    {
        return $this->plate;
    }

    public function setPlate(?string $plate): static
    {
        $this->plate = null === $plate ? null : strtoupper(preg_replace('/\s+/', '', trim($plate)) ?? '');

        return $this;
    }

    public function getSeats(): ?int
    {
        return $this->seats;
    }

    public function setSeats(?int $seats): static
    {
        $this->seats = $seats;

        return $this;
    }

    public function getPhotoFront(): ?string
    {
        return $this->photoFront;
    }

    public function setPhotoFront(?string $photoFront): static
    {
        $this->photoFront = $photoFront;

        return $this;
    }

    public function getPhotoRear(): ?string
    {
        return $this->photoRear;
    }

    public function setPhotoRear(?string $photoRear): static
    {
        $this->photoRear = $photoRear;

        return $this;
    }

    public function getRegistrationCardRecto(): ?string
    {
        return $this->registrationCardRecto;
    }

    public function setRegistrationCardRecto(?string $registrationCardRecto): static
    {
        $this->registrationCardRecto = $registrationCardRecto;

        return $this;
    }

    public function getRegistrationCardVerso(): ?string
    {
        return $this->registrationCardVerso;
    }

    public function setRegistrationCardVerso(?string $registrationCardVerso): static
    {
        $this->registrationCardVerso = $registrationCardVerso;

        return $this;
    }

    public function getPhotoFrontPath(): ?string
    {
        return null === $this->photoFront ? null : '/uploads/vehicles/'.$this->photoFront;
    }

    public function getPhotoRearPath(): ?string
    {
        return null === $this->photoRear ? null : '/uploads/vehicles/'.$this->photoRear;
    }

    public function getRegistrationCardRectoPath(): ?string
    {
        return null === $this->registrationCardRecto ? null : '/uploads/vehicles/'.$this->registrationCardRecto;
    }

    public function getRegistrationCardVersoPath(): ?string
    {
        return null === $this->registrationCardVerso ? null : '/uploads/vehicles/'.$this->registrationCardVerso;
    }

    public function getPhotoPath(): ?string
    {
        return $this->getPhotoFrontPath();
    }

    public function getLabel(): string
    {
        return trim($this->brand.' '.$this->model);
    }

    public function __toString(): string
    {
        return $this->getLabel();
    }
}
