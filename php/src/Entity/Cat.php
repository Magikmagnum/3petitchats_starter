<?php

namespace App\Entity;

use App\Repository\CatRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CatRepository::class)]
class Cat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $modifyAt = null;

    #[ORM\Column(nullable: true)]
    private ?bool $validate = null;

    #[ORM\Column(nullable: true)]
    private ?int $juniorMinWeight = null;

    #[ORM\Column(nullable: true)]
    private ?int $juniorMaxWeight = null;

    #[ORM\Column(nullable: true)]
    private ?int $adulteMinWeight = null;

    #[ORM\Column(nullable: true)]
    private ?int $adulteMaxWeight = null;

    #[ORM\Column(nullable: true)]
    private ?int $seniorMinWeight = null;

    #[ORM\Column(nullable: true)]
    private ?int $seniorMaxWeight = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getModifyAt(): ?\DateTimeImmutable
    {
        return $this->modifyAt;
    }

    public function setModifyAt(?\DateTimeImmutable $modifyAt): self
    {
        $this->modifyAt = $modifyAt;

        return $this;
    }

    public function isValidate(): ?bool
    {
        return $this->validate;
    }

    public function setValidate(?bool $validate): self
    {
        $this->validate = $validate;

        return $this;
    }

    public function getJuniorMinWeight(): ?int { return $this->juniorMinWeight; }
    public function setJuniorMinWeight(?int $v): self { $this->juniorMinWeight = $v; return $this; }

    public function getJuniorMaxWeight(): ?int { return $this->juniorMaxWeight; }
    public function setJuniorMaxWeight(?int $v): self { $this->juniorMaxWeight = $v; return $this; }

    public function getAdulteMinWeight(): ?int { return $this->adulteMinWeight; }
    public function setAdulteMinWeight(?int $v): self { $this->adulteMinWeight = $v; return $this; }

    public function getAdulteMaxWeight(): ?int { return $this->adulteMaxWeight; }
    public function setAdulteMaxWeight(?int $v): self { $this->adulteMaxWeight = $v; return $this; }

    public function getSeniorMinWeight(): ?int { return $this->seniorMinWeight; }
    public function setSeniorMinWeight(?int $v): self { $this->seniorMinWeight = $v; return $this; }

    public function getSeniorMaxWeight(): ?int { return $this->seniorMaxWeight; }
    public function setSeniorMaxWeight(?int $v): self { $this->seniorMaxWeight = $v; return $this; }
}
