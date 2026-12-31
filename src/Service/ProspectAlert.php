<?php

namespace App\Service;

use App\Entity\Prospect;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class ProspectAlert
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(CONTACT_EMAIL)%')] private readonly string $recipient,
        #[Autowire('%env(SITE_NAME)%')] private readonly string $siteName,
    ) {
    }

    /** The request is already saved: a mail failure must never turn it into an error for the visitor. */
    public function send(Prospect $prospect): void
    {
        $name = $prospect->getFirstName().' '.$prospect->getLastName();
        $text = implode("\n", [
            'Nom : '.$name,
            'E-mail : '.$prospect->getEmail(),
            'Téléphone : '.($prospect->getPhone() ?? 'non renseigné'),
            'Origine : '.$prospect->getOriginLabel(),
            '',
            $prospect->getMessage() ?? 'Aucun message.',
        ]);

        try {
            $this->mailer->send((new Email())
                ->from(new Address($this->recipient, $this->siteName))
                ->to($this->recipient)
                ->replyTo(new Address($prospect->getEmail()))
                ->subject('Nouvelle demande de '.$name)
                ->text($text));
        } catch (TransportExceptionInterface|\InvalidArgumentException $exception) {
            $this->logger->error('The alert for prospect {id} was not sent.', ['id' => $prospect->getId(), 'exception' => $exception]);
        }
    }
}
