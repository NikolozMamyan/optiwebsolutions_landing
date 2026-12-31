<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BriefController extends AbstractController
{
    /** Each project type with the features ticked by default. */
    private const TYPES = [
        'app' => ['accounts', 'dashboard', 'tracking', 'import'],
        'portal' => ['accounts', 'documents', 'tracking', 'messages'],
        'saas' => ['accounts', 'dashboard', 'payment', 'messages'],
        'site' => ['pages', 'contact', 'languages'],
        'shop' => ['catalogue', 'payment', 'search', 'pages'],
        'automation' => ['connect', 'messages', 'documents'],
        'takeover' => ['accounts', 'dashboard', 'connect'],
        'unsure' => [],
    ];

    private const PARTS = [
        'accounts', 'dashboard', 'tracking', 'planning', 'documents', 'catalogue', 'payment', 'messages',
        'import', 'connect', 'search', 'mobile', 'pages', 'contact', 'languages', 'assistant',
    ];

    #[Route(path: ['fr' => '/votre-projet', 'en' => '/en/your-project'], name: 'app_brief', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $type = $request->query->getString('type');

        return $this->render('brief/index.html.twig', [
            'types' => self::TYPES, 'parts' => self::PARTS,
            'selected_type' => isset(self::TYPES[$type]) ? $type : null,
        ]);
    }
}
