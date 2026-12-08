<?php

namespace App\Tests;

use App\Entity\Invoice;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InvoiceTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $admin;
    private User $reader;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertStringEndsWith('_backend_test', $manager->getConnection()->getDatabase());
        $this->clean();
        $this->admin = new User('invoice-test-admin@example.invalid');
        $this->admin->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword('unused-in-loginUser');
        $this->reader = new User('invoice-test-reader@example.invalid');
        $this->reader->setPassword('unused-in-loginUser');
        $manager->persist($this->admin);
        $manager->persist($this->reader);
        $manager->flush();
        $this->client->loginUser($this->admin);
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertStringEndsWith('_backend_test', $connection->getDatabase());
        $connection->executeStatement("DELETE FROM invoice WHERE client_name LIKE 'invoice-test-%' OR source_fingerprint = ?", [hash('sha256', 'invoice-test-legacy')]);
        $connection->executeStatement("DELETE FROM app_user WHERE email LIKE 'invoice-test-%@example.invalid'");
    }

    private function data(string $type = 'invoice'): array
    {
        $crawler = $this->client->request('GET', '/admin/factures/nouvelle?type='.$type);
        self::assertResponseIsSuccessful();
        $data = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        $data['clientName'] = 'invoice-test-client';
        $data['clientAddress'] = "15 rue de la Paix\n75002 Paris\nFrance";
        $data['dateStart'] = '2026-11-01';
        $data['dateEnd'] = '2026-11-25';
        $data['bankAccount'] = 'revolut';
        $data['items'] = [
            ['description' => "Création du site\nDétail confidentiel", 'quantity' => '1.25', 'price' => '19.99', 'discount' => '10.50', 'showDetails' => '1'],
            ['description' => 'Hébergement', 'quantity' => '2', 'price' => '0.05', 'discount' => '50', 'showDetails' => '1'],
        ];

        return $data;
    }

    private function create(array $data): Invoice
    {
        $this->client->request('POST', '/admin/factures/nouvelle', $data);
        self::assertResponseStatusCodeSame(303);

        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(Invoice::class)->findOneBy(['creationToken' => $data['creationToken']]);
    }

    public function testInvoiceHistoryRoundingPaymentAndDuplicateSubmission(): void
    {
        $data = $this->data();
        $invoice = $this->create($data);
        $id = $invoice->getId();
        self::assertMatchesRegularExpression('/^FAC-\d{8}-\d{4,}$/', $invoice->getNumber());
        self::assertSame('22.42', $invoice->getTotal());
        self::assertFalse($invoice->isPaid());

        $duplicate = $this->create($data);
        self::assertSame($id, $duplicate->getId());
        self::assertSame(1, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Invoice::class)->count(['clientName' => 'invoice-test-client']));
        $this->client->request('POST', '/admin/factures/nouvelle', [...$data, 'clientName' => 'invoice-test-other']);
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->client->request('GET', '/admin/factures?q='.$invoice->getNumber().'&status=unpaid');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.invoice-history', $invoice->getNumber());
        self::assertSelectorTextContains('.invoice-history', '22,42 €');
        $payment = $crawler->selectButton('Marquer payée')->form();
        $token = $payment->getPhpValues()['_token'];
        $this->client->request('POST', '/admin/factures/'.$id.'/paiement', ['_token' => 'forged', 'status' => 'paid']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/factures/'.$id.'/paiement', ['_token' => $token, 'status' => 'paid']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/admin/factures?q='.$invoice->getNumber().'&status=paid');
        self::assertSelectorTextContains('.invoice-status', 'Payée');
        $this->client->request('GET', '/admin/factures?q='.$invoice->getNumber().'&status=unpaid');
        self::assertSelectorNotExists('.invoice-history');
    }

    public function testEditingAndPdfRespectHiddenSectionsDetailsAndLiteralTexts(): void
    {
        $invoice = $this->create($this->data());
        $id = $invoice->getId();
        $number = $invoice->getNumber();
        $createdAt = $invoice->getCreatedAt();
        $crawler = $this->client->request('GET', '/admin/factures/'.$id.'/modifier');
        self::assertResponseIsSuccessful();
        $data = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        $data['bankAccount'] = 'credit_mutuel';
        $data['items'][0]['description'] = "Site <script>alert(1)</script> confidentiel\nDétail confidentiel";
        unset($data['items'][0]['showDetails']);
        $data['items'][1]['discount'] = '100';
        $data['hiddenSections'] = ['bankDetails', 'period', 'siren', 'thankYou'];
        $data['hiddenTexts'] = "confidentiel\nSIRET";
        $data['texts']['contact'] = 'Contact personnalisé confidentiel';
        $this->client->request('POST', '/admin/factures/'.$id.'/modifier', $data);
        self::assertResponseRedirects('/admin/factures/'.$id.'/modifier', 303);
        $saved = static::getContainer()->get(EntityManagerInterface::class)->find(Invoice::class, $id);
        self::assertSame($number, $saved->getNumber());
        self::assertSame($createdAt->format('Y-m-d H:i:s'), $saved->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertSame('22.37', $saved->getTotal());
        self::assertStringContainsString('confidentiel', $saved->getItems()[0]['description']);

        $crawler = $this->client->request('GET', '/admin/factures/'.$id.'/apercu');
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        $text = $crawler->filter('body')->text();
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertSelectorNotExists('script');
        self::assertStringNotContainsString('confidentiel', $text);
        self::assertStringNotContainsString('Détail', $text);
        self::assertStringNotContainsString('Coordonnées bancaires', $text);
        self::assertStringNotContainsString('Période', $text);
        self::assertStringNotContainsString('SIREN', $text);
        self::assertStringNotContainsString('SIRET', $text);
        self::assertStringNotContainsString('Merci pour votre confiance', $text);
        self::assertStringContainsString('Contact personnalisé', $text);
        self::assertStringContainsString('22,37 €', $text);

        $this->client->request('GET', '/admin/factures/'.$id.'/pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $this->client->getResponse()->getContent());
        self::assertStringContainsString('facture_'.$number.'.pdf', $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
        $this->client->request('GET', '/admin/factures/'.$id.'/pdf?apercu=1');
        self::assertStringStartsWith('%PDF-', $this->client->getResponse()->getContent());
        self::assertStringStartsWith('inline;', $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testQuotesHaveTheirOwnNumbersAndCannotBePaidOrChangeType(): void
    {
        $invoice = $this->create($this->data('quote'));
        $id = $invoice->getId();
        self::assertSame('quote', $invoice->getType());
        self::assertMatchesRegularExpression('/^DEV-\d{8}-\d{4,}$/', $invoice->getNumber());
        $this->client->request('GET', '/admin/factures?q='.$invoice->getNumber().'&type=quote');
        self::assertSelectorTextContains('.invoice-history', 'Devis');
        self::assertSelectorNotExists('.invoice-payment');
        $crawler = $this->client->request('GET', '/admin/factures/'.$id.'/modifier');
        $data = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        $this->client->request('POST', '/admin/factures/'.$id.'/modifier', [...$data, 'type' => 'invoice']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/factures/'.$id.'/modifier', [...$data, 'status' => 'paid']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/admin/factures/'.$id.'/apercu');
        self::assertSelectorTextContains('h1', 'Devis');
        self::assertSelectorTextContains('.grand-total', 'Total du devis');
        $this->client->request('GET', '/admin/factures/'.$id.'/pdf');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('devis_', $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testValidationRejectsInvalidAmountsDatesArraysAndCsrf(): void
    {
        $data = $this->data();
        $this->client->request('POST', '/admin/factures/nouvelle', [...$data, '_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
        $invalid = $data;
        $invalid['dateStart'] = '2026-02-30';
        $invalid['dateEnd'] = '2026-02-01';
        $invalid['bankAccount'] = 'unknown';
        $invalid['items'][0]['discount'] = '101';
        $invalid['items'][1]['price'] = '-10';
        $this->client->request('POST', '/admin/factures/nouvelle', $invalid);
        self::assertResponseStatusCodeSame(422);
        $invalid = [...$data, 'clientName' => ['invalid'], 'hiddenTexts' => ['invalid'], 'dateStart' => "2026-11-\0"];
        $invalid['items'][0]['quantity'] = ['invalid'];
        $this->client->request('POST', '/admin/factures/nouvelle', $invalid);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/factures/nouvelle', [...$data, 'items' => []]);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/factures/nouvelle', [...$data, 'status' => 'unknown']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Invoice::class)->count(['clientName' => 'invoice-test-client']));
    }

    public function testLaragonHistoryPreservesReferencesDatesAndUnknownInformation(): void
    {
        $registry = json_decode(file_get_contents(dirname(__DIR__).'/migrations/data/invoice_registry_20261125.json'), true, 512, JSON_THROW_ON_ERROR);
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $invoices = $manager->getRepository(Invoice::class)->findBy(['sourceFingerprint' => array_keys($registry['invoices'])]);
        self::assertCount(count($registry['invoices']), $invoices);
        foreach ($invoices as $invoice) {
            $source = $registry['invoices'][$invoice->getSourceFingerprint()];
            self::assertSame($source['number'], $invoice->getNumber());
            self::assertSame((new \DateTimeImmutable($source['issuedAt']))->getTimestamp(), $invoice->getCreatedAt()->getTimestamp());
            self::assertNull($invoice->getClientName());
            self::assertNull($invoice->getDateStart());
            self::assertNull($invoice->getTotal());
            self::assertNull($invoice->isPaid());
            self::assertFalse($invoice->isComplete());
        }
        foreach ($registry['sequences'] as $day => $value) {
            self::assertGreaterThanOrEqual($value, (int) $manager->getConnection()->fetchOne('SELECT sequence_value FROM invoice_sequence WHERE sequence_key = ?', ['INV-'.$day]));
        }

        $crawler = $this->client->request('GET', '/admin/factures?q=INV-&status=unknown');
        self::assertResponseIsSuccessful();
        self::assertCount(count($registry['invoices']), $crawler->filter('.invoice-history tbody tr'));
        self::assertSelectorTextContains('.invoice-history', 'Import Laragon · À compléter');
        self::assertSelectorTextContains('.invoice-history td:nth-child(2)', 'Client à renseigner');
        self::assertSelectorTextContains('.invoice-history td:nth-child(3)', 'À renseigner');
        self::assertSelectorTextContains('.invoice-status', 'À renseigner');
        self::assertSelectorNotExists('.invoice-history a[href$="/pdf"]');
        foreach (['paid', 'unpaid'] as $status) {
            $this->client->request('GET', '/admin/factures?q=INV-&status='.$status);
            self::assertSelectorNotExists('.invoice-history');
        }
    }

    public function testImportedInvoiceCanBeCompletedWithoutChangingItsReferenceOrIssueDate(): void
    {
        $fingerprint = hash('sha256', 'invoice-test-legacy');
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->insert('invoice', [
            'number' => 'INV-20000101-0001', 'creation_token' => substr($fingerprint, 0, 32), 'source_fingerprint' => $fingerprint,
            'type' => 'invoice', 'items' => '[]', 'texts' => '[]', 'hidden_sections' => '[]', 'hidden_texts' => '[]',
            'created_at' => '2000-01-01 10:00:00', 'updated_at' => '2000-01-01 10:00:00',
        ]);
        $id = (int) $connection->lastInsertId();
        $crawler = $this->client->request('GET', '/admin/factures/'.$id.'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.invoice-notice', 'Import du registre Laragon');
        self::assertSelectorExists('select[name="status"] option[value="unknown"][selected]');
        self::assertSame('', $crawler->filter('input[name="dateStart"]')->attr('value'));
        $data = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        foreach (['pdf', 'apercu'] as $path) {
            $this->client->request('GET', '/admin/factures/'.$id.'/'.$path);
            self::assertResponseRedirects('/admin/factures/'.$id.'/modifier');
        }

        $data['clientName'] = 'invoice-test-restored';
        $data['clientAddress'] = "15 rue de la Paix\n75002 Paris";
        $data['dateStart'] = '1999-12-01';
        $data['dateEnd'] = '1999-12-31';
        $data['bankAccount'] = 'credit_mutuel';
        $data['items'] = [['description' => 'Maintenance du site', 'quantity' => '2', 'price' => '125', 'discount' => '10', 'showDetails' => '1']];
        $this->client->request('POST', '/admin/factures/'.$id.'/modifier', $data);
        self::assertResponseRedirects('/admin/factures/'.$id.'/modifier', 303);
        $invoice = static::getContainer()->get(EntityManagerInterface::class)->find(Invoice::class, $id);
        self::assertSame('INV-20000101-0001', $invoice->getNumber());
        self::assertSame('2000-01-01 10:00:00', $invoice->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertSame($fingerprint, $invoice->getSourceFingerprint());
        self::assertSame('225.00', $invoice->getTotal());
        self::assertTrue($invoice->isComplete());
        self::assertNull($invoice->isPaid());
        $this->client->request('GET', '/admin/factures/'.$id.'/pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $this->client->getResponse()->getContent());

        $crawler = $this->client->request('GET', '/admin/factures?q=INV-20000101-0001');
        $this->client->submit($crawler->selectButton('Marquer non payée')->form());
        self::assertResponseStatusCodeSame(303);
        self::assertFalse(static::getContainer()->get(EntityManagerInterface::class)->find(Invoice::class, $id)->isPaid());
    }

    public function testAllDocumentsAreRestrictedToAdministrators(): void
    {
        $invoice = $this->create($this->data());
        $this->client->request('GET', '/admin/factures/2147483647/modifier');
        self::assertResponseStatusCodeSame(404);
        $paths = ['/admin/factures', '/admin/factures/nouvelle', '/admin/factures/'.$invoice->getId().'/modifier', '/admin/factures/'.$invoice->getId().'/pdf', '/admin/factures/'.$invoice->getId().'/apercu'];
        $this->client->loginUser($this->reader);
        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->restart();
        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('http://localhost/admin/login');
        }
    }
}
