<?php

namespace App\Controller;

use App\Repository\ProjectRepository;
use App\Repository\ProjectVisitRepository;
use App\Service\ProjectStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Consultation publique d'une maquette client : /projet/{slug}/{token}/… */
final class ProjectViewController extends AbstractController
{
    #[Route('/projet/{slug}/{token}/{path}', name: 'project_view', requirements: ['slug' => '[a-z0-9-]+', 'token' => '[a-f0-9]{8}', 'path' => '.*'], defaults: ['path' => ''], methods: ['GET', 'HEAD'])]
    public function view(Request $request, string $slug, string $token, string $path, ProjectRepository $projects, ProjectStorage $storage, ProjectVisitRepository $visits): Response
    {
        $project = $projects->findOneBy(['token' => $token]);
        if (!$project || !$project->hasFiles()) throw $this->createNotFoundException();
        // Le slash final est indispensable pour que les chemins relatifs (style.css, js/app.js…) se résolvent dans le projet.
        if ($slug !== $project->getSlug() || ($path === '' && !str_ends_with($request->getPathInfo(), '/'))) {
            return $this->redirect($this->generateUrl('project_view', ['slug' => $project->getSlug(), 'token' => $token]).'/'.$path);
        }

        $file = $storage->resolve($project, $path);
        if (!$file) throw $this->createNotFoundException();

        $response = new BinaryFileResponse($file, headers: ['Content-Type' => $storage->mimeType($file)], autoEtag: true, autoLastModified: true);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        // Origine isolée : le code de la maquette ne peut pas agir avec la session du backoffice.
        $response->headers->set('Access-Control-Allow-Origin', '*');
        if (str_starts_with($storage->mimeType($file), 'text/html')) {
            $response->headers->set('Content-Security-Policy', 'sandbox allow-scripts allow-forms allow-popups allow-modals allow-downloads');
            if ($request->isMethod('GET')) $visits->record($project, $request->getClientIp(), $request->headers->get('User-Agent'), $this->isGranted('ROLE_ADMIN'));
        }
        $response->isNotModified($request);

        return $response;
    }
}
