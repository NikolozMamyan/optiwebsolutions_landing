<?php

namespace App\Service;

use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Repository\InvoiceRepository;
use App\Repository\ProspectRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Ce qui attend une action, du plus urgent au moins urgent. */
final class TodoList
{
    private const QUOTE_SILENCE = 7;
    private const REMINDER_PAUSE = 7;

    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly ProspectRepository $prospects,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /** @return array<array{group: string, icon: string, tone: string, title: string, detail: string, amount: ?float, href: string, label: string, post: ?array{url: string, token: string}}> */
    public function items(): array
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $today = new \DateTimeImmutable('today', $zone);
        $items = [];
        $add = function (string $group, string $icon, string $tone, string $title, string $detail, ?float $amount, string $href, string $label, ?array $post = null) use (&$items): void {
            $items[] = compact('group', 'icon', 'tone', 'title', 'detail', 'amount', 'href', 'label', 'post');
        };
        $days = static fn (int $count): string => $count.' jour'.($count > 1 ? 's' : '');
        $page = fn (Invoice $invoice, string $anchor = ''): string => $this->urls->generate('admin_invoice_show', ['id' => $invoice->getId()]).$anchor;

        foreach ($this->invoices->actionable($today) as $invoice) {
            $name = $invoice->getClientName() ?? 'Client à renseigner';
            $amount = (float) $invoice->getTotal();
            if ($invoice->isQuote()) {
                if ($invoice->getQuoteStatus() === 'accepted') {
                    $add('quote', 'file', 'good', 'Facturer le devis de '.$name, $invoice->getNumber().' accepté'.($invoice->getAnsweredAt() ? ' le '.$invoice->getAnsweredAt()->setTimezone($zone)->format('d/m') : ''), $amount, $page($invoice, '#facturer'), 'Facturer');
                } elseif ($invoice->getQuoteStatus() === 'draft') {
                    $add('quote', 'send', 'neutral', 'Envoyer le devis de '.$name, $invoice->getNumber().' est prêt', $amount, $page($invoice, '#envoyer'), 'Envoyer');
                } elseif ($invoice->getSentAt() && ($age = (int) $invoice->getSentAt()->diff(new \DateTimeImmutable())->format('%a')) >= self::QUOTE_SILENCE && $this->mayRemind($invoice)) {
                    $add('quote', 'clock', 'warn', 'Relancer '.$name.' sur son devis', $invoice->getNumber().' sans réponse depuis '.$days($age).($invoice->getViewedAt() ? ', déjà consulté' : ''), $amount, $page($invoice, '#relancer'), 'Relancer');
                }
                continue;
            }
            if ($invoice->getNextIssueOn() && $invoice->getNextIssueOn() <= $today) {
                $add('recurring', 'repeat', 'warn', 'Émettre la facture de '.$name, 'Série « '.mb_strtolower(Invoice::RECURRENCES[$invoice->getRecurrence()]['label']).' », prévue le '.$invoice->getNextIssueOn()->format('d/m'), $amount, $page($invoice), 'Émettre', ['url' => $this->urls->generate('admin_invoice_next', ['id' => $invoice->getId()]), 'token' => 'invoice_next_'.$invoice->getId()]);
            }
            if ($invoice->isLate() && $this->mayRemind($invoice)) {
                $late = (int) $invoice->getDueDate()->diff($today)->format('%a');
                $add('late', 'bell', 'alert', 'Relancer '.$name, $invoice->getNumber().' en retard de '.$days($late).($invoice->getReminders() ? ', '.$invoice->getReminders().' relance'.($invoice->getReminders() > 1 ? 's' : '').' déjà faite'.($invoice->getReminders() > 1 ? 's' : '') : ''), $amount, $page($invoice, '#relancer'), 'Relancer');
            }
        }
        foreach ($this->prospects->actionable($today) as $prospect) {
            $href = $this->urls->generate('admin_prospects', ['fiche' => $prospect->getId()]);
            if ($prospect->getFollowUpOn() && $prospect->getFollowUpOn() <= $today) {
                $add('prospect', 'calendar', 'warn', 'Recontacter '.$prospect->getName(), 'Rappel prévu le '.$prospect->getFollowUpOn()->format('d/m').($prospect->getNote() ? ' : '.mb_strimwidth($prospect->getNote(), 0, 70, '…') : ''), null, $href, 'Ouvrir');
            } else {
                $age = (int) $prospect->getCreatedAt()->setTimezone($zone)->setTime(0, 0)->diff($today)->format('%a');
                $add('prospect', 'messages', 'neutral', 'Répondre à '.$prospect->getName(), $age ? 'Demande reçue il y a '.$days($age) : 'Demande reçue aujourd’hui', null, $href, 'Ouvrir');
            }
        }
        $order = array_flip(['late', 'recurring', 'prospect', 'quote']);
        usort($items, static fn (array $a, array $b): int => [$order[$a['group']], -($a['amount'] ?? 0)] <=> [$order[$b['group']], -($b['amount'] ?? 0)]);

        return $items;
    }

    private function mayRemind(Invoice $invoice): bool
    {
        return !$invoice->getRemindedAt() || (int) $invoice->getRemindedAt()->diff(new \DateTimeImmutable())->format('%a') >= self::REMINDER_PAUSE;
    }
}
