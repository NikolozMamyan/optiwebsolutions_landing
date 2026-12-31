<?php

namespace App\Tests;

use App\Entity\Client;
use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Devis transformés en factures, réponse du client en ligne, suivi des prospects et mesure de fréquentation. */
final class AdminSuiteTest extends WebTestCase
{
    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_USER_AGENT' => self::BROWSER]);
        $this->clean();
        $this->admin = new User('suite-test-admin@example.invalid');
        $this->admin->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword('unused-in-loginUser');
        $this->manager()->persist($this->admin);
        $this->manager()->flush();
        $this->client->loginUser($this->admin);
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function manager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function clean(): void
    {
        $connection = $this->manager()->getConnection();
        self::assertStringEndsWith('_backend_test', $connection->getDatabase());
        $connection->executeStatement("DELETE FROM invoice WHERE client_name LIKE 'suite-test-%'");
        $connection->executeStatement("DELETE FROM prospect WHERE email LIKE 'suite-test-%@example.invalid'");
        $connection->executeStatement("DELETE FROM client WHERE company LIKE 'suite-test-%'");
        $connection->executeStatement("DELETE FROM app_user WHERE email LIKE 'suite-test-%@example.invalid'");
        $connection->executeStatement('DELETE FROM site_visit');
    }

    private function document(string $type, string $price = '1000', array $extra = []): Invoice
    {
        $data = $this->client->request('GET', '/admin/factures/nouvelle?type='.$type)->selectButton('Enregistrer')->form()->getPhpValues();
        $data = [...$data, 'clientName' => 'suite-test-client', 'clientAddress' => "1 rue du Test\n67000 Strasbourg", 'bankAccount' => 'revolut', 'items' => [['description' => 'Création du site', 'quantity' => '1', 'price' => $price, 'discount' => '0', 'showDetails' => '1']], ...$extra];
        $this->client->request('POST', '/admin/factures/nouvelle', $data);
        self::assertResponseStatusCodeSame(303);

        return $this->manager()->getRepository(Invoice::class)->findOneBy(['creationToken' => $data['creationToken']]);
    }

    private function fresh(Invoice $invoice): Invoice
    {
        $this->manager()->clear();

        return $this->manager()->find(Invoice::class, $invoice->getId());
    }

    private function toast(): string
    {
        return $this->client->followRedirect()->filter('.toast')->text();
    }

    public function testQuoteBecomesDepositThenBalance(): void
    {
        $quote = $this->document('quote');
        $url = '/admin/factures/'.$quote->getId();
        $form = $this->client->request('GET', $url)->filter('#facturer form')->form()->getPhpValues();

        $this->client->request('POST', $url.'/facturer', [...$form, 'mode' => 'deposit', 'amount' => '1000']);
        self::assertStringContainsString('inférieur au montant restant', $this->toast());
        $this->client->request('POST', $url.'/facturer', [...$form, '_token' => 'faux', 'mode' => 'deposit', 'amount' => '300']);
        self::assertResponseStatusCodeSame(403);

        // Un double envoi ne crée qu'un seul acompte.
        foreach ([1, 2] as $try) $this->client->request('POST', $url.'/facturer', [...$form, 'mode' => 'deposit', 'amount' => '300,50']);
        $invoices = $this->manager()->getRepository(Invoice::class)->findBy(['source' => $quote->getId()]);
        self::assertCount(1, $invoices);
        self::assertSame(['invoice', '300.50', 'deposit', false], [$invoices[0]->getType(), $invoices[0]->getTotal(), $invoices[0]->getStage(), $invoices[0]->isPaid()]);
        self::assertSame('accepted', $this->fresh($quote)->getQuoteStatus());

        $form = $this->client->request('GET', $url)->filter('#facturer form')->form()->getPhpValues();
        foreach ([1, 2] as $try) $this->client->request('POST', $url.'/facturer', [...$form, 'mode' => 'balance']);
        $this->manager()->clear();
        $invoices = $this->manager()->getRepository(Invoice::class)->findBy(['source' => $quote->getId()], ['id' => 'ASC']);
        self::assertCount(2, $invoices);
        self::assertSame('699.50', $invoices[1]->getTotal());
        self::assertNotSame($invoices[0]->getNumber(), $invoices[1]->getNumber());

        $html = $this->client->request('GET', '/admin/factures/'.$invoices[1]->getId().'/apercu');
        self::assertStringContainsString($invoices[0]->getNumber(), $html->text());
        self::assertStringContainsString($quote->getNumber(), $html->text());
        self::assertStringContainsString('699,50 €', $html->filter('.grand-total')->text());
        self::assertSelectorTextContains('body', 'Acompte du');

        // La modification du solde conserve l'acompte déduit.
        $data = $this->client->request('GET', '/admin/factures/'.$invoices[1]->getId().'/modifier')->selectButton('Enregistrer')->form()->getPhpValues();
        $this->client->request('POST', '/admin/factures/'.$invoices[1]->getId().'/modifier', $data);
        self::assertResponseStatusCodeSame(303);
        self::assertSame('699.50', $this->fresh($invoices[1])->getTotal());
        self::assertSame(0, $this->client->request('GET', $url)->filter('#facturer form')->count());
    }

