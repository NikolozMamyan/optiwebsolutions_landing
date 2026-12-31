<?php

namespace App\Service;

use App\Entity\Invoice;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Envoi des devis, factures et relances aux clients, PDF joint, et alerte lorsqu'un client répond en ligne. */
final class DocumentMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly InvoicePdf $pdf,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(CONTACT_EMAIL)%')] private readonly string $sender,
        #[Autowire('%env(SITE_NAME)%')] private readonly string $siteName,
        #[Autowire('%env(MAILER_DSN)%')] #[\SensitiveParameter] private readonly string $dsn,
    ) {
    }

    /** Le transport « null » accepte tout sans rien envoyer : mieux vaut le dire que d'annoncer un envoi. */
    public function isReady(): bool
    {
        return !str_starts_with($this->dsn, 'null:');
    }

    /** Message proposé, entièrement modifiable avant l'envoi. @return array{to: string, subject: string, message: string} */
    public function draft(Invoice $invoice, bool $reminder = false): array
    {
        $first = $invoice->getClient()?->getFirstName();
        $amount = number_format((float) $invoice->getTotal(), 2, ',', ' ').' €';
        $due = $invoice->getDueDate()?->format('d/m/Y');
        $number = $invoice->getNumber();
        [$subject, $body] = match (true) {
            $invoice->isQuote() && $reminder => ['Votre devis '.$number, "Je reviens vers vous au sujet du devis $number d’un montant de $amount.\n\nAvez-vous des questions, ou souhaitez-vous ajuster certains points ? Je suis disponible pour en parler.".($due && !$invoice->isPastDue() ? "\n\nLe devis reste valable jusqu’au $due." : '')],
            $invoice->isQuote() => ['Votre devis '.$number, "Voici votre devis $number, d’un montant de $amount.".($due ? " Il est valable jusqu’au $due." : '')."\n\nVous pouvez le consulter et l’accepter en ligne avec le bouton ci-dessous. Le PDF est également joint à cet e-mail."],
            $reminder && $invoice->getReminders() > 0 => ['Relance : facture '.$number.' en attente de règlement', "Sauf erreur de ma part, la facture $number d’un montant de $amount reste impayée malgré mon précédent message.".($due ? " Son échéance était fixée au $due." : '')."\n\nMerci de procéder au règlement ou de me préciser la date à laquelle il interviendra."],
            $reminder => ['Rappel : facture '.$number, "Sauf erreur de ma part, je n’ai pas encore reçu le règlement de la facture $number d’un montant de $amount".($due ? ", dont l’échéance était fixée au $due" : '').".\n\nSi le virement est déjà parti, ne tenez pas compte de ce message. Dans le cas contraire, vous trouverez les coordonnées bancaires sur la facture jointe."],
            default => ['Votre facture '.$number, "Voici votre facture $number, d’un montant de $amount.".($due ? " Elle est à régler avant le $due." : '')."\n\nLes coordonnées bancaires figurent sur le document joint."],
        };

        return ['to' => $invoice->getClient()?->getEmail() ?? '', 'subject' => $subject, 'message' => 'Bonjour'.($first ? ' '.$first : '').",\n\n".$body."\n\nBien cordialement,\nNikoloz Mamyan\n".$this->siteName];
    }

    /** @return ?string message d'erreur, ou null si le serveur de messagerie a accepté l'envoi */
    public function send(Invoice $invoice, string $to, string $subject, string $message, bool $copy): ?string
    {
        if (!$this->isReady()) return 'La messagerie du site n’est pas configurée : aucun e-mail n’est parti.';
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->sender, $this->siteName))
                ->to(new Address($to))
                ->replyTo(new Address($this->sender))
                ->subject($subject)
                ->text($message."\n\n".$this->link($invoice))
                ->htmlTemplate('emails/document.html.twig')
                ->context(['invoice' => $invoice, 'message' => $message, 'subject' => $subject, 'link' => $this->link($invoice)])
                ->attach($this->pdf->generate($invoice), ($invoice->isQuote() ? 'devis_' : 'facture_').$invoice->getNumber().'.pdf', 'application/pdf');
            if ($copy) $email->bcc(new Address($this->sender));
            $this->mailer->send($email);

            return null;
        } catch (TransportExceptionInterface|\InvalidArgumentException $exception) {
            $this->logger->error('Document {id} was not sent.', ['id' => $invoice->getId(), 'exception' => $exception]);

            return 'L’e-mail n’est pas parti : le serveur de messagerie l’a refusé. Vérifiez l’adresse, puis réessayez.';
        }
    }

    /** La réponse du client est déjà enregistrée : une panne d'e-mail ne doit jamais la transformer en erreur. */
    public function alertAnswer(Invoice $quote): void
    {
        $accepted = $quote->getQuoteStatus() === 'accepted';
        try {
            $this->mailer->send((new Email())
                ->from(new Address($this->sender, $this->siteName))
                ->to($this->sender)
                ->subject('Devis '.$quote->getNumber().($accepted ? ' accepté par ' : ' refusé par ').$quote->getAnsweredBy())
                ->text(implode("\n", array_filter([
                    'Client : '.$quote->getClientName(), 'Montant : '.number_format((float) $quote->getTotal(), 2, ',', ' ').' €',
                    'Réponse : '.($accepted ? 'accepté' : 'refusé').' en ligne par '.$quote->getAnsweredBy(),
                    $quote->getAnswer() ? "\n".$quote->getAnswer() : null,
                    "\n".$this->urls->generate('admin_invoice_show', ['id' => $quote->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
                ]))));
        } catch (TransportExceptionInterface|\InvalidArgumentException $exception) {
            $this->logger->error('The answer alert for quote {id} was not sent.', ['id' => $quote->getId(), 'exception' => $exception]);
        }
    }

    public function link(Invoice $invoice): string
    {
        return $this->urls->generate('document_show', ['token' => $invoice->ensureShareToken()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
