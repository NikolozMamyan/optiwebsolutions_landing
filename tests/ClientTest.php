<?php

namespace App\Tests;

use App\Entity\Client;
use App\Entity\Invoice;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ClientTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertStringEndsWith('_backend_test', $manager->getConnection()->getDatabase());
        $this->clean();
        $admin = new User('client-test-admin@example.invalid');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword('unused-in-loginUser');
        $manager->persist($admin);
        $manager->flush();
        $this->client->loginUser($admin);
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement("DELETE FROM invoice WHERE client_name LIKE 'client-test-%'");
        $connection->executeStatement("DELETE FROM client WHERE company LIKE 'client-test-%'");
        $connection->executeStatement("DELETE FROM app_user WHERE email LIKE 'client-test-%@example.invalid'");
    }

    public function testClientCrudAndInvoiceSelector(): void
    {
        $crawler = $this->client->request('GET', '/admin/clients/nouveau');
        $this->client->submit($crawler->filter('form.invoice-form')->form(), ['company' => 'client-test-Dupont', 'address' => '', 'vatNumber' => 'abc']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invoice-errors', 'adresse est obligatoire');

        $this->client->submit($crawler->filter('form.invoice-form')->form(), ['company' => 'client-test-Dupont', 'address' => "15 rue de la Paix\n75002 Paris", 'vatNumber' => 'fr 12 345678901', 'firstName' => 'Jean', 'lastName' => '']);
        self::assertResponseRedirects('/admin/clients');
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $client = $manager->getRepository(Client::class)->findOneBy(['company' => 'client-test-Dupont']);
        self::assertSame('FR12345678901', $client->getVatNumber());
        self::assertSame("Jean\n15 rue de la Paix\n75002 Paris\nTVA intracommunautaire : FR12345678901", $client->getBillingAddress());

        $crawler = $this->client->request('GET', '/admin/clients/'.$client->getId().'/modifier');
        $this->client->submit($crawler->filter('form.invoice-form')->form(), ['lastName' => 'Dupont']);
        self::assertResponseRedirects('/admin/clients');

        $crawler = $this->client->request('GET', '/admin/factures/nouvelle?client='.$client->getId());
        self::assertSame((string) $client->getId(), $crawler->filter('#client-id option[selected]')->attr('value'));
        $form = $crawler->filter('form.invoice-form')->form();
        $values = $form->getPhpValues();
        $values['bankAccount'] = array_key_first(\App\Service\InvoiceService::BANK_ACCOUNTS);
        $values['items'] = [['description' => 'Site', 'quantity' => '1', 'price' => '100', 'discount' => '0']];
        $this->client->request('POST', '/admin/factures/nouvelle', $values);
        self::assertResponseStatusCodeSame(303);
        $manager->clear();
        $invoice = $manager->getRepository(Invoice::class)->findOneBy(['clientName' => 'client-test-Dupont']);
        self::assertSame($client->getId(), $invoice->getClient()->getId());
        self::assertStringStartsWith("Jean Dupont\n15 rue de la Paix", $invoice->getClientAddress());

        $crawler = $this->client->request('GET', '/admin/clients');
        self::assertSelectorTextContains('table', '1 document');
        $this->client->submit($crawler->filter('.admin-confirm button')->form());
        self::assertResponseRedirects('/admin/clients');
        $manager->clear();
        self::assertNull($manager->getRepository(Client::class)->find($client->getId()));
        $invoice = $manager->getRepository(Invoice::class)->find($invoice->getId());
        self::assertNull($invoice->getClient());
        self::assertSame('client-test-Dupont', $invoice->getClientName());

        $crawler = $this->client->request('GET', '/admin/factures/'.$invoice->getId().'/modifier');
        self::assertStringContainsString('client actuel du document', $crawler->filter('#client-id option[selected]')->text());
        $this->client->submit($crawler->filter('form.invoice-form button[value="save"]')->form());
        self::assertResponseRedirects();
    }
}
