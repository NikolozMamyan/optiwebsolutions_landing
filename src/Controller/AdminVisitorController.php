<?php

namespace App\Controller;

use App\Repository\ProjectVisitRepository;
use App\Service\SiteStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/visiteurs', name: 'admin_visitors')]
final class AdminVisitorController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request, SiteStats $stats, ProjectVisitRepository $projectVisits): Response
    {
        $days = isset(SiteStats::PERIODS[$request->query->getInt('jours')]) ? $request->query->getInt('jours') : 30;

        return $this->render('admin/visitors.html.twig', [
            'days' => $days, 'periods' => SiteStats::PERIODS, 'hasData' => $stats->hasData(), 'overview' => $stats->overview($days), 'series' => $stats->series($days),
            'channels' => $stats->split('channel', $days), 'referrers' => $stats->split('referrer', $days), 'campaigns' => $stats->split('campaign', $days),
            'devices' => $stats->split('device', $days), 'browsers' => $stats->split('browser', $days, 5), 'locales' => $stats->split('locale', $days),
            'pages' => $stats->pages($days, 12), 'actions' => $stats->actions($days), 'funnel' => $stats->funnel($days), 'rhythm' => $stats->rhythm($days),
            'live' => $stats->live(), 'channelLabels' => SiteStats::CHANNELS, 'deviceLabels' => SiteStats::DEVICES, 'projectVisits' => $projectVisits->latest($request->getClientIp()),
        ]);
    }

    #[Route('/direct', name: '_live', methods: ['GET'])]
    public function live(SiteStats $stats): Response
    {
        return $this->render('admin/_live.html.twig', ['live' => $stats->live(), 'channelLabels' => SiteStats::CHANNELS, 'deviceLabels' => SiteStats::DEVICES]);
    }
}
