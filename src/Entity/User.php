<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte unique : la même personne peut publier des trajets (conducteur)
 * et en réserver (passager). Le « mode » n'est qu'un choix d'affichage.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'uniq_users_email', columns: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'user.email.taken')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 60)]
    private ?string $firstName = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 60)]
    private ?string $lastName = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{9,18}$/', message: 'user.phone.invalid')]
    private ?string $phone = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $bio = null;

    /** Nom du fichier photo dans public/uploads/profiles (facultatif). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $photo = null;

    /** Photo recto de la carte nationale (CNIE). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $nationalIdRecto = null;

    /** Photo verso de la carte nationale (CNIE). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $nationalIdVerso = null;

    /** Photo recto du permis de conduire. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $licensePhotoRecto = null;

    /** Photo verso du permis de conduire. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $licensePhotoVerso = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Vehicle> */
    #[ORM\OneToMany(targetEntity: Vehicle::class, mappedBy: 'owner', orphanRemoval: true)]
    private Collection $vehicles;

    /** @var Collection<int, Trip> */
    #[ORM\OneToMany(targetEntity: Trip::class, mappedBy: 'driver')]
    private Collection $trips;

    /** @var Collection<int, Booking> */
    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'passenger')]
    private Collection $bookings;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->vehicles = new ArrayCollection();
        $this->trips = new ArrayCollection();
        $this->bookings = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = null === $email ? null : mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Aucun mot de passe en clair n'est conservé sur l'entité.
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = null === $firstName ? null : trim($firstName);

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = null === $lastName ? null : trim($lastName);

        return $this;
    }

    /** Nom affiché publiquement : prénom + initiale du nom. */
    public function getDisplayName(): string
    {
        $initial = mb_substr((string) $this->lastName, 0, 1);

        return trim($this->firstName.' '.('' !== $initial ? mb_strtoupper($initial).'.' : ''));
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getInitials(): string
    {
        return mb_strtoupper(mb_substr((string) $this->firstName, 0, 1).mb_substr((string) $this->lastName, 0, 1));
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = $bio;

        return $this;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    /** Chemin public de la photo, ou null si le profil n'en a pas. */
    public function getPhotoPath(): ?string
    {
        return null === $this->photo || '' === $this->photo ? null : '/uploads/profiles/'.$this->photo;
    }

    public function getNationalIdRecto(): ?string
    {
        return $this->nationalIdRecto;
    }

    public function setNationalIdRecto(?string $nationalIdRecto): static
    {
        $this->nationalIdRecto = $nationalIdRecto;

        return $this;
    }

    public function getNationalIdVerso(): ?string
    {
        return $this->nationalIdVerso;
    }

    public function setNationalIdVerso(?string $nationalIdVerso): static
    {
        $this->nationalIdVerso = $nationalIdVerso;

        return $this;
    }

    public function getNationalIdRectoPath(): ?string
    {
        return null === $this->nationalIdRecto || '' === $this->nationalIdRecto
            ? null
            : '/uploads/ids/'.$this->nationalIdRecto;
    }

    public function getNationalIdVersoPath(): ?string
    {
        return null === $this->nationalIdVerso || '' === $this->nationalIdVerso
            ? null
            : '/uploads/ids/'.$this->nationalIdVerso;
    }

    public function getLicensePhotoRecto(): ?string
    {
        return $this->licensePhotoRecto;
    }

    public function setLicensePhotoRecto(?string $licensePhotoRecto): static
    {
        $this->licensePhotoRecto = $licensePhotoRecto;

        return $this;
    }

    public function getLicensePhotoVerso(): ?string
    {
        return $this->licensePhotoVerso;
    }

    public function setLicensePhotoVerso(?string $licensePhotoVerso): static
    {
        $this->licensePhotoVerso = $licensePhotoVerso;

        return $this;
    }

    public function getLicensePhotoRectoPath(): ?string
    {
        return null === $this->licensePhotoRecto || '' === $this->licensePhotoRecto
            ? null
            : '/uploads/licenses/'.$this->licensePhotoRecto;
    }

    public function getLicensePhotoVersoPath(): ?string
    {
        return null === $this->licensePhotoVerso || '' === $this->licensePhotoVerso
            ? null
            : '/uploads/licenses/'.$this->licensePhotoVerso;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, Vehicle> */
    public function getVehicles(): Collection
    {
        return $this->vehicles;
    }

    /** @return Collection<int, Trip> */
    public function getTrips(): Collection
    {
        return $this->trips;
    }

    /** @return Collection<int, Booking> */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }
}
