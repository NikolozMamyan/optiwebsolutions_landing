<?php

namespace App\Controller;

use App\Entity\Prospect;
use App\Repository\ProspectRepository;
use App\Service\CsvExport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/admin/prospects', name: 'admin_prospect')]
final class AdminProspectController extends AbstractController
{
    #[Route('', name: 's', methods: ['GET'])]
    public function index(Request $request, ProspectRepository $prospects): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 200);

        return $this->render('admin/prospects.html.twig', ['board' => $prospects->board($search), 'spam' => $prospects->spam(), 'counts' => $prospects->statusCounts(), 'statuses' => Prospect::STATUSES, 'origins' => Prospect::ORIGINS, 'q' => $search, 'opened' => $request->query->getInt('fiche')]);
    }

    #[Route('/export.csv', name: '_export', methods: ['GET'])]
    public function export(ProspectRepository $prospects, CsvExport $csv): Response
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $rows = array_map(static fn (Prospect $prospect): array => [
            $prospect->getCreatedAt()->setTimezone($zone)->format('d/m/Y H:i'), $prospect->getFirstName(), $prospect->getLastName(), $prospect->getEmail(), $prospect->getPhone(), Prospect::STATUSES[$prospect->getStatus()],
            $prospect->getOriginLabel(), $prospect->getClient()?->getCompany(), $prospect->getFollowUpOn()?->format('d/m/Y'), $prospect->getMessage(), $prospect->getNote(),
        ], $prospects->findBy(['status' => array_keys(Prospect::STATUSES)], ['createdAt' => 'DESC']));

        return $csv->response('prospects-'.date('Y-m-d').'.csv', ['Reçu le', 'Prénom', 'Nom', 'E-mail', 'Téléphone', 'Étape', 'Origine', 'Client', 'Rappel', 'Message', 'Note'], $rows);
    }

    /** Contact noté à la main : appel, recommandation, rencontre… */
    #[Route('/nouveau', name: '_new', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $manager, ValidatorInterface $validator): Response
    {
        $this->check($request, 'prospect_new');
        $input = $request->request;
        $prospect = new Prospect($input->getString('firstName'), $input->getString('lastName'), $input->getString('email'), $input->getString('phone'), $input->getString('message'));
        $prospect->setOrigin($input->getString('origin'));
        if (count($validator->validate($prospect))) {
            $this->addFlash('error', 'Le prospect n’a pas été ajouté : prénom, nom et adresse e-mail valide sont obligatoires.');

            return $this->redirectToRoute('admin_prospects', status: Response::HTTP_SEE_OTHER);
        }
        $manager->persist($prospect);
        $manager->flush();
        $this->addFlash('success', $prospect->getName().' est dans vos prospects.');

        return $this->redirectToRoute('admin_prospects', ['fiche' => $prospect->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}', name: '_update', methods: ['POST'])]
    public function update(Request $request, #[MapEntity(id: 'id')] Prospect $prospect, EntityManagerInterface $manager): Response
    {
        $this->check($request, 'prospect_'.$prospect->getId());
        $input = $request->request;
        if ($input->has('note')) $prospect->setNote(mb_substr($input->getString('note'), 0, 5000));
        if ($input->has('followUpOn')) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $input->getString('followUpOn'));
            $prospect->setFollowUpOn($date ?: null);
        }
        if ($input->has('status')) {
            if (!isset(Prospect::STATUSES[$input->getString('status')])) throw $this->createNotFoundException();
            $prospect->setStatus($input->getString('status'));
        }
        $manager->flush();
        $this->addFlash('success', $prospect->getName().' : '.mb_strtolower(Prospect::STATUSES[$prospect->getStatus()]).'.');

        return $this->redirectToRoute('admin_prospects', status: Response::HTTP_SEE_OTHER);
    }

    /** Bloque un expéditeur, ou le débloque : ses autres demandes suivent. */
    #[Route('/{id<\d+>}/spam', name: '_spam', methods: ['POST'])]
    public function spam(Request $request, #[MapEntity(id: 'id')] Prospect $prospect, ProspectRepository $prospects, EntityManagerInterface $manager): Response
    {
        $this->check($request, 'prospect_spam_'.$prospect->getId());
        $block = !$prospect->isSpam();
        // Seules les demandes jamais traitées suivent : une fiche déjà avancée n'est pas retirée du tableau.
        $others = array_filter($block ? $prospects->findBy(['status' => 'new']) : $prospects->spam(), static fn (Prospect $other): bool => $other !== $prospect && $other->sameSender($prospect));
        foreach ([$prospect, ...$others] as $item) $item->setStatus($block ? Prospect::SPAM : 'new');
        $manager->flush();
        $this->addFlash('success', $block ? $prospect->getName().' est bloqué : ses prochains envois seront refusés.' : $prospect->getName().' est débloqué et revient dans « À traiter ».');

        return $this->redirectToRoute('admin_prospects', status: Response::HTTP_SEE_OTHER);
    }

    private function check(Request $request, string $token): void
    {
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
    }
}
