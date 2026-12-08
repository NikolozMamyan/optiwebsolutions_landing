<?php

namespace App\Controller;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use App\Repository\ProjectVisitRepository;
use App\Service\ProjectStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route('/admin/projets', name: 'admin_project_')]
final class AdminProjectController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, ProjectRepository $projects, ProjectVisitRepository $visits): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 200);
        $list = $projects->search($search);

        return $this->render('admin/projects/index.html.twig', ['projects' => $list, 'visits' => $visits->byProject($list), 'myIp' => $request->getClientIp(), 'total' => $projects->count([]), 'q' => $search]);
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ProjectRepository $projects, ProjectStorage $storage, EntityManagerInterface $manager, #[MapEntity(id: 'id')] ?Project $project = null): Response
    {
        if ($request->attributes->has('id') && !$project) throw $this->createNotFoundException();
        $data = ['name' => $project?->getName() ?? '', 'clientName' => $project?->getClientName() ?? ''];
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('project_'.($project?->getId() ?? 'new'), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            $data = ['name' => trim($request->request->getString('name')), 'clientName' => trim($request->request->getString('clientName'))];
            $files = $request->files->all('files');
            if ($data['name'] === '' || mb_strlen($data['name']) > 160) $errors[] = 'Le nom du projet est obligatoire (160 caractères maximum).';
            if (mb_strlen($data['clientName']) > 200) $errors[] = 'Le nom du client ne doit pas dépasser 200 caractères.';
            $slug = (new AsciiSlugger('fr'))->slug($data['name'])->lower()->truncate(120, '', false)->trim('-')->toString() ?: 'projet';
            if (!$errors) {
                $isNew = !$project;
                $project ??= new Project($data['name'], $slug, $data['clientName'] ?: null);
                $project->rename($data['name'], $slug, $data['clientName'] ?: null);
                if ($files || $isNew) $errors = $storage->store($project, $files);
                if (!$errors) {
                    $manager->persist($project);
                    $manager->flush();
                    $this->addFlash('success', 'Projet « '.$project->getName().' » enregistré'.($files ? ' et maquette mise à jour' : '').'.');

                    return $this->redirectToRoute('admin_project_index', status: Response::HTTP_SEE_OTHER);
                }
                if ($isNew) $project = null;
            }
        }

        return $this->render('admin/projects/edit.html.twig', ['project' => $project, 'data' => $data, 'errors' => $errors, 'clients' => $projects->clientNames()], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, #[MapEntity(id: 'id')] Project $project, ProjectStorage $storage, EntityManagerInterface $manager): Response
    {
        if (!$this->isCsrfTokenValid('project_delete_'.$project->getId(), $request->request->getString('_token'))) throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        $storage->delete($project);
        $manager->remove($project);
        $manager->flush();
        $this->addFlash('success', 'Projet « '.$project->getName().' » supprimé.');

        return $this->redirectToRoute('admin_project_index', status: Response::HTTP_SEE_OTHER);
    }
}
