<?php

namespace App\Controller;

use App\Entity\Invoice;
use App\Repository\InvoiceRepository;
use App\Repository\ProjectVisitRepository;
use App\Service\DocumentMailer;
use App\Service\InvoicePdf;
use App\Service\InvoiceService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/** Page privée d'un devis ou d'une facture, ouverte par le client avec le lien reçu. */
#[Route('/document/{token}', name: 'document_', requirements: ['token' => '[a-f0-9]{32}'])]
final class DocumentController extends AbstractController
{
    public function __construct(private readonly InvoiceRepository $invoices, private readonly EntityManagerInterface $manager)
    {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(Request $request, string $token): Response
    {
        $invoice = $this->document($token);
        $agent = (string) $request->headers->get('User-Agent');
        if (!$invoice->getViewedAt() && !$this->isGranted('ROLE_ADMIN') && $agent !== '' && !preg_match(ProjectVisitRepository::BOTS, $agent)) {
            $invoice->markViewed();
            $this->manager->flush();
        }

        return $this->render('document/show.html.twig', ['invoice' => $invoice, 'open' => $this->isOpen($invoice), 'error' => null, 'data' => ['name' => '', 'message' => '']]);
    }

    #[Route('/apercu', name: 'preview', methods: ['GET'])]
    public function preview(string $token, InvoicePdf $pdf): Response
    {
        return new Response($pdf->html($this->document($token)));
    }

    #[Route('/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(string $token, InvoicePdf $pdf): Response
    {
        $invoice = $this->document($token);

        return new Response($pdf->generate($invoice), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', ($invoice->isQuote() ? 'devis_' : 'facture_').$invoice->getNumber().'.pdf'),
        ]);
    }

    #[Route('/reponse', name: 'answer', methods: ['POST'])]
    public function answer(Request $request, string $token, DocumentMailer $mailer, RateLimiterFactory $documentAnswerLimiter): Response
    {
        $invoice = $this->document($token);
        if (!$this->isCsrfTokenValid('document_'.$token, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        $back = $this->redirectToRoute('document_show', ['token' => $token], Response::HTTP_SEE_OTHER);
        if (!$this->isOpen($invoice)) return $back;
        $answer = $request->request->getString('answer');
        $data = ['name' => trim($request->request->getString('name')), 'message' => trim($request->request->getString('message'))];
        $error = match (true) {
            !in_array($answer, ['accepted', 'refused'], true) => 'Choisissez d’accepter ou de refuser le devis.',
            mb_strlen($data['name']) < 2 || mb_strlen($data['name']) > 200 => 'Indiquez votre nom et votre prénom.',
            mb_strlen($data['message']) > 2000 => 'Votre message ne doit pas dépasser 2 000 caractères.',
            $answer === 'accepted' && !$request->request->getBoolean('agree') => 'Cochez la case pour confirmer votre accord.',
            !$documentAnswerLimiter->create(hash('sha256', $request->getClientIp() ?? 'unknown'))->consume()->isAccepted() => 'Trop de tentatives. Réessayez dans quelques minutes.',
            default => null,
        };
        if ($error) return $this->render('document/show.html.twig', ['invoice' => $invoice, 'open' => true, 'error' => $error, 'data' => $data], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        $invoice->setQuoteStatus($answer, $data['name'], $data['message']);
        $this->manager->flush();
        $mailer->alertAnswer($invoice);

        return $back;
    }

    private function document(string $token): Invoice
    {
        $invoice = $this->invoices->findOneBy(['shareToken' => $token]);
        if (!$invoice || !$invoice->isComplete() || !isset(InvoiceService::BANK_ACCOUNTS[$invoice->getBankAccount()])) throw $this->createNotFoundException();

        return $invoice;
    }

    /** Un devis reçoit une seule réponse en ligne, tant qu'il est valable. */
    private function isOpen(Invoice $invoice): bool
    {
        return $invoice->isQuote() && in_array($invoice->getQuoteStatus(), [null, 'draft', 'sent'], true) && !$invoice->isPastDue();
    }
}
