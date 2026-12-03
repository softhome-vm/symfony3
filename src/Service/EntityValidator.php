<?php

namespace App\Service;

use Symfony\Component\Validator\Validator\ValidatorInterface;

final class EntityValidator
{
    public function __construct(private readonly ValidatorInterface $validator)
    {
    }

    /** @return string[] */
    public function errors(object $entity): array
    {
        $errors = [];
        foreach ($this->validator->validate($entity) as $violation) {
            $errors[] = (string) $violation->getMessage();
        }

        return array_values(array_unique($errors));
    }
}
