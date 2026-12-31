<?php

namespace App\Controller;

use App\Repository\ClientRepository;
use App\Repository\InvoiceRepository;
use App\Repository\ProjectRepository;
use App\Repository\ProspectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Résultats de la palette de recherche (Ctrl + K). */
final class AdminSearchController extends AbstractController
{
    #[Route('/admin/recherche', name: 'admin_search', methods: ['GET'])]
    public function search(Request $request, InvoiceRepository $invoices, ClientRepository $clients, ProspectRepository $prospects, ProjectRepository $projects): JsonResponse
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        if (mb_strlen($search) < 2) return $this->json([]);
        $results = [];
        foreach (array_slice($clients->search($search), 0, 5) as $client) {
            $results[] = ['group' => 'Clients', 'icon' => 'users', 'title' => $client->getCompany(), 'detail' => $client->getContactName() ?? $client->getEmail() ?? '', 'url' => $this->generateUrl('admin_client_show', ['id' => $client->getId()])];
        }
        foreach (array_slice($invoices->search($search, '', '', 1)['invoices'], 0, 6) as $invoice) {
            $results[] = ['group' => 'Factures et devis', 'icon' => $invoice->isQuote() ? 'file' : 'receipt', 'title' => $invoice->getNumber().' '.($invoice->getClientName() ?? ''), 'detail' => ($invoice->getTotal() === null ? '' : number_format((float) $invoice->getTotal(), 2, ',', ' ').' €, ').mb_strtolower($invoice->getState()['label']), 'url' => $this->generateUrl('admin_invoice_show', ['id' => $invoice->getId()])];
        }
        foreach (array_slice($prospects->suggest($search), 0, 5) as $prospect) {
            $results[] = ['group' => 'Prospects', 'icon' => 'messages', 'title' => $prospect->getName(), 'detail' => $prospect->getEmail(), 'url' => $this->generateUrl('admin_prospects', ['fiche' => $prospect->getId()])];
        }
        foreach (array_slice($projects->search($search), 0, 4) as $project) {
            $results[] = ['group' => 'Projets', 'icon' => 'code', 'title' => $project->getName(), 'detail' => $project->getClientName() ?? '', 'url' => $this->generateUrl('admin_project_edit', ['id' => $project->getId()])];
        }

        return $this->json($results);
    }
}
