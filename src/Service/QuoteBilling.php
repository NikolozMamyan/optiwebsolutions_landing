<?php

namespace App\Service;

use App\Entity\Invoice;
use App\Repository\InvoiceRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Transforme un devis en factures (totalité, acomptes, solde), émet les factures récurrentes et supprime les documents. */
final class QuoteBilling
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceService $service,
    ) {
    }

    /** @return array{invoices: Invoice[], total: float, billed: float, remaining: float, share: float, closed: bool} */
    public function progress(Invoice $quote): array
    {
        $invoices = $this->invoices->billedFrom($quote);
        $total = (float) $quote->getTotal();
        $billed = array_sum(array_map(fn (Invoice $invoice): float => (float) $invoice->getTotal(), $invoices));

        return [
            'invoices' => $invoices, 'total' => $total, 'billed' => $billed, 'remaining' => max(0.0, round($total - $billed, 2)),
            'share' => $total > 0 ? min(100.0, $billed / $total * 100) : 0.0,
            'closed' => (bool) array_filter($invoices, fn (Invoice $invoice): bool => $invoice->getStage() === 'balance'),
        ];
    }

    /** Facture d'acompte ; le montant est exprimé en euros et reste inférieur au montant restant à facturer. */
    public function deposit(Invoice $quote, string $amount, string $token): Invoice
    {
        $amount = str_replace([',', ' ', "\u{a0}", "\u{202f}"], ['.', '', '', ''], trim($amount));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $amount) || (float) $amount <= 0) throw new \DomainException('Indiquez un montant d’acompte valide.');
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new \DomainException('Rechargez la page avant de créer l’acompte.');

        return $this->bill($quote, function (array $progress) use ($quote, $amount, $token): array {
            if ((float) $amount >= $progress['remaining']) throw new \DomainException('L’acompte doit rester inférieur au montant restant à facturer. Pour tout facturer, choisissez le solde.');
            $share = round((float) $amount / $progress['total'] * 100, 1);
            $titles = array_filter(array_map(fn (array $item): string => trim(strtok($item['description'], "\r\n") ?: ''), $quote->getItems()));
            $data = $this->data($quote, $token, 'Facture d’acompte');
            $data['items'] = [['description' => mb_substr('Acompte de '.str_replace('.', ',', (string) $share).' % sur le devis '.$quote->getNumber()."\n".implode("\n", $titles), 0, 1000), 'quantity' => '1', 'price' => $amount, 'discount' => '0', 'showDetails' => true]];

            return [$data, 'deposit', []];
        }, $token);
    }

    /** Facture de la totalité du devis ou, si des acomptes existent, du solde. */
    public function balance(Invoice $quote): Invoice
    {
        // Un seul solde par devis : le jeton est déduit du devis, un double clic renvoie la même facture.
        $token = md5('balance-'.$quote->getId().'-'.$quote->getNumber());

        return $this->bill($quote, function (array $progress) use ($quote, $token): array {
            $deductions = array_map(fn (Invoice $deposit): array => ['number' => $deposit->getNumber(), 'date' => $deposit->getCreatedAt()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d'), 'total' => $deposit->getTotal()], $progress['invoices']);

            return [$this->data($quote, $token, $deductions ? 'Facture de solde' : 'Document de facturation'), 'balance', $deductions];
        }, $token);
    }

    /** Émet la prochaine facture d'une série et lui transmet la récurrence. */
    public function next(Invoice $invoice): Invoice
    {
        $recurrence = $invoice->getRecurrence();
        if (!$recurrence || !$invoice->isComplete()) throw new \DomainException('Cette facture n’est pas récurrente.');
        $months = Invoice::RECURRENCES[$recurrence]['months'];
        $data = $this->service->copy($invoice, 'invoice');
        $data['creationToken'] = md5('next-'.$invoice->getId().'-'.$invoice->getNumber());
        $data['dateStart'] = Invoice::addMonths($invoice->getDateStart(), $months)->format('Y-m-d');
        $data['dateEnd'] = Invoice::addMonths($invoice->getDateEnd(), $months)->format('Y-m-d');
        $data['recurrence'] = $recurrence;

        $following = Invoice::addMonths($invoice->getNextIssueOn() ?? new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')), $months);

        return $this->manager->wrapInTransaction(function () use ($invoice, $data, $following): Invoice {
            $created = $this->service->issue($data, $this->service->totals($data['items'])['total'], $invoice->getClient());
            $created->scheduleNext($following);
            $invoice->setRecurrence(null);

            return $created;
        });
    }

    /** Supprime un document et, sur demande, le devis dont la facture provenait. Le numéro n'est jamais réattribué. */
    public function remove(Invoice $invoice, bool $withQuote = false): void
    {
        $this->manager->wrapInTransaction(function () use ($invoice, $withQuote): void {
            $quote = $invoice->getSource();
            $this->manager->getConnection()->fetchOne('SELECT id FROM invoice WHERE id = ? FOR UPDATE', [($quote ?? $invoice)->getId()]);
            $bills = $this->invoices->billedFrom($quote ?? $invoice);
            if (!$quote && $bills) throw new \DomainException('Ce devis fait partie de l’historique de '.$bills[0]->getNumber().' : supprimez d’abord cette facture.');
            foreach ($bills as $bill) {
                if ($bill !== $invoice && in_array($invoice->getNumber(), array_column($bill->getDeductions(), 'number'), true)) throw new \DomainException('Cet acompte est déduit de '.$bill->getNumber().' : supprimez d’abord cette facture.');
            }
            $this->manager->remove($invoice);
            if ($quote && $withQuote && count($bills) === 1) {
                $this->manager->flush();
                $this->manager->remove($quote);
            }
        });
    }

    private function bill(Invoice $quote, \Closure $prepare, string $token): Invoice
    {
        if (!$quote->isQuote() || !$quote->isComplete() || (float) $quote->getTotal() <= 0) throw new \DomainException('Complétez ce devis avant de le facturer.');
        $this->manager->beginTransaction();
        try {
            $this->manager->getConnection()->fetchOne('SELECT id FROM invoice WHERE id = ? FOR UPDATE', [$quote->getId()]);
            if (!$invoice = $this->invoices->findOneBy(['creationToken' => $token, 'source' => $quote])) {
                $progress = $this->progress($quote);
                if ($progress['closed'] || $progress['remaining'] <= 0) throw new \DomainException('Ce devis est déjà entièrement facturé.');
                [$data, $stage, $deductions] = $prepare($progress);
                $total = $this->service->totals($data['items'], $deductions)['total'];
                $invoice = $this->service->issue($data, $total, $quote->getClient(), fn (Invoice $created) => $created->billedFrom($quote, $stage, $deductions));
                if ($quote->getQuoteStatus() !== 'accepted') $quote->setQuoteStatus('accepted');
                $this->manager->flush();
            }
            $this->manager->commit();

            return $invoice;
        } catch (\Throwable $error) {
            $this->manager->rollback();
            throw $error;
        }
    }

    private function data(Invoice $quote, string $token, string $subtitle): array
    {
        $data = $this->service->copy($quote, 'invoice');
        $data['creationToken'] = $token;
        $data['dateStart'] = $quote->getDateStart()->format('Y-m-d');
        $data['dateEnd'] = $quote->getDateEnd()->format('Y-m-d');
        $data['texts']['subtitle'] = $subtitle;

        return $data;
    }
}