    public function testBilledQuoteLeavesTheListAndDocumentsCanBeDeleted(): void
    {
        $quote = $this->document('quote');
        $url = '/admin/factures/'.$quote->getId();
        $rows = fn (string $query = ''): string => implode(' ', $this->client->request('GET', '/admin/factures?q=suite-test'.$query)->filter('tr[data-href] .row-link')->each(static fn ($row): string => $row->text()));
        $delete = function (int $id, array $extra = []): void {
            $form = $this->client->request('GET', '/admin/factures/'.$id)->filter('#supprimer form')->form()->getPhpValues();
            $this->client->request('POST', '/admin/factures/'.$id.'/supprimer', [...$form, ...$extra]);
        };
        $bill = function (array $extra) use ($url, $quote): Invoice {
            $form = $this->client->request('GET', $url)->filter('#facturer form')->form()->getPhpValues();
            $this->client->request('POST', $url.'/facturer', [...$form, ...$extra]);
            $this->manager()->clear();

            return $this->manager()->getRepository(Invoice::class)->findBy(['source' => $quote->getId()], ['id' => 'DESC'])[0];
        };
        self::assertSame($quote->getNumber(), $rows());

        // Avec un acompte, le devis quitte la liste générale et reste dans l'onglet Devis jusqu'au solde.
        $deposit = $bill(['mode' => 'deposit', 'amount' => '400']);
        self::assertSame($deposit->getNumber(), $rows());
        self::assertSame($quote->getNumber(), $rows('&type=quote'));
        $balance = $bill(['mode' => 'balance']);
        self::assertSame($balance->getNumber().' '.$deposit->getNumber(), $rows());
        self::assertSame('', $rows('&type=quote'));
        self::assertStringContainsString($quote->getNumber(), $this->client->request('GET', '/admin/factures/'.$balance->getId())->filter('.timeline')->text());
        self::assertSame(2, $this->client->request('GET', '/admin/factures?q='.$quote->getNumber())->filter('tr[data-href]')->count());

        // Ni le devis d'une facture, ni un acompte déjà déduit ne disparaissent par accident.
        foreach ([$quote->getId(), $deposit->getId()] as $id) {
            $delete($id);
            self::assertStringContainsString('supprimez d’abord cette facture', $this->toast());
        }
        $this->client->request('POST', '/admin/factures/'.$balance->getId().'/supprimer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        $delete($balance->getId());
        self::assertResponseRedirects('/admin/factures', 303);
        self::assertSame($quote->getNumber(), $rows('&type=quote'));
        // Le numéro supprimé n'est pas réattribué.
        self::assertNotSame($balance->getNumber(), $bill(['mode' => 'balance'])->getNumber());
        $delete($this->manager()->getRepository(Invoice::class)->findBy(['source' => $quote->getId()], ['id' => 'DESC'])[0]->getId());
        $delete($deposit->getId(), ['withQuote' => '1']);
        self::assertSame('', $rows());
        self::assertNull($this->manager()->getRepository(Invoice::class)->findOneBy(['clientName' => 'suite-test-client']));
    }

    public function testRecurringInvoicePreparesTheNextPeriod(): void
    {
        $invoice = $this->document('invoice', '180', ['dateStart' => '2026-01-01', 'dateEnd' => '2026-01-31', 'recurrence' => 'monthly']);
        $url = '/admin/factures/'.$invoice->getId();
        $form = $this->client->request('GET', $url)->filter('.recurring form')->form()->getPhpValues();
        foreach ([1, 2] as $try) $this->client->request('POST', $url.'/suivante', $form);
        $this->manager()->clear();
        $all = $this->manager()->getRepository(Invoice::class)->findBy(['clientName' => 'suite-test-client'], ['id' => 'ASC']);
        self::assertCount(2, $all);
        self::assertSame(['2026-02-01', '2026-02-28', '180.00'], [$all[1]->getDateStart()->format('Y-m-d'), $all[1]->getDateEnd()->format('Y-m-d'), $all[1]->getTotal()]);
        self::assertSame([null, 'monthly'], [$all[0]->getRecurrence(), $all[1]->getRecurrence()]);
    }

    public function testClientAnswersQuoteOnline(): void
    {
        $quote = $this->document('quote');
        $id = $quote->getId();
        $crawler = $this->client->request('GET', '/admin/factures/'.$id);
        $path = parse_url(trim($crawler->filter('.project-link span')->text()), PHP_URL_PATH);
        self::assertMatchesRegularExpression('#^/document/[a-f0-9]{32}$#', $path);
        // Sans messagerie configurée, rien n'est envoyé et le devis reste « à envoyer ».
        self::assertSame(1, $crawler->filter('#envoyer button[type="submit"][disabled]')->count());
        $form = $crawler->filter('#envoyer form')->form()->getPhpValues();
        $this->client->request('POST', '/admin/factures/'.$id.'/envoyer', [...$form, 'to' => 'suite-test@example.invalid']);
        self::assertNull($this->fresh($quote)->getSentAt());

        $this->client->restart();
        $this->client->setServerParameter('HTTP_USER_AGENT', self::BROWSER);
        $this->client->request('GET', '/document/'.str_repeat('0', 32));
        self::assertResponseStatusCodeSame(404);
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('noindex', (string) $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertNotNull($this->fresh($quote)->getViewedAt());
        $data = $crawler->filter('.client-answer')->form()->getPhpValues();

        $this->client->request('POST', $path.'/reponse', [...$data, 'name' => 'Alix Test', 'answer' => 'accepted']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.client-error', 'Cochez la case');
        $this->client->request('POST', $path.'/reponse', [...$data, 'name' => 'Alix Test', 'answer' => 'accepted', 'agree' => '1', 'message' => '<b>Bonjour</b>']);
        self::assertResponseRedirects($path, 303);
        self::assertSelectorNotExists('.client-answer', $this->client->followRedirect()->html());
        // Une seconde réponse ne remplace pas la première.
        $this->client->request('POST', $path.'/reponse', [...$data, 'name' => 'Autre', 'answer' => 'refused']);
        $quote = $this->fresh($quote);
        self::assertSame(['accepted', 'Alix Test', '<b>Bonjour</b>'], [$quote->getQuoteStatus(), $quote->getAnsweredBy(), $quote->getAnswer()]);
        $this->client->request('GET', $path.'/pdf');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->client->request('GET', '/admin/factures/'.$id);
        self::assertResponseRedirects('/admin/login');
    }

    public function testProspectIsFollowedThenBecomesClient(): void
    {
        $form = $this->client->request('GET', '/admin/prospects')->filter('#nouveau form')->form()->getPhpValues();
        $this->client->request('POST', '/admin/prospects/nouveau', [...$form, 'firstName' => '=1+1', 'lastName' => 'Test', 'email' => 'suite-test-lead@example.invalid', 'origin' => 'phone', 'message' => 'Refonte']);
        self::assertResponseStatusCodeSame(303);
        $prospect = $this->manager()->getRepository(Prospect::class)->findOneBy(['email' => 'suite-test-lead@example.invalid']);
        $id = $prospect->getId();
        $form = $this->client->request('GET', '/admin/prospects')->filter('#fiche-'.$id.' form')->form()->getPhpValues();
        $this->client->request('POST', '/admin/prospects/'.$id, [...$form, 'status' => 'contacted', 'note' => 'Rappeler', 'followUpOn' => '2026-01-05']);
        self::assertResponseStatusCodeSame(303);
        $this->manager()->clear();
        $prospect = $this->manager()->find(Prospect::class, $id);
        self::assertSame(['contacted', 'Rappeler', '2026-01-05'], [$prospect->getStatus(), $prospect->getNote(), $prospect->getFollowUpOn()->format('Y-m-d')]);
        $this->client->request('POST', '/admin/prospects/'.$id, ['_token' => 'faux', 'status' => 'won']);
        self::assertResponseStatusCodeSame(403);

        // Un tableur ne doit pas exécuter le contenu d'un champ.
        $this->client->request('GET', '/admin/prospects/export.csv');
        self::assertResponseIsSuccessful();
        $csv = $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString("'=1+1", $csv);
        self::assertStringNotContainsString(';=1+1', $csv);

        $data = $this->client->request('GET', '/admin/clients/nouveau?prospect='.$id)->filter('.invoice-form')->form()->getPhpValues();
        self::assertSame('suite-test-lead@example.invalid', $data['email']);
        $this->client->request('POST', '/admin/clients/nouveau?prospect='.$id, [...$data, 'company' => 'suite-test-societe', 'address' => "1 rue du Test\nFrance"]);
        $client = $this->manager()->getRepository(Client::class)->findOneBy(['company' => 'suite-test-societe']);
        self::assertStringContainsString('client='.$client->getId(), (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('GET', '/admin/clients/'.$client->getId());
        self::assertSelectorTextContains('body', 'Premier contact');
    }

    public function testSpamSenderIsBlockedThenUnblocked(): void
    {
        $token = $this->client->request('GET', '/contact')->filter('input[name="_token"]')->attr('value');
        $send = function (array $data) use ($token): int {
            static::getContainer()->get('cache.rate_limiter')->clear();
            $this->client->request('POST', '/contact/demande', ['_token' => $token, 'firstName' => 'Robot', 'lastName' => 'Test', 'phone' => '', 'message' => '', ...$data]);

            return $this->client->getResponse()->getStatusCode();
        };
        $count = fn (): int => $this->manager()->getRepository(Prospect::class)->count(['lastName' => 'Test', 'firstName' => 'Robot']);
        $text = 'Augmentez votre trafic dès demain grâce à notre offre exclusive.';
        self::assertSame(201, $send(['email' => 'suite-test-spam@example.invalid', 'phone' => '+33 6 00 00 00 01', 'message' => $text]));
        self::assertSame(201, $send(['email' => 'suite-test-spam@example.invalid']));
        $prospect = $this->manager()->getRepository(Prospect::class)->findOneBy(['phone' => '+33 6 00 00 00 01']);
        $url = '/admin/prospects/'.$prospect->getId().'/spam';
        $this->client->request('POST', $url, ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        // Les demandes non traitées du même expéditeur suivent et quittent le tableau.
        $form = $this->client->request('GET', '/admin/prospects')->filter('form[action="'.$url.'"]')->form()->getPhpValues();
        $this->client->request('POST', $url, $form);
        self::assertResponseRedirects('/admin/prospects', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame(2, $crawler->filter('.spam-list li')->count());
        self::assertStringNotContainsString('suite-test-spam', $crawler->filter('#results .board, #results .admin-empty')->text());

        // Même adresse avec un alias, même téléphone écrit autrement ou même texte : refusés, sans rien enregistrer.
        self::assertSame(422, $send(['email' => 'Suite-Test-Spam+promo@example.invalid']));
        self::assertSame(422, $send(['email' => 'suite-test-autre@example.invalid', 'phone' => '06 00 00 00 01']));
        self::assertSame(422, $send(['email' => 'suite-test-autre@example.invalid', 'message' => mb_strtoupper($text).'  ']));
        self::assertSame(2, $count());
        self::assertSame(201, $send(['email' => 'suite-test-client@example.invalid', 'message' => 'Bonjour']));

        $form = $this->client->request('GET', '/admin/prospects')->filter('.spam-list form[action="'.$url.'"]')->form()->getPhpValues();
        $this->client->request('POST', $url, $form);
        self::assertSame(0, $this->client->followRedirect()->filter('.spam-list')->count());
        self::assertSame(201, $send(['email' => 'suite-test-spam@example.invalid']));
    }

    public function testOfferPageStaysOutOfSearchAndSignsItsRequests(): void
    {
        $crawler = $this->client->request('GET', '/offre/remplacer-excel');
        self::assertResponseIsSuccessful();
        self::assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertSame(0, $crawler->filter('link[hreflang]')->count());
        self::assertStringNotContainsString('/offre/', (string) $this->client->request('GET', '/sitemap.xml')->html());

        $this->client->request('POST', '/contact/demande', ['_token' => $crawler->filter('.offer input[name="_token"]')->attr('value'), 'offer' => 'excel', 'firstName' => 'Robot', 'lastName' => 'Test', 'email' => 'suite-test-offre@example.invalid', 'message' => 'Un planning.']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Offre Excel', $this->manager()->getRepository(Prospect::class)->findOneBy(['email' => 'suite-test-offre@example.invalid'])->getOriginLabel());
    }

    public function testVisitsAreMeasuredWithoutTheAdministratorNorRobots(): void
    {
        $count = fn (): int => (int) $this->manager()->getConnection()->fetchOne('SELECT COUNT(*) FROM site_visit');
        $view = static fn (string $key, string $path = '/'): array => ['k' => str_repeat($key, 16), 'p' => $path, 'r' => 'https://www.google.com'];
        $this->client->request('POST', '/mesure', $view('a'));
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $count());

        $this->client->restart();
        $this->client->setServerParameter('HTTP_USER_AGENT', 'Googlebot/2.1');
        $this->client->request('POST', '/mesure', $view('a'));
        $this->client->setServerParameter('HTTP_USER_AGENT', self::BROWSER);
        foreach (['/admin', '/inconnu', 'https://example.com/'] as $path) $this->client->request('POST', '/mesure', $view('a', $path));
        $this->client->request('POST', '/mesure', ['k' => 'court', 'p' => '/']);
        self::assertSame(0, $count());

        $this->client->request('POST', '/mesure', $view('b'));
        $this->client->request('POST', '/mesure', ['k' => str_repeat('b', 16), 't' => '42']);
        $this->client->request('POST', '/mesure', ['k' => str_repeat('b', 16), 'p' => '/contact', 'e' => 'contact_open']);
        $rows = $this->manager()->getConnection()->fetchAllAssociative('SELECT * FROM site_visit ORDER BY id');
        self::assertCount(2, $rows);
        self::assertSame(['view', '/', 'search', 'google.com', 42], [$rows[0]['kind'], $rows[0]['path'], $rows[0]['channel'], $rows[0]['referrer'], (int) $rows[0]['seconds']]);
        self::assertSame($rows[0]['visitor'], $rows[1]['visitor']);
        self::assertStringNotContainsString('127.0.0.1', json_encode($rows));

        $this->client->request('GET', '/admin/visiteurs');
        self::assertResponseRedirects('/admin/login');
        $this->client->loginUser($this->manager()->getRepository(User::class)->findOneBy(['email' => 'suite-test-admin@example.invalid']));
        foreach (['/admin/visiteurs', '/admin/visiteurs?jours=365', '/admin', '/admin/chiffre-affaires', '/admin/recherche?q=suite', '/admin/factures/export.csv'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
    }
}
