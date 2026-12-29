<?php

namespace App\Service;

use App\Entity\Parameter;
use Doctrine\ORM\EntityManagerInterface;

/** Réglages enregistrés en base : jeton Weezevent et catégorie par défaut. */
final readonly class ParameterService
{
    public const string DEFAULT_CATEGORY = 'DefaultCategory';
    public const string API_TOKEN = 'apiToken';

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed>|null */
    public function get(string $name): ?array
    {
        return $this->find($name)?->getValue();
    }

    /** @param array<string, mixed>|string $value */
    public function set(string $name, array|string $value): void
    {
        $value = \is_array($value) ? $value : ['value' => $value];
        $parameter = $this->find($name);
        if (null === $parameter) {
            $this->em->persist(new Parameter($name, $value));
        } else {
            $parameter->setValue($value);
        }
        $this->em->flush();
    }

    public function getToken(): string
    {
        $value = $this->get(self::API_TOKEN)['value'] ?? '';

        return \is_string($value) ? $value : '';
    }

    private function find(string $name): ?Parameter
    {
        $parameter = $this->em->getRepository(Parameter::class)->findOneBy(['name' => $name]);
        if (null !== $parameter) {
            // Une autre requête a pu changer la valeur (renouvellement du jeton).
            $this->em->refresh($parameter);
        }

        return $parameter;
    }
}
