<?php

namespace App\Controller;

use App\Entity\Invoice;
use App\Repository\ClientRepository;
use App\Repository\InvoiceRepository;
use App\Service\InvoicePdf;
use App\Service\InvoiceService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/factures', name: 'admin_invoice_')]
final class AdminInvoiceController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, InvoiceRepository $invoices): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 200);
        $type = $request->query->getString('type');
        $status = $request->query->getString('status');

        return $this->render('admin/invoices/index.html.twig', [
            ...$invoices->search($search, $type, $status, $request->query->getInt('page', 1)),
            'filters' => ['q' => $search, 'type' => $type, 'status' => $status],
        ]);
    }

    #[Route('/nouvelle', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, InvoiceService $service, ClientRepository $clients, #[MapEntity(id: 'id')] ?Invoice $invoice = null): Response
    {
        if ($request->attributes->has('id') && !$invoice) throw $this->createNotFoundException();
        $data = $invoice ? $service->formData($invoice) : ['clientId' => (string) ($request->query->getInt('client') ?: '')] + $service->defaults($request->query->getString('type'));
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invoice_'.($invoice?->getId() ?? 'new'), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            $result = $service->save($request->request->all(), $invoice);
            $data = $result['data'];
            $errors = $result['errors'];
            if (!$errors) {
                $saved = $result['invoice'];
                $this->addFlash('success', ($saved->getType() === 'quote' ? 'Devis' : 'Facture').' '.$saved->getNumber().' enregistré'.($saved->getType() === 'quote' ? '' : 'e').'.');

                return $this->redirectToRoute($request->request->getString('action') === 'pdf' ? 'admin_invoice_pdf' : 'admin_invoice_edit', ['id' => $saved->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/invoices/edit.html.twig', [
            'invoice' => $invoice, 'data' => $data, 'errors' => $errors, 'clients' => $clients->search(),
            'bankAccounts' => InvoiceService::BANK_ACCOUNTS, 'sections' => InvoiceService::SECTIONS, 'textLabels' => InvoiceService::TEXT_LABELS,
        ], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/paiement', name: 'payment', methods: ['POST'])]
    public function payment(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, EntityManagerInterface $manager): Response
    {
        if (!$this->isCsrfTokenValid('invoice_payment_'.$invoice->getId(), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        $status = $request->request->getString('status');
        if ($invoice->getType() !== 'invoice' || !in_array($status, ['paid', 'unpaid'], true)) throw $this->createNotFoundException();
        $invoice->setPaid($status === 'paid');
        $manager->flush();
        $this->addFlash('success', 'Statut de '.$invoice->getNumber().' mis à jour.');

        return $this->redirectToRoute('admin_invoice_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/apercu', name: 'preview', methods: ['GET'])]
    public function preview(#[MapEntity(id: 'id')] Invoice $invoice, InvoicePdf $pdf): Response
    {
        if (!$invoice->isComplete()) return $this->redirectToRoute('admin_invoice_edit', ['id' => $invoice->getId()]);

        return new Response($pdf->html($invoice));
    }

    #[Route('/{id<\d+>}/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, InvoicePdf $pdf): Response
    {
        if (!$invoice->isComplete()) return $this->redirectToRoute('admin_invoice_edit', ['id' => $invoice->getId()]);

        return new Response($pdf->generate($invoice), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($request->query->getBoolean('apercu') ? 'inline' : 'attachment', ($invoice->getType() === 'quote' ? 'devis_' : 'facture_').$invoice->getNumber().'.pdf'),
        ]);
    }
}
