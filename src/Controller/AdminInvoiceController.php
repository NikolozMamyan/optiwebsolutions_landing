<?php

namespace App\Controller;

use App\Entity\Invoice;
use App\Repository\ClientRepository;
use App\Repository\InvoiceRepository;
use App\Service\CsvExport;
use App\Service\DocumentMailer;
use App\Service\InvoicePdf;
use App\Service\InvoiceService;
use App\Service\QuoteBilling;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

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
            'filters' => ['q' => $search, 'type' => $type, 'status' => $status], 'tabs' => $invoices->tabCounts(),
        ]);
    }

    #[Route('/export.csv', name: 'export', methods: ['GET'])]
    public function export(Request $request, InvoiceRepository $invoices, CsvExport $csv): Response
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $rows = array_map(static fn (Invoice $invoice): array => [
            $invoice->getNumber(), $invoice->isQuote() ? 'Devis' : 'Facture', $invoice->getClientName(), $invoice->getCreatedAt()->setTimezone($zone)->format('d/m/Y'), $invoice->getDueDate()?->format('d/m/Y'),
            $invoice->getTotal() === null ? null : (float) $invoice->getTotal(), $invoice->getState()['label'], $invoice->getPaidAt()?->format('d/m/Y'), $invoice->getSource()?->getNumber(),
        ], $invoices->export(mb_substr(trim($request->query->getString('q')), 0, 200), $request->query->getString('type'), $request->query->getString('status')));

        return $csv->response('factures-et-devis-'.date('Y-m-d').'.csv', ['Numéro', 'Type', 'Client', 'Émis le', 'Échéance ou validité', 'Montant (€)', 'Statut', 'Payée le', 'Devis d’origine'], $rows);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Invoice $invoice, QuoteBilling $billing, DocumentMailer $mailer, EntityManagerInterface $manager): Response
    {
        if (!$invoice->getShareToken()) {
            $invoice->ensureShareToken();
            $manager->flush();
        }

        return $this->render('admin/invoices/show.html.twig', [
            'invoice' => $invoice, 'progress' => $invoice->isQuote() ? $billing->progress($invoice) : null, 'origin' => $invoice->getSource() ? $billing->progress($invoice->getSource()) : null,
            'link' => $mailer->link($invoice), 'mailReady' => $mailer->isReady(),
            'drafts' => $invoice->isComplete() ? ['send' => $mailer->draft($invoice), 'reminder' => $mailer->draft($invoice, true)] : null, 'depositToken' => bin2hex(random_bytes(16)),
        ]);
    }

    #[Route('/nouvelle', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, InvoiceService $service, ClientRepository $clients, InvoiceRepository $invoices, #[MapEntity(id: 'id')] ?Invoice $invoice = null): Response
    {
        if ($request->attributes->has('id') && !$invoice) throw $this->createNotFoundException();
        $model = !$invoice && $request->query->getInt('copie') ? $invoices->find($request->query->getInt('copie')) : null;
        $data = match (true) {
            $invoice !== null => $service->formData($invoice),
            $model !== null => $service->copy($model, $request->query->getString('type') === 'quote' ? 'quote' : 'invoice'),
            default => ['clientId' => (string) ($request->query->getInt('client') ?: '')] + $service->defaults($request->query->getString('type')),
        };
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invoice_'.($invoice?->getId() ?? 'new'), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            $result = $service->save($request->request->all(), $invoice);
            $data = $result['data'];
            $errors = $result['errors'];
            if (!$errors) {
                $saved = $result['invoice'];
                $this->addFlash('success', ($saved->getType() === 'quote' ? 'Devis' : 'Facture').' '.$saved->getNumber().' enregistré'.($saved->getType() === 'quote' ? '' : 'e').'.');

                return $this->redirectToRoute($request->request->getString('action') === 'pdf' ? 'admin_invoice_pdf' : 'admin_invoice_show', ['id' => $saved->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/invoices/edit.html.twig', [
            'invoice' => $invoice, 'data' => $data, 'errors' => $errors, 'clients' => $clients->search(),
            'model' => $model, 'catalog' => $service->catalog(), 'recurrences' => Invoice::RECURRENCES,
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
        $this->addFlash('success', $invoice->isPaid() ? $invoice->getNumber().' est encaissée.' : 'Statut de '.$invoice->getNumber().' mis à jour.');

        return $request->request->getString('back') === 'document' ? $this->document($invoice) : $this->redirectToRoute('admin_invoice_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/statut', name: 'status', methods: ['POST'])]
    public function status(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, EntityManagerInterface $manager): Response
    {
        $this->check($request, 'invoice_status_'.$invoice->getId());
        $status = $request->request->getString('status');
        if (!$invoice->isQuote() || !isset(Invoice::QUOTE_STATUSES[$status])) throw $this->createNotFoundException();
        $invoice->setQuoteStatus($status);
        $manager->flush();
        $this->addFlash('success', 'Devis '.$invoice->getNumber().' : '.mb_strtolower(Invoice::QUOTE_STATUSES[$status]).'.');

        return $this->document($invoice);
    }

    /** Devis vers facture : totalité, acompte ou solde. */
    #[Route('/{id<\d+>}/facturer', name: 'bill', methods: ['POST'])]
    public function bill(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, QuoteBilling $billing): Response
    {
        $this->check($request, 'invoice_bill_'.$invoice->getId());
        try {
            $created = $request->request->getString('mode') === 'deposit'
                ? $billing->deposit($invoice, $request->request->getString('amount'), $request->request->getString('creationToken'))
                : $billing->balance($invoice);
        } catch (\DomainException $error) {
            $this->addFlash('error', $error->getMessage());

            return $this->document($invoice);
        }
        $this->addFlash('success', 'Facture '.$created->getNumber().' créée depuis le devis '.$invoice->getNumber().'.');

        return $this->redirectToRoute('admin_invoice_show', ['id' => $created->getId(), 'nouvelle' => 1], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/suivante', name: 'next', methods: ['POST'])]
    public function next(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, QuoteBilling $billing): Response
    {
        $this->check($request, 'invoice_next_'.$invoice->getId());
        try {
            $created = $billing->next($invoice);
        } catch (\DomainException $error) {
            $this->addFlash('error', $error->getMessage());

            return $this->document($invoice);
        }
        $this->addFlash('success', 'Facture '.$created->getNumber().' émise pour la période suivante.');

        return $this->redirectToRoute('admin_invoice_show', ['id' => $created->getId(), 'nouvelle' => 1], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/envoyer', name: 'send', methods: ['POST'])]
    public function send(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, DocumentMailer $mailer, ValidatorInterface $validator, EntityManagerInterface $manager): Response
    {
        $this->check($request, 'invoice_send_'.$invoice->getId());
        if (!$invoice->isComplete()) return $this->redirectToRoute('admin_invoice_edit', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
        $input = $request->request;
        [$to, $subject, $message] = [trim($input->getString('to')), trim($input->getString('subject')), trim($input->getString('message'))];
        $reminder = $input->getString('kind') === 'reminder';
        $error = match (true) {
            $to === '' || count($validator->validate($to, [new Assert\Email(), new Assert\Length(max: 180)])) > 0 => 'Indiquez une adresse e-mail valide.',
            $subject === '' || mb_strlen($subject) > 200 || preg_match('/[\r\n]/', $subject) => 'Indiquez un objet de 200 caractères maximum.',
            $message === '' || mb_strlen($message) > 5000 => 'Écrivez un message de 5 000 caractères maximum.',
            default => $mailer->send($invoice, $to, $subject, $message, $input->getBoolean('copy')),
        };
        if ($error) {
            $this->addFlash('error', $error);
        } else {
            $reminder ? $invoice->markReminded() : $invoice->markSent();
            $manager->flush();
            $this->addFlash('success', ($reminder ? 'Relance envoyée à ' : 'Document envoyé à ').$to.'.');
        }

        return $this->document($invoice);
    }

    /** Suivi fait à la main, pour un document transmis ou relancé autrement que depuis le backoffice. */
    #[Route('/{id<\d+>}/suivi', name: 'track', methods: ['POST'])]
    public function track(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, EntityManagerInterface $manager): Response
    {
        $this->check($request, 'invoice_track_'.$invoice->getId());
        switch ($request->request->getString('event')) {
            case 'sent': $invoice->markSent(); $message = 'Envoi noté.'; break;
            case 'reminded': $invoice->markReminded(); $message = 'Relance notée.'; break;
            case 'note': $invoice->setNote(mb_substr($request->request->getString('note'), 0, 5000)); $message = 'Note enregistrée.'; break;
            default: throw $this->createNotFoundException();
        }
        $manager->flush();
        $this->addFlash('success', $message);

        return $this->document($invoice);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, #[MapEntity(id: 'id')] Invoice $invoice, QuoteBilling $billing): Response
    {
        $this->check($request, 'invoice_delete_'.$invoice->getId());
        $label = ($invoice->isQuote() ? 'Devis ' : 'Facture ').$invoice->getNumber();
        try {
            $billing->remove($invoice, $request->request->getBoolean('withQuote'));
        } catch (\DomainException $error) {
            $this->addFlash('error', $error->getMessage());

            return $this->document($invoice);
        }
        $this->addFlash('success', $label.' supprimé'.($invoice->isQuote() ? '' : 'e').'.');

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

    private function check(Request $request, string $token): void
    {
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
    }

    private function document(Invoice $invoice): Response
    {
        return $this->redirectToRoute('admin_invoice_show', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
    }
}
