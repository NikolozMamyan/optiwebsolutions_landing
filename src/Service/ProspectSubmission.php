<?php

namespace App\Service;

use App\Entity\Prospect;
use App\Repository\ProspectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProspectSubmission
{
    public function __construct(private EntityManagerInterface $manager, private ValidatorInterface $validator, private ProspectAlert $alert, private ProspectRepository $prospects) {}

    public function submit(array $data): array
    {
        $values = [];
        $errors = [];
        foreach (['firstName', 'lastName', 'email', 'phone', 'message'] as $field) {
            $value = $data[$field] ?? '';
            if (!is_string($value)) $errors[$field] = 'Valeur invalide.';
            $values[$field] = is_string($value) ? $value : '';
        }
        if ($errors) return $errors;

        $prospect = new Prospect(...$values);
        // Les pages d'offre signent leurs demandes, pour savoir laquelle en apporte.
        if (($data['offer'] ?? null) === 'excel') $prospect->setOrigin('offer_excel');
        foreach ($this->validator->validate($prospect) as $violation) {
            $errors[$violation->getPropertyPath()] = $violation->getMessage();
        }
        if ($errors) return $errors;

        // Le visiteur voit le message d'erreur habituel : rien ne lui indique qu'il est bloqué.
        if ($this->prospects->isBlocked($prospect)) return ['form' => 'refused'];

        $this->manager->persist($prospect);
        $this->manager->flush();
        $this->alert->send($prospect);

        return [];
    }
}
