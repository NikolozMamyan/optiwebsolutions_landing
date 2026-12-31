<?php

namespace App\Tests;

use App\Entity\Prospect;
use App\Service\ProspectAlert;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class ProspectAlertTest extends TestCase
{
    public function testOwnerReceivesTheRequestAndCanReplyToTheProspect(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(static function (Email $email): bool {
            self::assertSame('owner@example.com', $email->getTo()[0]->getAddress());
            self::assertSame('camille@example.com', $email->getReplyTo()[0]->getAddress());
            self::assertStringContainsString('Projet : Un espace client', $email->getTextBody());

            return true;
        }));

        (new ProspectAlert($mailer, $this->createStub(LoggerInterface::class), 'owner@example.com', 'Site'))
            ->send(new Prospect('Camille', 'Dupont', 'camille@example.com', '', 'Projet : Un espace client'));
    }

    public function testMailFailureIsLoggedAndNeverReachesTheVisitor(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        (new ProspectAlert($mailer, $logger, 'owner@example.com', 'Site'))->send(new Prospect('Camille', 'Dupont', 'camille@example.com'));
    }
}
