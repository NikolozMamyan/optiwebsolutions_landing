<?php

namespace App\Tests;

use App\Entity\Project;
use App\Entity\User;
use App\Service\ProjectStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ProjectTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertStringEndsWith('_backend_test', $manager->getConnection()->getDatabase());
        $this->clean();
        $admin = new User('project-test-admin@example.invalid');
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
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($manager->getRepository(Project::class)->createQueryBuilder('p')->where("p.name LIKE 'project-test-%'")->getQuery()->getResult() as $project) {
            static::getContainer()->get(ProjectStorage::class)->delete($project);
            $manager->remove($project);
        }
        $manager->flush();
        $manager->getConnection()->executeStatement("DELETE FROM app_user WHERE email LIKE 'project-test-%@example.invalid'");
    }

    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) $zip->addFromString($name, $contents);
        $zip->close();

        return new UploadedFile($path, 'maquette.zip', 'application/zip', null, true);
    }

    private function submit(string $url, string $name, array $files): void
    {
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->filter('form.invoice-form')->form(['name' => $name, 'clientName' => 'Client Test']);
        $this->client->request('POST', $url, $form->getPhpValues(), ['files' => $files]);
    }

    public function testProjectUploadSharingUpdateAndSafety(): void
    {
        $this->submit('/admin/projets/nouveau', 'project-test-Vitrine Été', [$this->zip([
            'site/index.html' => '<link rel="stylesheet" href="css/style.css"><h1>Version 1</h1>',
            'site/css/style.css' => 'h1{color:red}',
            'site/script.php' => '<?php echo 1;',
            'site/.env' => 'SECRET=1',
        ])]);
        self::assertResponseRedirects('/admin/projets');
        $project = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Project::class)->findOneBy(['name' => 'project-test-Vitrine Été']);
        self::assertSame('project-test-vitrine-ete', $project->getSlug());
        self::assertSame(2, $project->getFileCount());
        $base = '/projet/project-test-vitrine-ete/'.$project->getToken();

        $crawler = $this->client->request('GET', '/admin/projets');
        self::assertSelectorTextContains('.project-card', 'Client Test');
        self::assertStringEndsWith($base.'/', $crawler->filter('.project-card [data-copy-target="text"]')->text());

        $this->client->request('GET', $base);
        self::assertResponseRedirects($base.'/');
        $this->client->request('GET', $base.'/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Version 1', $this->client->getInternalResponse()->getContent());
        self::assertStringStartsWith('sandbox', $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->request('GET', $base.'/css/style.css');
        self::assertResponseHeaderSame('Content-Type', 'text/css; charset=UTF-8');
        foreach (['/script.php', '/.env', '/../../../.env', '/css/../../index.html'] as $path) {
            $this->client->request('GET', $base.$path);
            self::assertResponseStatusCodeSame(404, $path);
        }
        $this->client->request('GET', '/projet/autre-nom/'.$project->getToken().'/');
        self::assertResponseRedirects($base.'/');

        $this->submit('/admin/projets/'.$project->getId().'/modifier', 'project-test-Vitrine Été', [$this->zip(['index.html' => '<h1>Version 2</h1>'])]);
        self::assertResponseRedirects('/admin/projets');
        $this->client->request('GET', $base.'/');
        self::assertStringContainsString('Version 2', $this->client->getInternalResponse()->getContent());
        $this->client->request('GET', $base.'/css/style.css');
        self::assertResponseStatusCodeSame(404);

        $this->submit('/admin/projets/nouveau', 'project-test-vide', [$this->zip(['notes.php' => 'x'])]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/admin/projets');
        self::assertSelectorTextContains('.project-visits', 'Consulté seulement par vous');
        $admin = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $base.'/', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'WhatsApp/2.23']);
        $this->client->request('GET', $base.'/css/style.css', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Safari/604.1']);
        foreach ($admin as $cookie) $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', '/admin/projets');
        self::assertSelectorTextContains('.project-visits', 'Consulté seulement par vous');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $base.'/', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Safari/604.1']);
        foreach ($admin as $cookie) $this->client->getCookieJar()->set($cookie);
        $crawler = $this->client->request('GET', '/admin/projets');
        self::assertSelectorTextContains('.project-visits.is-seen', 'Consulté ·');
        self::assertStringContainsString('203.0.113.7', $crawler->filter('.visits-table')->text());
        self::assertStringContainsString('Safari · iPhone', $crawler->filter('.visits-table')->text());

        $this->client->submit($crawler->filter('.project-card .admin-confirm button')->form());
        self::assertResponseRedirects('/admin/projets');
        $this->client->request('GET', $base.'/');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/chiffre-affaires?vue=annees');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/chiffre-affaires');
        self::assertSelectorExists('[data-controller="revenue-chart"]');
    }
}
