<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Invoice;
use App\Repository\ClientRepository;
use App\Repository\InvoiceRepository;
use App\Repository\ProjectRepository;
use App\Repository\ProspectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/admin/clients', name: 'admin_client_')]
final class AdminClientController extends AbstractController
{
    private const LENGTHS = ['company' => 200, 'address' => 1000, 'vatNumber' => 40, 'firstName' => 100, 'lastName' => 100, 'email' => 180, 'phone' => 40, 'note' => 5000];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, ClientRepository $clients): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 200);

        return $this->render('admin/clients/index.html.twig', ['clients' => $clients->search($search), 'stats' => $clients->documentStats(), 'total' => $clients->count([]), 'q' => $search]);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Client $client, InvoiceRepository $invoices, ProspectRepository $prospects, ProjectRepository $projects): Response
    {
        $documents = $invoices->ofClient($client);
        $billed = array_filter($documents, static fn (Invoice $invoice): bool => !$invoice->isQuote());
        $sum = static fn (array $list): float => array_sum(array_map(static fn (Invoice $invoice): float => (float) $invoice->getTotal(), $list));
        $paid = array_filter($billed, static fn (Invoice $invoice): bool => $invoice->isPaid() === true);
        $delays = array_map(static fn (Invoice $invoice): int => max(0, (int) $invoice->getCreatedAt()->diff($invoice->getPaidAt())->format('%r%a')), array_filter($paid, static fn (Invoice $invoice): bool => $invoice->getPaidAt() !== null));

        return $this->render('admin/clients/show.html.twig', [
            'client' => $client, 'documents' => $documents, 'billed' => $sum($billed), 'paid' => $sum($paid),
            'late' => $sum(array_filter($billed, static fn (Invoice $invoice): bool => $invoice->isLate())),
            'delay' => $delays ? (int) round(array_sum($delays) / count($delays)) : null,
            'prospects' => $prospects->findBy(['client' => $client], ['createdAt' => 'DESC']), 'projects' => $projects->findBy(['clientName' => $client->getCompany()], ['updatedAt' => 'DESC']),
        ]);
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, EntityManagerInterface $manager, ProspectRepository $prospects, ValidatorInterface $validator, #[MapEntity(id: 'id')] ?Client $client = null): Response
    {
        if ($request->attributes->has('id') && !$client) throw $this->createNotFoundException();
        $data = $client?->toFormData() ?? array_fill_keys(array_keys(self::LENGTHS), '');
        // Une demande gagnée devient un client : ses coordonnées sont reprises et la fiche reste liée.
        $prospect = !$client && $request->query->getInt('prospect') ? $prospects->find($request->query->getInt('prospect')) : null;
        if ($prospect) $data = [...$data, 'firstName' => $prospect->getFirstName(), 'lastName' => $prospect->getLastName(), 'email' => $prospect->getEmail(), 'phone' => $prospect->getPhone() ?? '', 'note' => $prospect->getNote() ?? ''];
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('client_'.($client?->getId() ?? 'new'), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            foreach (self::LENGTHS as $field => $max) {
                $data[$field] = trim($request->request->getString($field));
                if (mb_strlen($data[$field]) > $max) $errors[] = 'Le champ « '.$field.' » ne doit pas dépasser '.$max.' caractères.';
            }
            $data['vatNumber'] = strtoupper(str_replace(' ', '', $data['vatNumber']));
            if ($data['company'] === '') $errors[] = 'Le nom de la société est obligatoire.';
            if ($data['address'] === '') $errors[] = 'L’adresse est obligatoire.';
            if ($data['vatNumber'] !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9]{2,13}$/D', $data['vatNumber'])) $errors[] = 'Le numéro de TVA doit commencer par le code pays (ex. FR12345678901).';
            if ($data['email'] !== '' && count($validator->validate($data['email'], new Assert\Email()))) $errors[] = 'L’adresse e-mail du client est invalide.';
            if (!$errors) {
                $client ? $client->update($data) : $manager->persist($client = new Client($data));
                $prospect?->setClient($client);
                $manager->flush();
                $this->addFlash('success', 'Client « '.$client->getCompany().' » enregistré.');

                return $prospect
                    ? $this->redirectToRoute('admin_invoice_new', ['type' => 'quote', 'client' => $client->getId()], Response::HTTP_SEE_OTHER)
                    : $this->redirectToRoute('admin_client_index', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/clients/edit.html.twig', ['client' => $client, 'prospect' => $prospect, 'data' => $data, 'errors' => $errors], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, #[MapEntity(id: 'id')] Client $client, EntityManagerInterface $manager): Response
    {
        if (!$this->isCsrfTokenValid('client_delete_'.$client->getId(), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        $manager->remove($client);
        $manager->flush();
        $this->addFlash('success', 'Client « '.$client->getCompany().' » supprimé. Ses factures et devis sont conservés.');

        return $this->redirectToRoute('admin_client_index', status: Response::HTTP_SEE_OTHER);
    }
}
