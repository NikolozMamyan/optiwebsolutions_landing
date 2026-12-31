<?php

namespace App\Controller;

use App\Service\VisitRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class VisitController extends AbstractController
{
    /** Répond toujours 204 : la mesure ne doit jamais gêner la visite ni renseigner un robot. */
    #[Route('/mesure', name: 'site_measure', methods: ['POST'])]
    public function measure(Request $request, VisitRecorder $recorder, RateLimiterFactory $measureLimiter): Response
    {
        $origin = $request->headers->get('Origin');
        if ((!$origin || parse_url($origin, PHP_URL_HOST) === $request->getHost())
            && $measureLimiter->create(hash('sha256', $request->getClientIp() ?? 'unknown'))->consume()->isAccepted()
            && !$this->isGranted('ROLE_ADMIN')) {
            $recorder->record($request);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
